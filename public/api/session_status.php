<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/session_policy.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';
app_session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
// GET ดูเวลาที่เหลือโดยไม่ต่ออายุ, POST ต่ออายุ (ปุ่ม "ใช้งานต่อ" ใน app.js)
$renew = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($renew) csrf_verify_or_fail();
$remaining = check_session_time($renew);
if ($remaining === 0) http_response_code(401);
echo json_encode(['remaining' => $remaining]);
