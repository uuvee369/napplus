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
