<?php
declare(strict_types=1);

// php tools/check_runtime.php
// ตรวจหน้าเว็บด้วยฐานจำลองเท่านั้น ส่วน --preflight อ่านการตั้งค่าและฐานบนเครื่องติดตั้ง
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

$app = dirname(__DIR__);
if (($argv[1] ?? '') === '--preflight') {
    require_once $app . '/includes/preflight.php';
    $failed = 0;
    foreach (preflight_checks() as $check) {
        $state = match ($check['ok']) { true => 'PASS', false => 'FAIL', null => 'SKIP' };
        echo $state, ' ', $check['label'], ' ', $check['ok'] ? '' : $check['message'], PHP_EOL;
        if ($check['ok'] === false) $failed++;
    }
    exit($failed ? 1 : 0);
}

$web = $app . '/public'; // หน้าเว็บและ api/ อยู่ใน public/
$pages = ['index.php', 'settings.php', 'profile.php', 'hiv_send.php',
    'bc_send.php', 'bc_results.php', 'hiv_results.php',
    'hosxp_orders.php', 'stats.php', 'usage_history.php'];
if (($argv[1] ?? '') === '--probe') {
    $file = $argv[2] ?? '';
    if (!in_array($file, $pages, true)) exit(2);
    require $app . '/tests/fixture.php';
    chdir($web);
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['SCRIPT_FILENAME'] = $web . '/' . $file;
    $_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'] = $_SERVER['REQUEST_URI'] = '/' . $file;
    require $web . '/' . $file;
    exit;
}

$passed = $failed = $skipped = 0;
foreach ($pages as $file) {
    if (!extension_loaded('pdo_sqlite')) {
        echo "SKIP $file (pdo_sqlite)\n";
        $skipped++;
        continue;
    }
    $process = proc_open([PHP_BINARY, '-d', 'disable_functions=curl_exec,fsockopen,stream_socket_client',
        '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', __FILE__, '--probe', $file],
        [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('เปิดโปรเซสทดสอบไม่ได้');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $ok = proc_close($process) === 0 && trim($errors) === '' && str_contains($output, '</html>')
        && str_contains($output, 'action="logout.php"') && str_contains($output, '_csrf_token');
    $ok = $ok && !preg_match('/<script>|\\son(?:click|change|error|submit)=/i', $output);
    if (in_array($file, ['hiv_send.php','bc_send.php','bc_results.php','settings.php'], true)) {
        $ok = $ok && preg_match('~<script type="application/json" id="page-data">(.*?)</script>~s', $output, $matches)
            && json_validate($matches[1]);
    }
    if ($ok) $passed++;
    else $failed++;
    echo $ok ? 'PASS ' : 'FAIL ', $file, PHP_EOL;
}
echo "PASS $passed / FAIL $failed / SKIP $skipped\n";
echo "SKIP การเชื่อมต่อภายนอก ใช้เฉพาะฐานจำลอง\n";
exit($failed || $skipped ? 1 : 0);
