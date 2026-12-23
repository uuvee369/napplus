<?php
declare(strict_types=1);

// ไม่อ่าน Client-IP / X-Forwarded-For เพราะผู้ส่งปลอมได้ และตัวนับรหัสผิดใน login_verify.php ใช้ REMOTE_ADDR ต้องตรงกัน
function usage_client_ip(): string {
    return trim((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
}

function usage_user_agent(): ?string {
    return isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : null;
}

function usage_safe(?string $s, int $len): ?string {
    if ($s === null) return null;
    return mb_substr((string)$s, 0, $len, 'UTF-8');
}

function usage_detect_browser(?string $ua): string {
    if (!$ua) return 'Unknown';
    $u = strtolower($ua);
    return match (true) {
        str_contains($u, 'edg')                                   => 'Edge',
        str_contains($u, 'chrome') && !str_contains($u, 'edg')    => 'Chrome',
        str_contains($u, 'firefox')                               => 'Firefox',
        str_contains($u, 'safari') && !str_contains($u, 'chrome') => 'Safari',
        str_contains($u, 'opera') || str_contains($u, 'opr')      => 'Opera',
        str_contains($u, 'trident') || str_contains($u, 'msie')   => 'IE',
        default                                                   => 'Other',
    };
}

function usage_detect_device(?string $ua): string {
    if (!$ua) return 'Desktop';
    $u = strtolower($ua);
    return match (true) {
        str_contains($u, 'tablet') || str_contains($u, 'ipad') => 'Tablet',
        str_contains($u, 'mobile') || str_contains($u, 'iphone') || str_contains($u, 'android') => 'Mobile',
        default => 'Desktop',
    };
}

function usage_get_page_title(string $pageName): string {
    $clean = $pageName |> basename(...) |> trim(...) |> strtolower(...);
    $map = [
        'index.php'              => 'แดชบอร์ด (Dashboard)',
        'hosxp_orders.php'    => 'ตรวจสอบยอด LAB (HOSxP XE)',
        'stats.php'       => 'สถิติการส่ง LAB-API',
        'hiv_send.php'    => 'ส่งผลตรวจ HIV',
        'bc_send.php'     => 'ส่งผลตรวจ Blood Chemistry (BC)',
        'hiv_results.php' => 'ดูผล Anti-HIV',
        'bc_results.php'      => 'ดูผล Blood Chemistry (BC)',
        'settings.php'           => 'ตั้งค่าระบบ (Settings)',
        'usage_history.php'      => 'ประวัติการใช้งาน (Usage History)',
        'login.php'              => 'เข้าสู่ระบบ (Login)',
        'logout.php'             => 'ออกจากระบบ (Logout)'
    ];
    return $map[$clean] ?? $pageName;
}

function system_log_activity(
    $conn,
    ?string $userId,
    ?string $userName,
    string $activityType,
    ?string $pageName = null,
    ?string $pageTitle = null,
    ?string $actionDetail = null,
    string $status = 'SUCCESS'
): void {
    if (!($conn instanceof PDO)) return;

    $ip       = usage_client_ip();
    $ua       = usage_user_agent();
    $browser  = usage_detect_browser($ua);
    $device   = usage_detect_device($ua);
    $uri      = explode('?', (string)($_SERVER['REQUEST_URI'] ?? ''), 2)[0];

    if ($pageName && !$pageTitle) {
        $pageTitle = usage_get_page_title($pageName);
    }

    try {
        $sql = "INSERT INTO `system_usage_log` 
                (`user_id`, `user_name`, `activity_type`, `page_name`, `page_title`, `request_uri`, `action_detail`, `ip_address`, `user_agent`, `device_type`, `browser_name`, `status`)
                VALUES (:user_id, :user_name, :activity_type, :page_name, :page_title, :request_uri, :action_detail, :ip_address, :user_agent, :device_type, :browser_name, :status)";
        
        $stm = $conn->prepare($sql);
        $stm->execute([
            ':user_id'       => usage_safe($userId, 100),
            ':user_name'     => usage_safe($userName, 255),
            ':activity_type' => usage_safe($activityType, 50),
            ':page_name'     => usage_safe($pageName, 150),
            ':page_title'    => usage_safe($pageTitle, 255),
            ':request_uri'   => usage_safe($uri, 255),
            ':action_detail' => $actionDetail,
            ':ip_address'    => usage_safe($ip, 45),
            ':user_agent'    => usage_safe($ua, 255),
            ':device_type'   => usage_safe($device, 50),
            ':browser_name'  => usage_safe($browser, 50),
            ':status'        => usage_safe($status, 20),
        ]);
    } catch (Throwable) {
        error_log('NapLab: บันทึกประวัติไม่สำเร็จ ' . __FUNCTION__);
    }
}

function system_log_login(?PDO $conn, ?string $userId, ?string $userName, bool $success, ?string $reason = null, bool $isBlocked = false): void {
    [$actType, $status] = match (true) {
        $isBlocked => ['LOGIN_BLOCKED', 'BLOCKED'],
        $success   => ['LOGIN_SUCCESS', 'SUCCESS'],
        default    => ['LOGIN_FAIL',    'FAILED'],
    };
    $detail  = $reason ?: ($success ? 'เข้าสู่ระบบสำเร็จ' : 'เข้าสู่ระบบไม่สำเร็จ');

    system_log_activity($conn, $userId, $userName, $actType, 'login.php', 'เข้าสู่ระบบ (Login)', $detail, $status);
    
    // usage_login_log ใช้นับรหัสผิด ครั้งที่ถูกบล็อกไม่นับ ไม่งั้นกดซ้ำระหว่างรอแล้วล็อกต่อไปเรื่อย ๆ
    if (!$isBlocked) {
        usage_log_login($conn, $userId, $userName, $success, $reason);
    }
}

function usage_log_login(?PDO $conn, ?string $user_id, ?string $username, bool $success, ?string $reason = null): void {
    if (!$conn) return;

    $ip = usage_client_ip();
    $ua = usage_user_agent();

    try {
        $sql = "INSERT INTO usage_login_log (user_id, username, success, reason, ip, user_agent)
                VALUES (:user_id,:username,:success,:reason,:ip,:ua)";
        $stm = $conn->prepare($sql);
        $stm->execute([
            ':user_id'  => usage_safe($user_id, 100),
            ':username' => usage_safe($username, 100),
            ':success'  => (int)$success,
            ':reason'   => usage_safe($reason, 255),
            ':ip'       => usage_safe($ip, 45),
            ':ua'       => usage_safe($ua, 255),
        ]);
    } catch (Throwable) {
        error_log('NapLab: บันทึกประวัติไม่สำเร็จ ' . __FUNCTION__);
    }
}

function usage_log_action(?PDO $conn, ?string $user_id, string $action, ?string $module = null, ?string $ref_key = null, ?int $qty = null, string $status = 'OK', ?string $message = null): bool {
    if (!$conn) return false;

    $ip = usage_client_ip();

    try {
        $sql = "INSERT INTO usage_action_log (user_id, action, module, ref_key, qty, status, message, ip)
                VALUES (:user_id,:action,:module,:ref_key,:qty,:status,:message,:ip)";
        $stm = $conn->prepare($sql);
        $stm->execute([
            ':user_id'  => usage_safe($user_id, 100),
            ':action'   => usage_safe($action, 80),
            ':module'   => usage_safe($module, 80),
            ':ref_key'  => usage_safe($ref_key, 120),
            ':qty'      => ($qty === null ? null : (int)$qty),
            ':status'   => usage_safe($status, 20),
            ':message'  => usage_safe($message, 255),
            ':ip'       => usage_safe($ip, 45),
        ]);

        system_log_activity(
            $conn,
            $user_id,
            $_SESSION['providername'] ?? $user_id,
            'API_ACTION',
            basename($_SERVER['PHP_SELF'] ?? ''),
            $module ?: 'API Action',
            $action . ' #' . $conn->lastInsertId() . ' (' . (int)$qty . ')',
            $status === 'OK' ? 'SUCCESS' : 'FAILED'
        );
        return true;
    } catch (Throwable) {
        error_log('NapLab: บันทึกประวัติไม่สำเร็จ ' . __FUNCTION__);
        return false;
    }
}

// ลบประวัติที่เก่ากว่า LOG_RETENTION_DAYS (ค่าเริ่มต้น 365 ต่ำสุด 90 ตาม พ.ร.บ. คอมพิวเตอร์) ไม่มีปุ่มลบในหน้าเว็บ
function usage_logs_purge(PDO $conn): void {
    $days = clamp((int)(config_get('app.log_retention_days', '') ?: 365), 90, 3650);
    try {
        $deleted = 0;
        foreach (['system_usage_log', 'usage_login_log', 'usage_action_log'] as $table) {
            $stmt = $conn->prepare("DELETE FROM `$table` WHERE `created_at` < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt->execute([$days]);
            $deleted += $stmt->rowCount();
        }
        if ($deleted > 0) {
            system_log_activity($conn, 'system', 'ระบบ', 'CLEAR_LOGS', 'login.php', 'ลบประวัติอัตโนมัติ',
                "ลบประวัติที่เก่ากว่า {$days} วัน จำนวน {$deleted} รายการ", 'SUCCESS');
        }
    } catch (Throwable $e) {
        error_log('usage_logs_purge: ' . $e->getMessage()); // ลบไม่ได้ไม่ทำให้ล็อกอินไม่ได้
    }
}
