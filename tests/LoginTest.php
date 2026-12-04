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
