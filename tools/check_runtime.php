<?php
declare(strict_types=1);

// php tools/check_runtime.php
// ใช้เซสชัน CLI แยก ข้อมูลสมมุติ และต่อ HIS แบบอ่านอย่างเดียว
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
$endpoints = [
    'api/bc_requests.php', 'api/hosxp_orders.php',
    'api/stats.php'];

if (($argv[1] ?? '') === '--probe') {
    $file = $argv[2] ?? '';
    if (!in_array($file, array_merge($pages, $endpoints), true)) exit(2);
    $run = $argv[3] ?? '';
    if (!preg_match('/^runtime_[a-f0-9]{16}$/', $run)) exit(2);
    putenv('PGOPTIONS=-c default_transaction_read_only=on -c statement_timeout=8000');
    ini_set('display_errors', 'stderr');
    error_reporting(E_ALL);
    chdir($web);
    session_start(['use_cookies' => false]);
    $_SESSION = ['user_id' => $run, 'providername' => 'Runtime check', 'login_time' => time(),
        'last_activity' => time(), '_csrf_token' => $run];
    register_shutdown_function(static function (): void {
        if (session_status() === PHP_SESSION_ACTIVE) { $_SESSION = []; session_destroy(); }
    });
    // หน้าเว็บเปิดด้วย GET (POST ของหน้าคือการบันทึกฟอร์ม) ส่วน api/ ใช้ POST
    $isPage = in_array($file, $pages, true);
    $_SERVER = array_replace($_SERVER, ['REQUEST_METHOD' => $isPage ? 'GET' : 'POST', 'REMOTE_ADDR' => '127.0.0.254',
        'SCRIPT_FILENAME' => $web . '/' . $file, 'PHP_SELF' => '/naplab/' . $file,
        'SCRIPT_NAME' => '/naplab/' . $file,
        'REQUEST_URI' => '/naplab/' . $file, 'SERVER_NAME' => 'localhost',
        'HTTP_HOST' => 'localhost', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $run]);
    $_POST = $isPage ? [] : ['_csrf_token' => $run, 'hn' => $run, 'nap_number' => $run, 'patient_id' => $run,
        'request_date' => '24430101', 'date_from' => '1900-01-01', 'date_to' => '1900-01-01',
        'start_date' => '1900-01-01', 'end_date' => '1900-01-01', 'lab_type' => 'hiv'];
    // ล้างบัญชี NAP ในโปรเซสนี้ กันไม่ให้เรียก API ภายนอก
    require_once $app . '/includes/config.php';
    if (in_array($file, ['api/bc_requests.php', 'api/hosxp_orders.php', 'api/stats.php'], true)
        && (napplus_config()['username'] !== '' || napplus_config()['password'] !== '')) {
        echo json_encode(['runtime_skip' => 'NAP credentials configured; external request not tested']);
        exit;
    }
    require $web . '/' . $file;
    exit;
}

require_once $app . '/includes/config.php';
require_once $app . '/app/bootstrap.php';
$local_conn = \NapLab\Database::localOrNull();
$conn = \NapLab\Database::hisOrNull();
if (!($local_conn instanceof PDO) || !isset($conn) || !($conn instanceof PDO)) {
    fwrite(STDERR, "FAIL: App DB or HIS connection unavailable\n"); exit(1);
}
echo 'App database: connected; HIS: connected', PHP_EOL;
$run = 'runtime_' . bin2hex(random_bytes(8));
require_once $app . '/includes/user_access.php';
$access = user_access($local_conn, $run);
$failed = 0;
try {
    foreach (array_merge($pages, $endpoints) as $file) {
        if (in_array($file, $pages, true) && (!$access['allowed']
            || (!$access['admin'] && in_array($file, ['settings.php', 'usage_history.php'], true)))) {
            echo 'SKIP ', $file, ' (บัญชีทดสอบไม่มีสิทธิ์เปิดหน้านี้)', PHP_EOL;
            continue;
        }
        $process = proc_open([PHP_BINARY, __FILE__, '--probe', $file, $run],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot launch PHP probe');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $status = proc_close($process);
        $ok = $status === 0 && !preg_match('/(Fatal error|Parse error|Warning:|Deprecated:|SQLSTATE|Connection failed)/i', $errors . $output);
        $json = null;
        if (in_array($file, $endpoints, true)) {
            $json = json_decode($output, true);
            $ok = $ok && json_last_error() === JSON_ERROR_NONE && is_array($json)
                && empty($json['error']) && ($json['success'] ?? true) !== false;
        } else {
            $ok = $ok && str_contains($output, '<html');
        }
        echo $ok ? 'PASS ' : 'FAIL ', $file;
        if (isset($json['runtime_skip'])) echo ' (SKIP: ', $json['runtime_skip'], ')';
        if (!$ok) {
            $failed++;
            // พิมพ์แค่ข้อความวินิจฉัย ห้ามพิมพ์เนื้อหาหน้าหรือผลของผู้ป่วย
            if (isset($json['error'])) echo ': ', $json['error'];
            elseif ($errors !== '') echo ': ', trim($errors);
            else echo ': invalid or empty response';
        }
        echo PHP_EOL;
    }
} finally {
    foreach (['usage_login_log', 'usage_action_log', 'system_usage_log'] as $table) {
        $clean = $local_conn->prepare("DELETE FROM `$table` WHERE user_id = ?");
        $clean->execute([$run]);
    }
}
echo $failed === 0 ? "Runtime checks passed.\n" : "Runtime checks failed: $failed\n";
exit($failed === 0 ? 0 : 1);
