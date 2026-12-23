<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/** เปิดผ่าน HTTPS ไหม (รวมกรณีอยู่หลัง proxy ที่ปิด HTTPS ให้) */
function request_is_https(): bool {
    return (($_SERVER['HTTPS'] ?? '') !== '' && strtolower($_SERVER['HTTPS']) !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

// ทุกหน้าและ API เริ่มเซสชันที่นี่แทน session_start(): ส่ง header ความปลอดภัย และ cookie Secure เมื่อเป็น HTTPS
function app_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (!headers_sent()) {
        header_remove('X-Powered-By');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'self'");
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    }
    if (request_is_https()) ini_set('session.cookie_secure', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
    if (!headers_sent()) header('Cache-Control: private, no-store');
}

function session_limit_minutes(string $kind): int {
    $value = config_get('session.' . $kind, $kind === 'idle' ? 5 : 480);
    $minutes = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 525600]]);
    if ($minutes === false) throw new RuntimeException('ตรวจค่าระยะเวลาเซสชันใน .env');
    return $minutes;
}

function session_seconds_left(array $session, int $now, int $idleMinutes, int $maxMinutes): int {
    if (empty($session['user_id']) || empty($session['login_time'])) return 0;
    $login = (int)$session['login_time'];
    $last = (int)($session['last_activity'] ?? $login);
    return max(0, min($last + 60 * $idleMinutes, $login + 60 * $maxMinutes) - $now);
}

function check_session_time(bool $touch = true): int {
    $now = time();
    $idle = session_limit_minutes('idle');
    $max = session_limit_minutes('max');
    $remaining = session_seconds_left($_SESSION, $now, $idle, $max);
    if ($remaining === 0) {
        if (!empty($_SESSION['user_id'])) {
            session_unset();
            session_destroy();
        }
        return 0;
    }
    if ($touch) $_SESSION['last_activity'] = $now;
    return session_seconds_left($_SESSION, $now, $idle, $max);
}
