<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);

// ใบส่งตรวจ BC ใน NAPPLUS ที่ รพ. ส่งตรวจ พร้อมผลใน HOSxP ของแต่ละใบ อ่านอย่างเดียว
require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';

use NapLab\LabType;
use NapLab\LabValueError;
use NapLab\RequestSearch;
use NapLab\SendCheck;

$from = trim((string)($_POST['start_date'] ?? ''));
$to = trim((string)($_POST['end_date'] ?? ''));
try {
    $type = LabType::BloodChemistry;
    $rows = RequestSearch::find($type, $from, $to);
    SendCheck::capture($type, $rows, $from, $to);
    $codes = RequestSearch::bcCodes();
    $rows = array_map(fn($row) => SendCheck::bcView($row, $codes), $rows);
    echo json_encode(['RESULT' => '1', 'LAB_REQUEST' => $rows], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (LabValueError $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable) {
    http_response_code(503);
    echo json_encode(['error' => 'ตรวจสอบใบส่งตรวจไม่สำเร็จ กรุณาค้นหาใหม่'], JSON_UNESCAPED_UNICODE);
}
