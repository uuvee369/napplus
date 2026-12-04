<?php
declare(strict_types=1);

// บัญชี admin ของ NapLab (bcrypt) ล็อกอินได้แม้ไม่มีค่า HIS เป็น Admin เสมอ สร้างด้วย tools/create_admin.php

function local_admin_exists(?PDO $db, string $username): bool
{
    if (!$db instanceof PDO || trim($username) === '') return false;
    try {
        $stmt = $db->prepare('SELECT 1 FROM naplab_admins WHERE username = ?');
        $stmt->execute([trim($username)]);
        return (bool)$stmt->fetchColumn();
    } catch (PDOException $e) {
        return false; // ฐานที่ยังไม่มีตารางนี้ = ไม่มีบัญชีผู้ดูแลของ NapLab
    }
}

function local_admin_verify(PDO $db, string $username, string $password): bool
{
    try {
        $stmt = $db->prepare('SELECT password_hash FROM naplab_admins WHERE username = ?');
        $stmt->execute([trim($username)]);
        $hash = $stmt->fetchColumn();
    } catch (PDOException $e) {
        return false;
    }
    return is_string($hash) && password_verify($password, $hash);
}

/** สร้างหรือตั้งรหัสใหม่ คืนรหัสผ่านที่สุ่มได้ (แสดงครั้งเดียว ไม่เก็บแบบอ่านออก) */
function local_admin_set(PDO $db, string $username, bool $reset): string
{
    if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
        throw new RuntimeException('ชื่อผู้ใช้ใช้ได้เฉพาะ a-z 0-9 . _ - ยาว 3-50 ตัว');
    }
    if (local_admin_exists($db, $username) && !$reset) {
        throw new RuntimeException("มีบัญชี {$username} แล้ว ใช้ --reset ถ้าต้องการสุ่มรหัสใหม่");
    }
    $password = rtrim(strtr(base64_encode(random_bytes(15)), '+/', '-_'), '='); // 20 ตัว สุ่มจาก OS
    $stmt = $db->prepare('INSERT INTO naplab_admins (username, password_hash) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)');
    $stmt->execute([$username, password_hash($password, PASSWORD_BCRYPT)]);
    return $password;
}
