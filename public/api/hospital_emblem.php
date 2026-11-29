<?php
declare(strict_types=1);

// ตราเริ่มต้นเมื่อยังไม่ได้อัปโหลด: ไอคอนโปรแกรมที่ตั้งไว้ใน HOSxP (opdconfig.app_icon_80x80_png)
// ไม่ต้องล็อกอิน เพราะหน้าเข้าสู่ระบบใช้ด้วย และเป็นตราที่เปิดเผยอยู่แล้ว
require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$image = null;
if ($his = \NapLab\Database::hisOrNull()) {
    try {
        $image = $his->query('SELECT app_icon_80x80_png FROM opdconfig WHERE length(app_icon_80x80_png) > 0 LIMIT 1')->fetchColumn();
        if (is_resource($image)) $image = stream_get_contents($image);
    } catch (Throwable $e) {
        error_log('hospital_emblem: ' . $e->getMessage());
    }
}
if (!is_string($image) || $image === '') {
    header('Location: ../assets/img/building-hospital.svg');
    exit;
}
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->buffer($image));
header('Cache-Control: public, max-age=604800');
header('X-Content-Type-Options: nosniff');
echo $image;
