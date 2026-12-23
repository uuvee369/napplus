<?php
declare(strict_types=1);

// ผู้ใช้ HOSxP ที่ถูกปิดบัญชี (officer_active ไม่ใช่ Y) ต้องเข้า NapLab ไม่ได้ แม้ยังอยู่ในรายชื่อผู้มีสิทธิ์
$src = file_get_contents(__DIR__ . '/../public/login_verify.php');
check('ล็อกอินตรวจ officer_active', (bool)preg_match("/FROM officer o\b[^\"]*WHERE[^\"]*o\.officer_active = 'Y'/", $src), true);

// IP ที่บันทึกต้องเป็น REMOTE_ADDR ตัวเดียวกับที่ตัวนับรหัสผิดใช้ ไม่งั้นปลอม header แล้วไม่ถูกล็อก
require_once __DIR__ . '/../includes/usage_log.php';
$_SERVER['REMOTE_ADDR'] = '10.0.0.5';
$_SERVER['HTTP_CLIENT_IP'] = '1.2.3.4';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '5.6.7.8';
check('IP ไม่เชื่อ header ที่ผู้ส่งปลอมได้', usage_client_ip(), '10.0.0.5');
unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_CLIENT_IP'], $_SERVER['HTTP_X_FORWARDED_FOR']);

// ครั้งที่ถูกบล็อกไม่นับเป็นรหัสผิด ไม่งั้นการล็อกยืดไปเรื่อย ๆ
$loginDb = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$loginDb->exec('CREATE TABLE usage_login_log (user_id, username, success, reason, ip, user_agent)');
system_log_login($loginDb, null, 'someone', false, 'ผิด');
system_log_login($loginDb, null, 'someone', false, 'Blocked', true);
check('ครั้งที่ถูกบล็อกไม่เพิ่มตัวนับรหัสผิด', (int)$loginDb->query('SELECT COUNT(*) FROM usage_login_log')->fetchColumn(), 1);

// ยิงรหัสพร้อมกันหลายคำขอ ทุกคำขอเห็นตัวนับ 0 ก่อนที่ครั้งไหนจะบันทึก จึงต้องล็อกก่อนนับ
$lockAt = strpos($src, "GET_LOCK('naplab_login'");
check('ล็อกก่อนนับรหัสผิด กันยิงพร้อมกัน', $lockAt !== false && $lockAt < strpos($src, 'FROM usage_login_log'), true);

$logDb = new PDO('sqlite::memory:');
$logDb->exec('CREATE TABLE usage_action_log (id INTEGER PRIMARY KEY, user_id, action, module, ref_key, qty, status, message, ip)');
$logDb->exec('CREATE TABLE system_usage_log (user_id, user_name, activity_type, page_name, page_title, request_uri, action_detail, ip_address, user_agent, device_type, browser_name, status)');
foreach (['OK', 'FAIL'] as $status) {
    usage_log_action($logDb, 'demo', 'SEND_BC', 'BC', 'DEMO', 1, $status, 'TEST_MARKER');
}
check('เก็บรายละเอียดเฉพาะประวัติส่ง', $logDb->query('SELECT message FROM usage_action_log')->fetchAll(PDO::FETCH_COLUMN), ['TEST_MARKER','TEST_MARKER']);
check('ประวัติทั่วไปไม่มีข้อมูลผล', $logDb->query('SELECT action_detail FROM system_usage_log')->fetchAll(PDO::FETCH_COLUMN), ['SEND_BC #1 (1)','SEND_BC #2 (1)']);

$orders = [['lab_order_number' => 'demo', 'hn' => 'DEMO', 'other' => 'ignored']];
check('ส่งออกเฉพาะใบที่ค้นได้', \NapLab\HosxpOrders::export($orders, ['absent'], $logDb, 'demo', 'TEST'), []);
check('ไม่นับซ้ำ', \NapLab\HosxpOrders::export($orders, ['demo', 'demo'], $logDb, 'demo', 'TEST'), []);
check('ส่งออกจำกัดฟิลด์', \NapLab\HosxpOrders::export($orders, ['demo'], $logDb, 'demo', 'TEST'), [['lab_order_number' => 'demo', 'hn' => 'DEMO']]);
check('ประวัติส่งออกไม่มีเลขใบ', $logDb->query("SELECT CAST(qty AS INTEGER),ref_key,message FROM usage_action_log WHERE action='EXPORT_FULL'")->fetch(PDO::FETCH_NUM), [1,null,null]);

foreach (['CHANGE_ACCESS', 'CHANGE_SETTINGS', 'SYNC_PAIRS'] as $event) {
    check("บันทึก $event", usage_log_action($logDb, 'demo', $event, 'SETTINGS', null, 2), true);
}
check('ประวัติตั้งค่าเก็บเฉพาะจำนวน', (int)$logDb->query("SELECT COUNT(*) FROM usage_action_log WHERE module='SETTINGS' AND ref_key IS NULL AND message IS NULL")->fetchColumn(), 3);
