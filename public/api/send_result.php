<?php
// ส่งผลเข้า NAPPLUS ทีละใบ: Anti-HIV ส่ง lab_order_result, BC ส่ง test_results
require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';
csrf_verify_or_fail();

require_once dirname(__DIR__, 2) . '/includes/usage_log.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
$local_conn = \NapLab\Database::localOrNull();

use NapLab\LabType;
use NapLab\LabValue;
use NapLab\LabValueError;
use NapLab\NapApi;
use NapLab\NapApiError;
use NapLab\NapDate;
use NapLab\SendCheck;

header('Content-Type: application/json; charset=utf-8');

$userId       = (string)($_SESSION['user_id'] ?? '');
$labType      = LabType::fromApiName((string)($_POST['LAB_TYPE'] ?? '')); // หน้า HIV ส่งชื่อจากใบส่งตรวจ (ANTIHIV) หน้า BC ส่ง 204
$labRequestId = (string)($_POST['LAB_REQUEST_ID'] ?? '');
$requestDate  = (string)($_POST['REQUEST_DATE'] ?? '');
$hcodeLab     = config_hcode_lab(); // จาก .env เท่านั้น ไม่รับค่าจากหน้าเว็บ

// ชื่อกิจกรรมในประวัติการใช้งาน ตามที่บันทึกมาเดิม
[$action, $module] = match ($labType) {
    LabType::AntiHiv        => ['SEND_HIV', 'HIV'],
    LabType::BloodChemistry => ['SEND_BC', 'BC'],
    default                 => ['SEND_LAB', 'LAB'],
};

function send_fail(?PDO $conn, string $userId, string $action, string $module, string $refKey, string $message): never
{
    usage_log_action($conn, $userId, $action, $module, $refKey, 1, 'FAIL', $message);
    echo json_encode(['RESULT' => '0', 'RESULT_MESSAGE' => $message], JSON_UNESCAPED_UNICODE);
    exit();
}

if (!in_array($labType, [LabType::AntiHiv, LabType::BloodChemistry], true)) {
    send_fail($local_conn, $userId, $action, $module, $labRequestId, 'ประเภทแล็บนี้ส่งผลจากหน้านี้ไม่ได้');
}
if ($hcodeLab === '') {
    send_fail($local_conn, $userId, $action, $module, $labRequestId, 'ยังไม่ได้ตั้ง NAPPLUS_HCODE_LAB ใน .env');
}
if ($labRequestId === '' || $requestDate === '') {
    send_fail($local_conn, $userId, $action, $module, $labRequestId, 'Missing required fields (LAB_REQUEST_ID/REQUEST_DATE)');
}
// NAPPLUS รับวันที่ผิดปีโดยไม่เตือน (เคยมีผลค้างเป็นปี 2784)
if (!NapDate::canSend($requestDate)) {
    send_fail($local_conn, $userId, $action, $module, $labRequestId, 'วันที่ตรวจไม่ถูกต้อง ยังไม่ได้ส่งผล กรุณาตรวจวันที่ของใบนี้');
}

// เทียบกับค่าที่เซิร์ฟเวอร์อ่านจาก HOSxP ตอนค้นหา (SendCheck) และตรวจค่าผลตามคู่มือก่อนส่ง: Anti-HIV = Negative/Positive/Inconclusive, BC = ตัวเลขตามชื่อรายการ และ/หรือสาเหตุที่ตรวจไม่ได้ (remark ทั้งสองแบบ)
try {
    $remark = (string)($_POST['remark'] ?? '');
    if ($labType === LabType::BloodChemistry) {
        $testResults = $_POST['test_results'] ?? [];
        if (is_string($testResults)) $testResults = json_decode($testResults, true);
        // ผลที่อ่านไม่ออกห้ามกลายเป็นใบว่าง เพราะถ้ามีสาเหตุจะถูกส่งเป็นตรวจไม่ได้
        if (!is_array($testResults) || !array_all($testResults, fn($v) => is_scalar($v))) throw new LabValueError('อ่านผลตรวจที่หน้าเว็บส่งมาไม่ได้ กรุณาค้นหาแล้วส่งใหม่');
        $resultFields = LabValue::bloodChemistryResult($testResults, $remark);
    } else {
        $value = trim((string)($_POST['lab_order_result'] ?? ''));
        $testResults = $value === '' ? [] : ['HIV' => $value];
        $resultFields = LabValue::hivResult($value, $remark);
    }
    $mode = (string)($_POST['operation'] ?? '');
    $row = SendCheck::current($labType, $labRequestId, (string)($_POST['version'] ?? ''), \NapLab\RequestSearch::find(...));
    SendCheck::operation($labType, $row, $mode, $requestDate, $testResults,
        $labType === LabType::BloodChemistry ? \NapLab\RequestSearch::bcCodes() : []);
} catch (LabValueError $e) {
    send_fail($local_conn, $userId, $action, $module, $labRequestId, $e->getMessage());
} catch (Throwable) {
    send_fail($local_conn, $userId, $action, $module, $labRequestId, 'ตรวจข้อมูลล่าสุดไม่ได้ กรุณาค้นหาใหม่');
}

// RESULT_DATE = REQUEST_DATE ที่หน้าส่งมา: HIV ส่งวันส่งตรวจของใบ NAP, BC ส่งวันสั่งแล็บใน HOSxP (ห่างกันได้ไม่เกิน NapSent::DAYS วัน)
$header = [
    'HCODE_LAB'        => $hcodeLab,
    'LAB_TYPE'         => $labType->value,
    'LAB_REQUEST_ID'   => $labRequestId,
    'RESULT_DATE_FROM' => $requestDate,
    'RESULT_DATE_TO'   => $requestDate,
    'LAB_STATUS'       => '1',
];
$labResult = [
    'LAB_TYPE'          => $labType->value,
    'LAB_REQUEST_ID'    => $labRequestId,
    'RESULT_DATE'       => $requestDate,
    'HCODE_LAB'         => $hcodeLab,
    'HCODE_LAB_OTHER'   => '',
    ...$resultFields,
];
if ($labType !== LabType::BloodChemistry) {
    $labResult['LAB_ITEM'] = '';
}

// จดค่าที่ส่งในประวัติการใช้งาน (Admin ดูได้) ไว้ตรวจย้อนหลังว่าใครส่งอะไร
$sentText = ($testResults ? implode(', ', array_map(fn($name, $value) => "$name $value", array_keys($testResults), $testResults)) : 'ตรวจไม่ได้')
    . " วันที่ตรวจ $requestDate" . ($resultFields['REMARK_NODETECTED'] !== '' ? " สาเหตุ {$resultFields['REMARK_NODETECTED']}" : '');

try {
    // แม้หมดเวลารอ ปลายทางอาจบันทึกไปแล้ว ต้องค้นหาก่อนส่งซ้ำ
    unset($_SESSION['send_check'][$labType->value][$labRequestId]);
    $response = NapApi::fromConfig()->setLabResult($header, [$labResult]);
} catch (NapApiError $e) {
    send_fail($local_conn, $userId, $action, $module, $labRequestId, "$sentText: " . $e->getMessage());
}

$status = (string)($response['RESULT'] ?? '') === '1' ? 'OK' : 'FAIL';
usage_log_action($local_conn, $userId, $action, $module, $labRequestId, 1, $status, "$sentText: " . ($response['RESULT_MESSAGE'] ?? ''));

echo json_encode($response, JSON_UNESCAPED_UNICODE);
