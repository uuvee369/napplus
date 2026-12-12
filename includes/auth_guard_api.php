<?php
declare(strict_types=1);
require_once __DIR__ . '/session_policy.php';
require_once __DIR__ . '/user_access.php';
require_once __DIR__ . '/../app/bootstrap.php';

// ยังไม่ล็อกอินหรือถูกถอนสิทธิ์ ตอบ 401 JSON (ใส่ RESULT_MESSAGE / message / error ให้ JS ทุกหน้าอ่านได้)
function require_login_json(): void
{
    app_session_start();
    // ตรวจสิทธิ์ทุกครั้ง: ถอนสิทธิ์แล้วหน้าที่เปิดค้างต้องส่งผลต่อไม่ได้ ไม่ใช่รอเซสชันหมด
    if (!empty($_SESSION['user_id']) && check_session_time() > 0
        && user_access(\NapLab\Database::localOrNull(), $_SESSION['user_id'])['allowed']) {
        return;
    }

    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    $message = 'กรุณาเข้าสู่ระบบก่อน';
    echo json_encode(
        ['RESULT' => '0', 'RESULT_MESSAGE' => $message, 'success' => false, 'message' => $message, 'error' => 'Unauthorized'],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

require_login_json();
