<?php

declare(strict_types=1);

require_once __DIR__ . '/session_policy.php';

function csrf_token(): string
{
    app_session_start();
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="'
        . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

#[\NoDiscard]
function csrf_validate(): bool
{
    $token = $_POST['_csrf_token']
        ?? $_POST['_token']
        ?? $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? $_SERVER['HTTP_X_XSRF_TOKEN']
        ?? '';
    
    if ($token === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $token = $headers['X-CSRF-TOKEN'] ?? $headers['X-CSRF-Token'] ?? $headers['x-csrf-token'] ?? '';
    }

    $stored = $_SESSION['_csrf_token'] ?? '';
    if ($stored === '' || $token === '') return false;
    return hash_equals($stored, $token);
}

function csrf_verify_or_fail(): void
{
    if (csrf_validate()) return;

    // ใช้เฉพาะ public/api/ ซึ่งตอบ JSON เสมอ (หน้าเว็บใช้ csrf_validate แล้ว redirect_with_message เอง)
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'CSRF token invalid'], JSON_UNESCAPED_UNICODE);
    exit();
}
