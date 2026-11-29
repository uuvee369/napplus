<?php
declare(strict_types=1);

// รูปโปรไฟล์จาก HOSxP (opduser.picture) ของผู้ที่ล็อกอินอยู่เท่านั้น ไม่รับชื่อผู้ใช้จากภายนอก และไม่เก็บรูปลงเครื่อง
require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$uid = (string)$_SESSION['user_id'];
session_write_close();

$his = \NapLab\Database::hisOrNull();
$photo = null;
if ($his) {
    try {
        $stm = $his->prepare('SELECT picture FROM opduser WHERE loginname = ? AND length(picture) > 0');
        $stm->execute([$uid]);
        $photo = $stm->fetchColumn();
        if (is_resource($photo)) $photo = stream_get_contents($photo);
    } catch (Throwable $e) {
        error_log('avatar: ' . $e->getMessage());
    }
}
if (!is_string($photo) || $photo === '') {
    header('Location: ../assets/img/avatar.svg'); // ต่อ HOSxP ไม่ได้หรือรูปถูกลบ ใช้รูปกลางแทนรูปเสีย
    exit;
}
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->buffer($photo));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
echo $photo;
