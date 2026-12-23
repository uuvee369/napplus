<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/session_policy.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
app_session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
if (!csrf_validate()) {
    http_response_code(403);
    exit('กรุณาเปิดหน้าใหม่แล้วออกจากระบบอีกครั้ง');
}

$_SESSION = [];
$cookie = session_get_cookie_params();
unset($cookie['lifetime']);
setcookie(session_name(), '', ['expires' => time() - 3600] + $cookie);
session_destroy();
header('Location: login.php', true, 303);
exit;
