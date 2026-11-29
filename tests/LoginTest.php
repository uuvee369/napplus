<?php
declare(strict_types=1);

// ผู้ใช้ HOSxP ที่ถูกปิดบัญชี (officer_active ไม่ใช่ Y) ต้องเข้า NapLab ไม่ได้ แม้ยังอยู่ในรายชื่อผู้มีสิทธิ์
$src = file_get_contents(__DIR__ . '/../public/login_verify.php');
check('ล็อกอินตรวจ officer_active', (bool)preg_match("/FROM officer o\b[^\"]*WHERE[^\"]*o\.officer_active = 'Y'/", $src), true);
