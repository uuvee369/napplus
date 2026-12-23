<?php
declare(strict_types=1);
ini_set('display_errors', '0');
error_reporting(E_ALL);
set_time_limit(300);
ini_set('memory_limit', '512M');
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';

use NapLab\LabType;
use NapLab\LabValueError;
use NapLab\RequestSearch;
use NapLab\SendCheck;

$from = trim((string)($_POST['start_date'] ?? ''));
$to = trim((string)($_POST['end_date'] ?? ''));
try {
    $type = LabType::AntiHiv;
    $rows = RequestSearch::find($type, $from, $to);
    SendCheck::capture($type, $rows, $from, $to);
    echo json_encode(array_map(SendCheck::hivView(...), $rows), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (LabValueError $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable) {
    http_response_code(503);
    echo json_encode(['error' => 'ตรวจสอบใบส่งตรวจไม่สำเร็จ กรุณาค้นหาใหม่'], JSON_UNESCAPED_UNICODE);
}
