<?php
// บนสุดของทุกหน้า: ต้องล็อกอิน ไม่หมดเวลา และมีสิทธิ์ ได้ $local_conn กับ user_is_admin()
require_once __DIR__ . '/session_policy.php';
app_session_start();

require_once __DIR__ . '/usage_log.php';
require_once __DIR__ . '/config.php';

/** path จากไฟล์ที่กำลังทำงานกลับไปรากของแอป (ไฟล์ใน api/ อยู่ลึกลงไปหนึ่งชั้น) */
function app_root_prefix(): string
{
    return in_array(basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')), ['api'], true) ? '../' : '';
}

function redirect_to_login(bool $expired = false): never
{
    header('Location: ' . app_root_prefix() . 'login.php' . ($expired ? '?expired=1' : ''));
    exit();
}

/** หลังบันทึกจากฟอร์มของหน้า แจ้งผลแล้วกลับไปหน้าเดิม (กดรีเฟรชแล้วไม่ส่งซ้ำ) */
function redirect_with_message(string $message, bool $ok = true, string $to = ''): never
{
    $_SESSION[$ok ? 'flash_success' : 'flash_error'] = $message;
    header('Location: ' . ($to !== '' ? $to : basename($_SERVER['PHP_SELF'] ?? 'index.php')));
    exit();
}

require_once __DIR__ . '/user_access.php';
require_once __DIR__ . '/session_policy.php';

// ── ล็อกอินและหมดเวลา ──
if (empty($_SESSION['user_id'])) {
    redirect_to_login();
}

$sessionRemaining = check_session_time();
if ($sessionRemaining === 0) redirect_to_login(true);

require_once __DIR__ . '/../app/bootstrap.php';
$local_conn = \NapLab\Database::localOrNull();

// ── สิทธิ์เข้าระบบ ──
if (!user_access($local_conn, $_SESSION['user_id'])['allowed']) {
    session_unset();
    session_destroy();
    app_session_start();
    $_SESSION['error'] = 'คุณไม่มีสิทธิ์เข้าใช้งานระบบ (เฉพาะผู้ที่มีสิทธิ์เท่านั้น)';
    redirect_to_login();
}

$page = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
$currentRole = user_role($local_conn, $_SESSION['user_id']);
$canSend = role_can($currentRole, 'send');
$canEdit = role_can($currentRole, 'edit');
$canExport = role_can($currentRole, 'export');
if (in_array($page, ['hiv_send.php', 'bc_send.php'], true) && !$canSend) {
    redirect_with_message('บัญชีนี้ไม่มีสิทธิ์ส่งผล', false, 'index.php');
}

// ── หน้าตั้งค่าและประวัติการใช้งาน เฉพาะ Admin ──
$adminPages = ['settings.php' => 'ตั้งค่าระบบ', 'usage_history.php' => 'ประวัติการใช้งาน'];
if (isset($adminPages[$page]) && !user_is_admin($local_conn, $_SESSION['user_id'])) {
    $_SESSION['flash_error'] = "คุณไม่มีสิทธิ์เข้าถึงหน้า {$adminPages[$page]} (เฉพาะผู้ดูแลระบบ Admin เท่านั้น)";
    header('Location: ' . app_root_prefix() . 'index.php');
    exit();
}
