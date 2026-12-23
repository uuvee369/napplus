<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/user_access.php';

$accessDb = new PDO('sqlite::memory:');
$accessDb->exec('CREATE TABLE settings_access (user_id TEXT PRIMARY KEY, role TEXT)');
$accessDb->exec('CREATE TABLE naplab_admins (username TEXT PRIMARY KEY, password_hash TEXT)');
check('ตารางสิทธิ์ว่างระงับผู้ใช้ HIS', user_access($accessDb, 'test-staff'), ['allowed' => false, 'admin' => false]);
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
check('API ตรวจสิทธิ์ทุกครั้ง ไม่ใช่แค่ล็อกอิน', str_contains($apiGuard, 'session_user_allowed(') && str_contains($apiGuard, 'role_can('), true);

foreach (ACCESS_ROLES as $role => $label) {
    $accessDb->prepare('INSERT INTO settings_access VALUES (?, ?)')->execute(["demo-$role", $role]);
    $saved = user_role($accessDb, "demo-$role");
    check("อ่านบทบาท $role", $saved, $role);
    check("ตรวจสิทธิ์ส่ง $role", role_can($saved, 'send'), in_array($role, ['sender','editor','send_export','edit_export','admin_full'], true));
    check("สิทธิ์แก้ไข $role", role_can($saved, 'edit'), in_array($role, ['editor','edit_export','admin_full'], true));
    check("สิทธิ์ส่งออก $role", role_can($saved, 'export'), str_contains($role, 'export') || $role === 'admin_full');
}
$accessDb->exec("INSERT INTO settings_access VALUES ('demo-unknown', 'unknown')");
check('ไม่ยอมรับบทบาทที่ไม่รู้จัก', user_access($accessDb, 'demo-unknown')['allowed'], false);

$accessDb->exec("CREATE TABLE officer (officer_login_name, officer_active)");
$accessDb->exec("INSERT INTO officer VALUES ('member', 'Y')");
$active = ['user_id' => 'member', 'local_login' => false];
check('สิทธิ์ยังใช้งานได้', session_user_allowed($accessDb, $active, $accessDb), true);
$accessDb->exec("UPDATE officer SET officer_active = 'N'");
check('ถูกปิดบัญชีระหว่างใช้งาน', session_user_allowed($accessDb, $active, $accessDb), false);
check('ผู้ดูแลท้องถิ่นไม่ใช้ HIS', session_user_allowed($accessDb, ['user_id' => 'naplab-admin','local_login' => true]), true);
check('ห้ามเปลี่ยนแหล่งบัญชี', session_user_allowed($accessDb, ['user_id' => 'naplab-admin','local_login' => false], $accessDb), false);
