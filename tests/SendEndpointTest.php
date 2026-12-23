<?php
declare(strict_types=1);

foreach (['ok', 'bc-ok', 'bc-empty', 'bc-offline', 'bc-number', 'ambiguous', 'cancelled', 'stale', 'altered',
    'rejected', 'withdrawn', 'staff', 'disabled', 'sender-edit', 'csrf'] as $scenario) {
    $process = proc_open([PHP_BINARY, '-d', 'disable_functions=curl_exec,fsockopen,stream_socket_client',
        '-d', 'display_errors=stderr', __DIR__ . '/send_probe.php', $scenario],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $actual = json_decode(stream_get_contents($pipes[1]), true);
    fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $success = in_array($scenario, ['ok','bc-ok','bc-empty'], true);
    $http = match ($scenario) {
        'withdrawn','disabled' => 401,
        'csrf','staff','sender-edit' => 403,
        default => 200,
    };
    check("ส่งจำลอง $scenario", [$status, $errors === '', $actual],
        [0, true, [(int)$success, $success, $success ? '1' : '0', $http, false]]);
}
