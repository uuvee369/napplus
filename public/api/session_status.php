<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/session_policy.php';
app_session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$remaining = check_session_time(false);
if ($remaining === 0) http_response_code(401);
echo json_encode(['remaining' => $remaining]);
