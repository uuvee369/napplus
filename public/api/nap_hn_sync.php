<?php
declare(strict_types=1);

// ปุ่มดึงคู่ NAP <-> HN (Admin): action pending = ใบที่ยังไม่มีคู่, fetch = ดึงทีละไม่เกิน 10 ใบแล้วบันทึก
// session_id ใช้แค่ใน request นี้ ห้ามเก็บลงไฟล์ ฐาน หรือ log
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/includes/auth_guard_api.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';
csrf_verify_or_fail();
require_once dirname(__DIR__, 2) . '/includes/auth_guard.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use NapLab\Database;
use NapLab\NapApiError;
use NapLab\NapHnMap;
use NapLab\NapplusWeb;

function respond(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!user_is_admin($local_conn, $_SESSION['user_id'] ?? '')) {
    respond(['success' => false, 'error' => 'เฉพาะผู้ดูแลระบบ (Admin)'], 403);
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];

try {
    $local = Database::local();
    $local->exec((require dirname(__DIR__, 2) . '/includes/database_schema.php')['nap_hn_map']); // ติดตั้งเก่าที่ยังไม่มีตาราง

    switch ($body['action'] ?? '') {
        case 'pending':
            $days = clamp((int)($body['days'] ?? 365), 1, 3650);
            $pending = [];
            foreach (NapplusWeb::pendingRequests($local, $days) as $nap => $req) {
                $pending[] = ['nap' => $nap, 'req' => $req];
            }
            respond(['success' => true, 'pending' => $pending]);

        case 'fetch':
            $sessionId = trim((string)($body['session_id'] ?? ''));
            $items = array_slice((array)($body['items'] ?? []), 0, 10);
            if ($sessionId === '') {
                respond(['success' => false, 'error' => 'กรุณาใส่ JSESSIONID'], 400);
            }
            $saved = $noHn = 0;
            foreach ($items as $item) {
                $nap = NapHnMap::normalize((string)($item['nap'] ?? ''));
                $req = trim((string)($item['req'] ?? ''));
                if ($nap === '' || $req === '') {
                    continue;
                }
                $pair = NapplusWeb::fetchPair($req, $sessionId);
                if ($pair === null) {
                    respond(['success' => true, 'expired' => true, 'saved' => $saved, 'no_hn' => $noHn]);
                }
                if ($pair['nap'] === $nap && preg_match('/^\d+$/', $pair['hn'])) {
                    NapHnMap::save($local, $nap, $pair['hn']);
                    $saved++;
                } else {
                    $noHn++;
                }
                usleep(150_000); // ไม่ยิงเว็บ สปสช. ถี่เกินไป
            }
            respond(['success' => true, 'expired' => false, 'saved' => $saved, 'no_hn' => $noHn]);

        default:
            respond(['success' => false, 'error' => 'action ไม่ถูกต้อง'], 400);
    }
} catch (NapApiError $e) {
    respond(['success' => false, 'error' => 'เรียก NAP API ไม่สำเร็จ: ' . $e->getMessage()], 502);
} catch (Throwable $e) {
    error_log('nap_hn_sync: ' . $e->getMessage());
    respond(['success' => false, 'error' => 'เกิดข้อผิดพลาด กรุณาลองใหม่'], 500);
}
