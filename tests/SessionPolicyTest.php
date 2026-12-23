<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session_policy.php';

$session = ['user_id' => 'test', 'login_time' => 1000, 'last_activity' => 1100];
check('ใช้กำหนดที่ถึงก่อน', session_seconds_left($session, 1200, 5, 20), 200);
check('ครบเวลาว่างพอดี', session_seconds_left($session, 1400, 5, 20), 0);
$session['last_activity'] = 2199;
check('กิจกรรมไม่ต่ออายุสูงสุด', session_seconds_left($session, 2200, 5, 20), 0);
check('ไม่มีผู้ใช้', session_seconds_left([], 1000, 5, 20), 0);
check('ไม่มีเวลาเริ่มเซสชัน', session_seconds_left(['user_id' => 'test'], 1000, 5, 20), 0);
check('เซสชันเก่าขาดเวลาล่าสุดใช้นาทีที่ล็อกอิน', session_seconds_left(['user_id' => 'test', 'login_time' => 1000], 1100, 5, 20), 200);

$server = $_SERVER;
foreach ([[[], false], [['HTTPS' => 'on'], true], [['HTTPS' => 'off'], false], [['HTTP_X_FORWARDED_PROTO' => 'HTTPS'], true]] as [$vars, $want]) {
    $_SERVER = $vars + array_diff_key($server, ['HTTPS' => 1, 'HTTP_X_FORWARDED_PROTO' => 1]);
    check('HTTPS ' . json_encode($vars), request_is_https(), $want);
}
$_SERVER = $server;

// ตัวจับเวลาในเบราว์เซอร์ถามเวลาที่เหลือเป็นระยะ ถ้า GET ต่ออายุได้ เซสชันจะไม่มีวันหมด
$_SESSION = ['user_id' => 'test', 'login_time' => time() - 100, 'last_activity' => time() - 100];
$before = $_SESSION['last_activity'];
check_session_time(false);
check('ดูเวลาที่เหลือไม่ต่ออายุ', $_SESSION['last_activity'], $before);
check_session_time(true);
check('กดใช้งานต่อแล้วต่ออายุ', $_SESSION['last_activity'] > $before, true);
$_SESSION = [];
$api = file_get_contents(__DIR__ . '/../public/api/session_status.php');
check('ต่ออายุได้เฉพาะ POST ที่ผ่าน CSRF', str_contains($api, "\$renew = \$_SERVER['REQUEST_METHOD'] === 'POST';\nif (\$renew) csrf_verify_or_fail();\n\$remaining = check_session_time(\$renew);"), true);

$logout = file_get_contents(__DIR__ . '/../public/logout.php');
check('ออกจากระบบด้วย POST', str_contains($logout, "['REQUEST_METHOD'] !== 'POST'"), true);
check('ตรวจก่อนจบเซสชัน', strpos($logout, 'if (!csrf_validate())') < strpos($logout, 'session_destroy()'), true);
check('ล้างคุกกี้ด้วย', str_contains($logout, 'setcookie(session_name()'), true);
