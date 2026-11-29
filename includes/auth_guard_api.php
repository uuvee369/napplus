<?php
declare(strict_types=1);
require_once __DIR__ . '/session_policy.php';

// ยังไม่ล็อกอิน ตอบ 401 JSON (ใส่ RESULT_MESSAGE / message / error ให้ JS ทุกหน้าอ่านได้)
function require_login_json(): void
{
    app_session_start();
    if (!empty($_SESSION['user_id']) && check_session_time() > 0) {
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
