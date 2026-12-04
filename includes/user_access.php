<?php

declare(strict_types=1);

require_once __DIR__ . '/admin_account.php';

// สิทธิ์ (ถามฐานครั้งเดียวต่อ request): บัญชีใน naplab_admins = Admin เสมอ, ผู้ใช้ HOSxP เข้าได้เมื่อ settings_access ว่างหรือมีชื่อ
// admin = role admin, ฐานแอปไม่พร้อม = ปิดการเข้าถึง
function user_access(?PDO $localConn, ?string $userId): array
{
    static $cache = [];
    $userId = trim((string)$userId);
    if ($userId === '') {
        return ['allowed' => false, 'admin' => false];
    }
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }
    if (!($localConn instanceof PDO)) {
        return $cache[$userId] = ['allowed' => false, 'admin' => false];
    }
    if (local_admin_exists($localConn, $userId)) {
        return $cache[$userId] = ['allowed' => true, 'admin' => true];
    }

    try {
        $stmt = $localConn->prepare("
            SELECT COUNT(*)                                                    AS total,
                   COALESCE(MAX(LOWER(TRIM(`user_id`)) = LOWER(TRIM(:u1))), 0) AS is_member,
                   MAX(CASE WHEN LOWER(TRIM(`user_id`)) = LOWER(TRIM(:u2)) THEN LOWER(TRIM(`role`)) END) AS my_role
              FROM `settings_access`
        ");
        $stmt->execute([':u1' => $userId, ':u2' => $userId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return $cache[$userId] = ['allowed' => false, 'admin' => false];
    }

    return $cache[$userId] = [
        'allowed' => (int)$r['total'] === 0 || (int)$r['is_member'] === 1,
        'admin'   => $r['my_role'] === 'admin',
    ];
}

function user_is_admin(?PDO $localConn, ?string $userId): bool
{
    return user_access($localConn, $userId)['admin'];
}
