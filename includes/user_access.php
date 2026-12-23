<?php

declare(strict_types=1);

require_once __DIR__ . '/admin_account.php';

const ACCESS_ROLES = [
    'staff' => 'ดูผล',
    'sender' => 'ส่งผลและส่งเพิ่ม',
    'editor' => 'ส่งและแก้ไขผล',
    'export' => 'ดูผลและส่งออกเต็ม',
    'send_export' => 'ส่งผลและส่งออกเต็ม',
    'edit_export' => 'ส่ง แก้ไข และส่งออกเต็ม',
    'admin' => 'Admin จัดการระบบ',
    'admin_full' => 'Admin พร้อมสิทธิ์งานแล็บทั้งหมด',
];

function user_role(?PDO $db, ?string $userId): string
{
    static $cache = [];
    $name = trim((string)$userId);
    if (!$db || $name === '') return '';
    if (isset($cache[$name])) return $cache[$name];
    if (local_admin_exists($db, $name)) return $cache[$name] = 'admin';
    try {
        $stmt = $db->prepare('SELECT LOWER(TRIM(role)) FROM settings_access WHERE LOWER(TRIM(user_id)) = LOWER(?)');
        $stmt->execute([$name]);
        $roles = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return $cache[$name] = count($roles) === 1 && isset(ACCESS_ROLES[$roles[0]]) ? $roles[0] : '';
    } catch (Throwable) {
        return '';
    }
}

function role_can(string $role, string $action): bool
{
    return match ($action) {
        'admin' => in_array($role, ['admin', 'admin_full'], true),
        'send', 'more' => in_array($role, ['sender', 'editor', 'send_export', 'edit_export', 'admin_full'], true),
        'edit', 'remark' => in_array($role, ['editor', 'edit_export', 'admin_full'], true),
        'export' => in_array($role, ['export', 'send_export', 'edit_export', 'admin_full'], true),
        default => false,
    };
}

function user_access(?PDO $localConn, ?string $userId): array
{
    $role = user_role($localConn, $userId);
    return ['allowed' => $role !== '', 'admin' => role_can($role, 'admin')];
}

function user_is_admin(?PDO $localConn, ?string $userId): bool
{
    return user_access($localConn, $userId)['admin'];
}

// บัญชีต้องมาจากแหล่งเดิมตลอดเซสชัน แม้ภายหลังมีผู้ใช้ชื่อซ้ำ
function session_user_allowed(?PDO $local, array $session, ?PDO $his = null): bool
{
    $name = (string)($session['user_id'] ?? '');
    if (!user_access($local, $name)['allowed']) return false;
    if (!array_key_exists('local_login', $session)) return false;
    $localLogin = local_admin_exists($local, $name);
    if ($localLogin !== $session['local_login']) return false;
    if ($localLogin) return true;

    try {
        $his ??= \NapLab\Database::his();
        $stmt = $his->prepare("SELECT 1 FROM officer WHERE officer_login_name = ? AND officer_active = 'Y'");
        $stmt->execute([$name]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        error_log('NapLab: ตรวจสถานะบัญชี HOSxP ไม่สำเร็จ');
        return false;
    }
}
