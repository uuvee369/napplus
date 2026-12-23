<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);
set_time_limit(300);
ini_set('memory_limit', '512M');
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/includes/preflight.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$start_date   = trim((string)($_POST['start_date'] ?? $_GET['start_date'] ?? ''));
$end_date     = trim((string)($_POST['end_date'] ?? $_GET['end_date'] ?? ''));
$lab_type     = trim((string)($_POST['lab_type'] ?? $_GET['lab_type'] ?? 'hiv'));

if (empty($start_date) || empty($end_date)) {
    echo json_encode([
        'success' => false,
        'error' => 'กรุณาระบุช่วงวันที่เริ่มต้นและสิ้นสุด (start_date, end_date)'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ค้นได้เฉพาะรหัสที่ตั้งไว้ ไม่รับรหัสจากหน้าเว็บ (ไม่งั้นผู้ใช้ทุกคนดึงผลแล็บรหัสใดก็ได้)
$lab_codes = match (strtolower($lab_type)) {
    'bc' => config_lab_codes('bc'),
    'all' => array_merge(config_lab_codes('hiv'), config_lab_codes('bc')),
    default => config_lab_codes('hiv'), // 'hiv' และค่าอื่น
};

$clean_codes = [];
foreach ($lab_codes as $c) {
    $c = trim((string)$c);
    if (is_numeric($c)) {
        $clean_codes[] = (int)$c;
    }
}
$clean_codes = $clean_codes |> array_unique(...) |> array_values(...);

if (empty($clean_codes)) {
    echo json_encode([
        'success' => false,
        'error' => 'ไม่พบรหัส Lab ที่ถูกต้องสำหรับการค้นหา'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = \NapLab\Database::his();
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'error' => his_error_message($e)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $rows = \NapLab\HosxpOrders::read($pdo, $clean_codes, $start_date, $end_date);

    // ส่งแล้วหรือยัง ถาม NAPPLUS ตามประเภทของรหัสที่ค้น (app/NapSent.php)
    $sent = \NapLab\NapSent::fetch(\NapLab\NapSent::typesOf($clean_codes), $start_date, $end_date);

    $cleaned_rows = [];
    foreach ($rows as $idx => $row) {
        $cleaned = $row;
        $row_types = \NapLab\NapSent::typesOf(explode(',', (string)($cleaned['matched_lab_codes'] ?? '')));
        $is_sent = \NapLab\NapSent::isSent($sent, $row_types, (string)($cleaned['cid'] ?? ''), (string)($cleaned['hn'] ?? ''), (string)($cleaned['order_date'] ?? ''));

        $cleaned['is_api_sent'] = $is_sent ? 1 : 0;
        $cleaned['row_number'] = $idx + 1;
        $cleaned_rows[] = $cleaned;
    }

    echo json_encode([
        'success' => true,
        'total'   => count($cleaned_rows),
        'lab_type'  => $lab_type,
        'data'    => $cleaned_rows
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'error' => app_error_message('สืบค้นข้อมูลจาก HOSxP ไม่สำเร็จ แจ้งผู้ดูแลระบบ', $e)
    ], JSON_UNESCAPED_UNICODE);
}
