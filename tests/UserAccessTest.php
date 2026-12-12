<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/user_access.php';

$accessDb = new PDO('sqlite::memory:');
$accessDb->exec('CREATE TABLE settings_access (user_id TEXT PRIMARY KEY, role TEXT)');
$accessDb->exec('CREATE TABLE naplab_admins (username TEXT PRIMARY KEY, password_hash TEXT)');
check('ตารางสิทธิ์ว่างให้เข้าเป็นเจ้าหน้าที่', user_access($accessDb, 'test-staff'), ['allowed' => true, 'admin' => false]);
check('ฐานสิทธิ์ไม่พร้อมให้ปิดการเข้าถึง', user_access(null, 'test-offline'), ['allowed' => false, 'admin' => false]);
$accessDb->exec("INSERT INTO naplab_admins VALUES ('naplab-admin', '" . password_hash('x', PASSWORD_BCRYPT) . "')");
check('บัญชีผู้ดูแลของ NapLab เป็น Admin เสมอ', user_access($accessDb, 'naplab-admin'), ['allowed' => true, 'admin' => true]);
$accessDb->exec("INSERT INTO settings_access VALUES ('registered', 'admin'), ('member', 'staff')");
check('แอดมินที่บันทึกไว้เปิด Settings ได้', user_is_admin($accessDb, 'Registered'), true);
check('เจ้าหน้าที่ที่มีชื่อเข้าได้เฉพาะงานทั่วไป', user_access($accessDb, 'Member'), ['allowed' => true, 'admin' => false]);
check('ผู้ใช้นอกรายชื่อถูกปิดสิทธิ์', user_access($accessDb, 'other'), ['allowed' => false, 'admin' => false]);
check('ตรวจรหัสบัญชีผู้ดูแลของ NapLab: ถูก', local_admin_verify($accessDb, 'naplab-admin', 'x'), true);
check('ตรวจรหัสบัญชีผู้ดูแลของ NapLab: ผิด', local_admin_verify($accessDb, 'naplab-admin', 'y'), false);
check('ฐานที่ยังไม่มีตาราง naplab_admins ไม่พัง', local_admin_exists(new PDO('sqlite::memory:'), 'naplab-admin'), false);

// ถอนสิทธิ์แล้ว API ต้องหยุดทันที ไม่ใช่รอเซสชันหมด (หน้าที่เปิดค้างยังเรียก send_result ได้)
$apiGuard = file_get_contents(__DIR__ . '/../includes/auth_guard_api.php');
check('API ตรวจสิทธิ์ทุกครั้ง ไม่ใช่แค่ล็อกอิน', str_contains($apiGuard, 'user_access(') && str_contains($apiGuard, "['allowed']"), true);
