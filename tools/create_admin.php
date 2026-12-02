<?php
declare(strict_types=1);

/**
 * สร้างบัญชีผู้ดูแลของ NapLab (ล็อกอินได้แม้ยังไม่มีค่า HIS และเป็นบัญชีฉุกเฉิน)
 *   php tools/create_admin.php                 สร้าง naplab-admin
 *   php tools/create_admin.php ชื่อผู้ใช้ --reset  สุ่มรหัสใหม่ให้บัญชีที่มีอยู่
 * รหัสผ่านสุ่มแล้วเขียนลงไฟล์ initial-admin.txt ข้าง .env (นอกโฟลเดอร์เว็บ) ไม่พิมพ์ออกหน้าจอ
 * ในฐานเก็บเฉพาะ bcrypt ของรหัส อ่านไฟล์แล้วให้ลบทิ้ง
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../includes/admin_account.php';

try {
    $args = array_slice($argv, 1);
    $reset = in_array('--reset', $args, true);
    $username = array_values(array_diff($args, ['--reset']))[0] ?? 'admin';

    $db = \NapLab\Database::local();
    $db->exec((require __DIR__ . '/../includes/database_schema.php')['naplab_admins']);
    $password = local_admin_set($db, $username, $reset);

    $file = dirname(config_env_path()) . '/initial-admin.txt';
    $text = "บัญชีผู้ดูแลของ NapLab (สร้าง " . date('Y-m-d H:i') . ")\r\n"
        . "ชื่อผู้ใช้: {$username}\r\n"
        . "รหัสผ่าน: {$password}\r\n\r\n"
        . "ใช้ล็อกอินหน้าเว็บ NapLab ได้แม้ยังไม่ได้ตั้งค่า HIS และใช้เป็นบัญชีฉุกเฉินเมื่อต่อ HOSxP ไม่ได้\r\n"
        . "จดไว้ในที่ปลอดภัยแล้วลบไฟล์นี้ทิ้ง ถ้าลืมรหัส ให้รัน php tools/create_admin.php {$username} --reset\r\n";
    if (file_put_contents($file, $text, LOCK_EX) === false) {
        throw new RuntimeException("สร้างบัญชีแล้วแต่เขียนไฟล์ {$file} ไม่ได้ รันใหม่ด้วย --reset หลังแก้สิทธิ์โฟลเดอร์");
    }
    @chmod($file, 0600);
    echo "สร้างบัญชี {$username} แล้ว รหัสผ่านอยู่ในไฟล์ {$file}\n";
} catch (Throwable $e) {
    fwrite(STDERR, ($e instanceof PDOException ? 'เชื่อมต่อฐาน NapLab ไม่สำเร็จ (' . $e->getCode() . ')' : $e->getMessage()) . "\n");
    exit(1);
}
