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
    putenv('NAPLAB_ENV_FILE=' . $app . '/.env.example');
    require_once $app . '/app/bootstrap.php';
    require_once $app . '/includes/session_policy.php';
    // แทนการเชื่อมต่อเฉพาะในโปรเซสทดสอบ ไม่เขียนบัญชีหรือประวัติลงฐานใช้งาน
    $mock = new Pdo\Sqlite('sqlite::memory:');
    $mock->exec("CREATE TABLE naplab_admins(username, password_hash);
        CREATE TABLE settings_access(user_id, display_name, position_name, role);
        INSERT INTO settings_access VALUES ('demo','Demo','','admin_full');
        CREATE TABLE app_settings(setting_key, setting_value);
        INSERT INTO app_settings VALUES ('app.avatar_salt', 'test-only');
        CREATE TABLE opdconfig(hospitalname, hospitalcode);
        CREATE TABLE officer(officer_login_name, officer_active, officer_name, officer_doctor_code);
        INSERT INTO officer VALUES ('demo','Y','Demo',NULL);
        CREATE TABLE doctor(code, position_id, provider_id_position);
        CREATE TABLE doctor_position(id, name);
        CREATE TABLE lab_items(lab_items_code, lab_items_name, active_status)");
    foreach (['his', 'local'] as $key) {
        (new ReflectionProperty(\NapLab\Database::class, $key))->setValue(null, $mock);
    }
    chdir($web);
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['SCRIPT_FILENAME'] = $web . '/' . $file;
    $_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'] = $_SERVER['REQUEST_URI'] = '/' . $file;
    app_session_start();
    $_SESSION = ['user_id'=>'demo', 'local_login'=>false, 'login_time'=>time(), 'last_activity'=>time(), 'providername'=>'Demo'];
    register_shutdown_function(static function (): void {
        if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    });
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
    if ($ok) $passed++;
    else $failed++;
    echo $ok ? 'PASS ' : 'FAIL ', $file, PHP_EOL;
}
echo "PASS $passed / FAIL $failed / SKIP $skipped\n";
echo "SKIP การเชื่อมต่อภายนอก ใช้เฉพาะฐานจำลอง\n";
exit($failed || $skipped ? 1 : 0);
