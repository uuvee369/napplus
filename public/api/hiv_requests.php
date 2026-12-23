<?php
declare(strict_types=1);
ini_set('display_errors', '0');
error_reporting(E_ALL);
set_time_limit(300);
ini_set('memory_limit', '512M');
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
$hcode = config_hcode();
$hcode_lab = config_hcode_lab();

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
        'LAB_TYPE'          => \NapLab\LabType::AntiHiv->value,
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

$hivCodes = config_lab_codes('hiv');

if (empty($hivCodes)) {
    echo json_encode(['error' => 'กรุณาตั้งรหัส Lab Anti-HIV ในหน้าตั้งค่า NapLab'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($data['LAB_REQUEST']) || !is_array($data['LAB_REQUEST'])) {
    echo json_encode([], JSON_UNESCAPED_UNICODE);
    exit;
}

// ผล HIS ทั้งช่วงวันที่ใน query เดียว เผื่อหัวท้ายให้ HivMatch หาวันสั่งที่ห่างจากวันส่งตรวจได้
$days            = \NapLab\NapSent::DAYS;
$start_date_greg = date('Y-m-d', strtotime("$start_date -$days days"));
$end_date_greg   = date('Y-m-d', strtotime("$end_date +$days days"));
$placeholders    = implode(',', array_fill(0, count($hivCodes), '?'));

$sql = "
    SELECT pt.cid, lh.hn, lh.order_date, lh.report_date, lo.lab_order_result, lo.lab_items_code,
           (lh.confirm_report = 'Y' AND lo.confirm = 'Y') AS reported
    FROM lab_head lh
    INNER JOIN lab_order lo ON lo.lab_order_number = lh.lab_order_number
    INNER JOIN patient   pt ON pt.hn = lh.hn
    WHERE lh.order_date BETWEEN ? AND ?
      AND lo.lab_order_result IS NOT NULL
      AND lo.lab_items_code IN ($placeholders)
    ORDER BY lh.report_date, lo.lab_order_number
";

$stmt = $Hconn->prepare($sql);
$stmt->execute([$start_date_greg, $end_date_greg, ...array_map(strval(...), $hivCodes)]);
$hisRows = array_map(\NapLab\LabValue::reportedOnly(...), $stmt->fetchAll(PDO::FETCH_ASSOC));

$registry = \NapLab\HivMatch::uniqueHns($Hconn, array_column($data['LAB_REQUEST'], 'PATIENT_ID'));
$rows = \NapLab\HivMatch::rows($hisRows, $data['LAB_REQUEST'], $registry);

// ใบที่ส่งแล้ว: ผลและวันที่ตรวจที่ NAPPLUS มี ให้หน้าเว็บเทียบว่าแล็บแก้ผลใน HOSxP หลังส่งหรือไม่ ดึงไม่ได้ = ไม่มีคีย์ ไม่ขึ้นปุ่มแก้ไข
if (array_any($rows, fn($r) => ($r['LAB_STATUS'] ?? '') === 'ตรวจ')) {
    try {
        $api = NapApi::fromConfig(timeout: 40);
        $last = date('Y-m-d', strtotime($end_date . ' +30 days'));
        $byId = [];
        // ใบที่ปีผิดต้องค้นด้วย เพราะเคยพบผลไม่ตรงกับ HOSxP ในใบกลุ่มนี้
        foreach ([[\NapLab\NapDate::toNap($start_date_greg), \NapLab\NapDate::toNap($last)], ...\NapLab\NapDate::wrongYearRanges($last)] as [$from, $to]) {
            $byId += array_column($api->getLabResult([
                'HCODE_LAB'        => $hcode_lab,
                'LAB_TYPE'         => \NapLab\LabType::AntiHiv->value,
                'LAB_REQUEST_ID'   => '',
                'RESULT_DATE_FROM' => $from,
                'RESULT_DATE_TO'   => $to,
                'LAB_STATUS'       => '1',
            ])['LAB_RESULT'] ?? [], null, 'LAB_REQUEST_ID');
        }
        foreach ($rows as &$row) {
            $nap = $byId[$row['LAB_REQUEST_ID']] ?? null;
            if ($nap === null || ($row['LAB_STATUS'] ?? '') !== 'ตรวจ') continue;
            $row['NAP_RESULT'] = \NapLab\LabValue::hivFromNap((array)($nap['TEST_RESULT'] ?? []));
            $row['NAP_RESULT_DATE'] = (string)($nap['RESULT_DATE'] ?? '');
            $row['NAP_REMARK'] = trim((string)($nap['REMARK_NODETECTED'] ?? ''), ' -');
            // แก้ผลใช้วันที่ตรวจเดิม ถ้าปีผิดใช้วันที่ส่งตรวจแทน
            $row['EDIT_DATE'] = \NapLab\NapDate::canSend($row['NAP_RESULT_DATE']) ? $row['NAP_RESULT_DATE'] : (string)($row['REQUEST_DATE'] ?? '');
        }
        unset($row);
    } catch (NapApiError $e) {
        error_log('hiv_requests: get_lab_result failed: ' . $e->getMessage());
    }
}

// จำค่าที่ส่งได้ไว้ให้ send_result.php เทียบ ไม่เชื่อค่าผลที่หน้าเว็บส่งกลับมา
$allowed = [];
foreach ($rows as $row) {
    $allowed[$row['LAB_REQUEST_ID']] = isset($row['MATCH_ERROR']) || ($row['LAB_STATUS'] ?? '') === 'ไม่ตรวจ'
        ? null : \NapLab\SendCheck::hiv($row);
}
\NapLab\SendCheck::remember(\NapLab\LabType::AntiHiv, $allowed);

// JSON_INVALID_UTF8_SUBSTITUTE: UTF-8 ที่เสียจากฐาน รพ. แทนด้วย U+FFFD แทนการทำให้ json_encode ล้ม
echo json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
