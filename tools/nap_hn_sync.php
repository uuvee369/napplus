<?php
declare(strict_types=1);

/**
 * ดึงคู่ "เลข NAP ↔ HN" จากเว็บ NAPPLUS เก็บในตาราง nap_hn_map (แบบบรรทัดคำสั่ง)
 * ปกติใช้ปุ่ม "ดึงคู่ NAP ↔ HN" ในหน้าตั้งค่าแทนได้ ทำงานเหมือนกัน (app/NapplusWeb.php)
 *
 * วิธีใช้ (PowerShell):
 *   1) ล็อกอินเว็บ NAPPLUS ใน Chrome แล้วเปิด DevTools > Application > Cookies > dmis.nhso.go.th
 *      คัดลอกค่าของ JSESSIONID
 *   2) $env:NAPPLUS_JSESSIONID = "ค่าที่คัดลอก"
 *      php tools/nap_hn_sync.php            # ย้อนหลัง 365 วัน
 *      php tools/nap_hn_sync.php 730        # ย้อนหลัง 730 วัน
 *
 * รหัส session อ่านจากตัวแปรสภาพแวดล้อมเท่านั้น ไม่เขียนลงไฟล์ อ่านเว็บ NAPPLUS อย่างเดียว ไม่แตะ HOSxP
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../app/bootstrap.php';

use NapLab\Database;
use NapLab\NapApiError;
use NapLab\NapHnMap;
use NapLab\NapplusWeb;

$sessionId = trim((string)getenv('NAPPLUS_JSESSIONID'));
if ($sessionId === '') {
    fwrite(STDERR, "ตั้งตัวแปร NAPPLUS_JSESSIONID ก่อน (ดูวิธีที่หัวไฟล์นี้)\n");
    exit(1);
}

$local = Database::local();
try {
    $todo = NapplusWeb::pendingRequests($local, (int)($argv[1] ?? 365));
} catch (NapApiError $e) {
    fwrite(STDERR, "ดึงรายการคำขอจาก NAP API ไม่สำเร็จ: {$e->getMessage()}\n");
    exit(1);
}
echo 'ต้องดึง ', count($todo), ' คน', PHP_EOL;

require_once dirname(__DIR__) . '/includes/usage_log.php';
$added = $noHn = 0;
$status = 'OK';
foreach ($todo as $napId => $requestId) {
    usleep(200_000); // เว้น 0.2 วินาทีต่อคำขอ
    $pair = NapplusWeb::fetchPair($requestId, $sessionId);
    if ($pair === null) {
        fwrite(STDERR, "หยุด: อ่านหน้าใบส่งตรวจไม่ได้ (session หมดอายุ) ล็อกอินใหม่แล้วรันซ้ำ จะทำต่อจากที่ค้าง\n");
        $status = 'FAIL';
        break;
    }
    if ($pair['nap'] !== $napId || !preg_match('/^\d+$/', $pair['hn'])) {
        $noHn++; // NAPPLUS ไม่ได้บันทึก HN หรือเลข NAP ไม่ตรง
        continue;
    }
    NapHnMap::save($local, $pair['nap'], $pair['hn']);
    $added++;
}

usage_log_action($local, 'CLI', 'SYNC_PAIRS', 'SETTINGS', null, $added, $status);
echo "บันทึก {$added} คู่ | ไม่มี HN ใน NAPPLUS {$noHn} คน", PHP_EOL;
