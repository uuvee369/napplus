<?php
declare(strict_types=1);
ini_set('display_errors', '0');
error_reporting(E_ALL);
set_time_limit(300);
ini_set('memory_limit', '512M');
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
$hcode = cfg_hcode();
$hcode_lab = cfg_hcode_lab();

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/includes/preflight.php';

try {
    $Hconn = \NapLab\Database::his();
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => his_error_message($e)], JSON_UNESCAPED_UNICODE);
    exit;
}

use NapLab\NapApi;
use NapLab\NapApiError;

$start_date = (string)($_POST['start_date'] ?? '');
$end_date   = (string)($_POST['end_date']   ?? '');
$lab_type   = (string)($_POST['lab_type']   ?? '101');

if (empty($start_date) || empty($end_date)) {
    echo json_encode(['error' => 'Please provide start_date and end_date'], JSON_UNESCAPED_UNICODE);
    exit;
}

$start_date_buddhist = \NapLab\NapDate::toNap($start_date);
$end_date_buddhist   = \NapLab\NapDate::toNap($end_date);

try {
    $data = NapApi::fromConfig(timeout: 60)->getLabRequest([
        'HCODE_REQUEST'     => $hcode,
        'HCODE_LAB'         => $hcode_lab,
        'LAB_TYPE'          => $lab_type,
        'PATIENT_ID'        => '',
        'LAB_REQUEST_ID'    => '',
        'REQUEST_DATE_FROM' => $start_date_buddhist,
        'REQUEST_DATE_TO'   => $end_date_buddhist,
        'LAB_STATUS'        => '',
    ]);
} catch (NapApiError $e) {
    echo json_encode(['error' => 'NAP Plus API error: ' . $e->getMessage(), 'response' => $e->rawResponse], JSON_UNESCAPED_UNICODE);
    exit;
}

// ผลใน HOSxP ของใบ PCR (102) อ่านจากรหัส Lab PCR เท่านั้น ไม่ปนกับ Anti-HIV (101) เพราะจับคู่ด้วย CID + วันที่สั่ง
$isPcr    = \NapLab\LabType::fromApiName($lab_type) === \NapLab\LabType::Pcr;
$hivCodes = cfg_lab_codes($isPcr ? 'pcr' : 'hiv');

if (empty($hivCodes)) {
    echo json_encode(['error' => $isPcr ? 'กรุณาตั้งรหัส Lab PCR ในหน้าตั้งค่า NapLab' : 'กรุณาตั้งรหัส Lab Anti-HIV ในหน้าตั้งค่า NapLab'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($data['LAB_REQUEST']) || !is_array($data['LAB_REQUEST'])) {
    echo json_encode([], JSON_UNESCAPED_UNICODE);
    exit;
}

// ผล HIS ทั้งช่วงวันที่ใน query เดียว
$start_date_greg = date('Y-m-d', strtotime($start_date));
$end_date_greg   = date('Y-m-d', strtotime($end_date));
$placeholders    = implode(',', array_fill(0, count($hivCodes), '?'));

$sql = "
    SELECT pt.cid, lh.hn, lh.order_date, lh.report_date, lo.lab_order_result, lo.lab_items_code
    FROM lab_head lh
    INNER JOIN lab_order lo ON lo.lab_order_number = lh.lab_order_number
    INNER JOIN patient   pt ON pt.hn = lh.hn
    WHERE lh.order_date BETWEEN ? AND ?
      AND lo.lab_order_result IS NOT NULL
      AND lo.lab_items_code IN ($placeholders)
";

$stmt = $Hconn->prepare($sql);
$hisMap = [];

if ($stmt) {
    $params = [$start_date_greg, $end_date_greg];
    foreach ($hivCodes as $c) { $params[] = (string)$c; }

    $stmt->execute($params);
    $result = $stmt;

    if ($result) {
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
            $cid  = (string)($row['cid'] ?? '');
            $od   = (string)($row['order_date'] ?? '');
            $res  = trim((string)($row['lab_order_result'] ?? ''));
            $code = (int)($row['lab_items_code'] ?? 0);
            $key  = $cid . '_' . $od;

            if (!isset($hisMap[$key])) {
                $hisMap[$key] = [
                    'hn'                     => (string)($row['hn'] ?? ''),
                    'order_date'             => (string)($row['order_date'] ?? ''),
                    'report_date'            => (string)($row['report_date'] ?? ''),
                    'lab_order_result'       => '',
                    'lab_order_result_text'  => '',
                    'lab_order_result_num'   => '',
                    'all_results'            => []
                ];
            }

            if ($res !== '') {
                $hisMap[$key]['all_results'][] = $res;
                if (is_numeric($res)) {
                    $hisMap[$key]['lab_order_result_num'] = $res;
                } else {
                    $hisMap[$key]['lab_order_result_text'] = $res;
                }
            }
        }
    }
    $stmt->closeCursor();
}

// ผลที่ส่งเข้า NAPPLUS แล้ว (get_lab_result): เอาสาเหตุที่ตรวจไม่ได้และข้อผิดพลาดมาแสดง ดึงไม่ได้ก็แสดงว่าง
$napResults = [];
try {
    $res = NapApi::fromConfig(timeout: 40)->getLabResult([
        'HCODE_LAB'        => $hcode_lab,
        'LAB_TYPE'         => $lab_type,
        'LAB_REQUEST_ID'   => '',
        'RESULT_DATE_FROM' => \NapLab\NapDate::toNap(date('Y-m-d', strtotime($start_date . ' -7 days'))),
        'RESULT_DATE_TO'   => \NapLab\NapDate::toNap(date('Y-m-d', strtotime($end_date . ' +30 days'))),
        'LAB_STATUS'       => '1',
    ]);
    foreach ($res['LAB_RESULT'] ?? [] as $row) {
        $napResults[(string)($row['LAB_REQUEST_ID'] ?? '')] = $row;
    }
} catch (NapApiError $e) {
    error_log('hiv_requests: get_lab_result failed: ' . $e->getMessage());
}

// จับคู่ใบส่งตรวจกับผล HIS ด้วย CID + วันที่
$final_results = [];

foreach ($data['LAB_REQUEST'] as $request) {
    $patient_id   = (string)($request['PATIENT_ID'] ?? '');
    $request_date = (string)($request['REQUEST_DATE'] ?? '');

    $formatted_date = \NapLab\NapDate::toIso($request_date);

    $key = $patient_id . '_' . $formatted_date;

    if (!empty($hisMap[$key])) {
        $hisItem = $hisMap[$key];
        $mainResult = $hisItem['lab_order_result_text'] !== '' 
            ? $hisItem['lab_order_result_text'] 
            : ($hisItem['lab_order_result_num'] !== '' ? $hisItem['lab_order_result_num'] : (array_first($hisItem['all_results']) ?? ''));
        
        $hisItem['lab_order_result'] = $mainResult;
        unset($hisItem['all_results']);

        $nap = $napResults[(string)($request['LAB_REQUEST_ID'] ?? '')] ?? [];
        $final_results[] = array_merge($hisItem, $request, [
            'REMARK_NODETECTED' => (string)($nap['REMARK_NODETECTED'] ?? ''),
            'ERROR_MESSAGE'     => (string)($nap['ERROR_MESSAGE'] ?? ''),
        ]);
    }
}

// กัน UTF-8 เสียจากฐาน รพ.
#[\NoDiscard]
function safe_utf8_clean($item) {
    if (is_array($item)) {
        return array_map(safe_utf8_clean(...), $item);
    }
    if (is_string($item)) {
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($item, 'UTF-8', 'UTF-8');
        }
        if (function_exists('iconv')) {
            return @iconv('UTF-8', 'UTF-8//IGNORE', $item) ?: $item;
        }
    }
    return $item;
}

$final_results = safe_utf8_clean($final_results);

$json_flags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

echo json_encode($final_results, $json_flags);

$Hconn = null;
?>
