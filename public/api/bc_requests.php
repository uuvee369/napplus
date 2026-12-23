<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);

// ใบส่งตรวจ BC ใน NAPPLUS ที่ รพ. ส่งตรวจ พร้อมผลใน HOSxP ของแต่ละใบ (HIS_LAB_ORDERS) อ่านอย่างเดียว
require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use NapLab\Database;
use NapLab\LabType;
use NapLab\LabValue;
use NapLab\NapApi;
use NapLab\NapApiError;
use NapLab\NapDate;
use NapLab\NapHnMap;
use NapLab\NapSent;
use NapLab\SendCheck;

$startDate = trim((string)($_POST['start_date'] ?? ''));
$endDate   = trim((string)($_POST['end_date'] ?? ''));
if ($startDate === '' || $endDate === '') {
    http_response_code(400);
    echo json_encode(['RESULT' => '0', 'RESULT_MESSAGE' => 'missing start_date/end_date'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $data = NapApi::fromConfig(timeout: 40)->getLabRequest([
        'HCODE_REQUEST'     => config_hcode(),
        'HCODE_LAB'         => '',
        'LAB_TYPE'          => LabType::BloodChemistry->value,
        'PATIENT_ID'        => '',
        'LAB_REQUEST_ID'    => '',
        'REQUEST_DATE_FROM' => NapDate::toNap($startDate),
        'REQUEST_DATE_TO'   => NapDate::toNap($endDate),
        'LAB_STATUS'        => '',
    ]);
} catch (NapApiError $e) {
    echo json_encode(['RESULT' => '0', 'RESULT_MESSAGE' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}

$requests = $data['LAB_REQUEST'] ?? null;
if (($data['RESULT'] ?? '') !== '1' || !is_array($requests) || $requests === []) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$itemByCode = []; // รหัสแล็บใน HOSxP => ชื่อรายการที่ส่ง (ลำดับเดียวกับ LabValue::BC_ITEMS)
foreach (['code_wbc', 'code_hb', 'code_cr', 'code_chol', 'code_fbs', 'code_tg', 'code_sgpt_alt'] as $i => $key) {
    foreach (config_get_list('bc.' . $key) as $code) $itemByCode[$code] = LabValue::BC_ITEMS[$i];
}
$codes = array_map(strval(...), array_keys($itemByCode));

// หา HN จากเลข NAP แล้วอ่านผลใน HOSxP ช่วง ±NapSent::DAYS วันจากวันส่งตรวจ (ใบละหนึ่งคำสั่ง SELECT)
// เรียงผลที่สั่งใกล้วันส่งตรวจที่สุดขึ้นก่อน ใบที่ยังไม่รายงาน (report_date ว่าง) ไว้ท้าย เพราะหน้าเว็บใช้วันที่จากแถวแรก และใช้ผลแรกที่มีค่าของแต่ละรายการ
$stmt = null;
if ($codes !== []) {
    try {
        $stmt = Database::his()->prepare("
            SELECT lh.hn, lh.order_date, lh.report_date, lo.lab_order_number, lo.lab_items_code, lo.lab_items_name_ref,
                   REPLACE(lo.lab_order_result, ',', '') AS lab_order_result,
                   (lh.confirm_report = 'Y' AND lo.confirm = 'Y') AS reported
              FROM lab_head lh
              INNER JOIN lab_order lo ON lo.lab_order_number = lh.lab_order_number
             WHERE lh.hn = ?
               AND ((lh.order_date BETWEEN ? AND ?) OR (lh.report_date BETWEEN ? AND ?))
               AND lo.lab_items_code IN (" . implode(',', array_fill(0, count($codes), '?')) . ")
             ORDER BY ABS(lh.order_date - CAST(? AS date)), lh.report_date DESC NULLS LAST, lo.lab_order_number DESC
        ");
    } catch (Throwable $e) {
        error_log('bc_requests: HIS unavailable: ' . $e->getMessage());
    }
}

foreach ($requests as &$request) {
    $request['HIS_LAB_ORDERS'] = [];
    $request['HN'] = '';
    $request['MATCH_ERROR'] = $codes === [] ? 'ยังไม่ได้ตั้งรหัสแล็บ BC' : 'อ่านข้อมูล HOSxP ไม่สำเร็จ กรุณาค้นหาใหม่';
    if (!$stmt) continue;
    try {
        $hn = NapHnMap::hn((string)($request['PATIENT_ID'] ?? ''));
    } catch (Throwable) {
        error_log('bc_requests: HN lookup failed');
        continue;
    }
    if ($hn === null) {
        $request['MATCH_ERROR'] = 'ยังจับคู่ HN ไม่ได้';
        continue;
    }
    $request['HN'] = $hn;
    $anchor = NapDate::toIso((string)($request['REQUEST_DATE'] ?? ''));
    if (!$anchor) {
        $request['MATCH_ERROR'] = 'วันที่ส่งตรวจไม่ถูกต้อง';
        continue;
    }
    $from   = date('Y-m-d', strtotime($anchor . ' -' . NapSent::DAYS . ' days'));
    $to     = date('Y-m-d', strtotime($anchor . ' +' . NapSent::DAYS . ' days'));
    try {
        $stmt->execute([$hn, $from, $to, $from, $to, ...$codes, $anchor]);
        $request['HIS_LAB_ORDERS'] = array_map(LabValue::reportedOnly(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
        unset($request['MATCH_ERROR']);
    } catch (Throwable $e) {
        error_log('bc_requests: HIS lookup failed');
    }
}
unset($request);

// ใบที่ยังไม่ส่งแต่ไม่พบผลในช่วง ±NapSent::DAYS วัน: หาผลที่ใกล้ที่สุดในช่วง ±60 วัน (HIS_NEAREST_DATE) ให้หน้าเว็บเตือนว่าวันที่ในใบอาจผิด
// ใช้แค่เตือน ไม่นำผลนี้ไปส่ง เพราะอาจเป็นผลของคนละครั้ง
if ($stmt) {
    try {
        $near = Database::his()->prepare("
            SELECT lh.order_date
              FROM lab_head lh
              INNER JOIN lab_order lo ON lo.lab_order_number = lh.lab_order_number
             WHERE lh.hn = ? AND lh.order_date BETWEEN ? AND ?
               AND lo.lab_items_code IN (" . implode(',', array_fill(0, count($codes), '?')) . ")
               AND TRIM(COALESCE(lo.lab_order_result, '')) <> ''
             ORDER BY ABS(lh.order_date - CAST(? AS date))
             LIMIT 1
        ");
        foreach ($requests as &$request) {
            $status = (string)($request['LAB_STATUS'] ?? '');
            if (isset($request['MATCH_ERROR']) || $request['HIS_LAB_ORDERS'] !== [] || $status === 'ตรวจ' || $status === 'ไม่ตรวจ') continue;
            $hn = $request['HN'];
            $anchor = NapDate::toIso((string)($request['REQUEST_DATE'] ?? ''));
            if ($hn === null || !$anchor) continue;
            $near->execute([$hn, date('Y-m-d', strtotime($anchor . ' -60 days')), date('Y-m-d', strtotime($anchor . ' +60 days')), ...$codes, $anchor]);
            $date = $near->fetchColumn();
            if ($date) $request['HIS_NEAREST_DATE'] = $date;
        }
        unset($request);
    } catch (Throwable $e) {
        error_log('bc_requests: nearest HIS lookup failed: ' . $e->getMessage());
    }
}

// ใบที่ส่งแล้ว: ผลที่ NAPPLUS มีอยู่ทีละรายการ (NAP_RESULTS) ให้หน้าเว็บแสดงวันที่ตรวจ ผลการพิจารณา สาเหตุ และหารายการที่ HOSxP มีผลแต่ยังไม่ได้ส่ง (ส่งเพิ่มได้ สปสช. ยืนยัน)
// RESULT_DATE ที่ส่งคือวันที่สั่ง Lab ใน HOSxP (ห่างวันส่งตรวจได้ ±NapSent::DAYS วัน) ค้นเผื่อต้นช่วงเท่ากัน และท้าย 30 วันสำหรับผลที่โปรแกรมอื่นลงวันตรวจจริง
// ดึงไม่ได้ ใบนั้นไม่มีคีย์นี้ หน้าเว็บจะไม่แสดงปุ่มส่งเพิ่ม
if (array_any($requests, fn($r) => ($r['LAB_STATUS'] ?? '') === 'ตรวจ')) {
    try {
        $results = NapApi::fromConfig(timeout: 40)->getLabResult([
            'HCODE_LAB'        => config_hcode_lab(),
            'LAB_TYPE'         => LabType::BloodChemistry->value,
            'LAB_REQUEST_ID'   => '',
            'RESULT_DATE_FROM' => NapDate::toNap(date('Y-m-d', strtotime($startDate . ' -' . NapSent::DAYS . ' days'))),
            'RESULT_DATE_TO'   => NapDate::toNap(date('Y-m-d', strtotime($endDate . ' +30 days'))),
            'LAB_STATUS'       => '1',
        ]);
        $napResults = [];
        foreach ($results['LAB_RESULT'] ?? [] as $row) {
            $napResults[(string)($row['LAB_REQUEST_ID'] ?? '')][] = $row;
        }
        foreach ($requests as &$request) {
            $id = (string)($request['LAB_REQUEST_ID'] ?? '');
            if (($request['LAB_STATUS'] ?? '') === 'ตรวจ' && isset($napResults[$id])) {
                $request['NAP_RESULTS'] = $napResults[$id];
            }
        }
        unset($request);
    } catch (NapApiError $e) {
        error_log('bc_requests: get_lab_result failed: ' . $e->getMessage());
    }
}
$data['LAB_REQUEST'] = $requests;

// จำค่าที่ส่งได้ไว้ให้ send_result.php เทียบ ไม่เชื่อค่าผลที่หน้าเว็บส่งกลับมา
SendCheck::remember(LabType::BloodChemistry, array_map(fn($r) => SendCheck::bc($r, $itemByCode), array_column($requests, null, 'LAB_REQUEST_ID')));

echo json_encode($data, JSON_UNESCAPED_UNICODE);
