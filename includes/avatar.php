<?php
declare(strict_types=1);

// รูปโปรไฟล์: ที่อัปโหลด > รูปใน HOSxP > ไอคอนตามเพศ > ไอคอนทั่วไป

/** ค่าลับสำหรับตั้งชื่อไฟล์รูป สุ่มครั้งแรกแล้วเก็บใน app_settings (app.avatar_salt) ห้ามแก้ ไม่งั้นหารูปเดิมไม่เจอ */
function avatar_salt(): string
{
    static $salt = null;
    if ($salt !== null) return $salt;
    $db = \NapLab\Database::local();
    $read = function () use ($db): string {
        $st = $db->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
        $st->execute(['app.avatar_salt']);
        return (string)$st->fetchColumn();
    };
    $salt = $read();
    if ($salt === '') {
        // onlyMissing: ถ้ามีคำขออื่นสุ่มไปก่อนพร้อมกัน ใช้ค่าของคำขอนั้น
        config_store_settings($db, ['app' => ['avatar_salt' => bin2hex(random_bytes(32))]], true);
        $salt = $read();
    }
    return $salt;
}

/** ชื่อไฟล์รูปที่อัปโหลดของผู้ใช้ (ไม่มีนามสกุล) ใช้ HMAC เพื่อไม่ให้เดาจากชื่อผู้ใช้ได้ เพราะ uploads/ เปิดผ่านเว็บ */
function user_avatar_name(string $userId): string
{
    return substr(hash_hmac('sha256', $userId, avatar_salt()), 0, 32);
}

function user_avatar_upload_url(string $userId): ?string
{
    $name = user_avatar_name($userId);
    $path = dirname(__DIR__) . "/public/uploads/avatars/{$name}.webp";
    return is_file($path) ? "uploads/avatars/{$name}.webp?v=" . filemtime($path) : null;
}

function user_avatar_html(string $sizeClass = ''): string
{
    $class  = trim("avatar {$sizeClass}");
    $userId = (string)($_SESSION['user_id'] ?? '');
    $src    = user_avatar_upload_url($userId);
    if ($src === null && !empty($_SESSION['his_photo'])) {
        $src = 'api/avatar.php?u=' . substr(md5($userId), 0, 8); // ?u= กันเบราว์เซอร์ใช้รูปของคนที่ล็อกอินก่อนหน้า
    }
    if ($src !== null) {
        return '<img src="' . htmlspecialchars($src, ENT_QUOTES) . '" alt="" class="' . $class . '">';
    }
    $icon = match ($_SESSION['sex'] ?? null) { '1' => 'ti-man', '2' => 'ti-woman', default => 'ti-user' };
    return '<span class="' . $class . '"><i class="ti ' . $icon . '" aria-hidden="true"></i></span>';
}
