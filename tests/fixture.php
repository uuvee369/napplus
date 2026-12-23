<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
$app = dirname(__DIR__);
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

$mock->exec("CREATE TABLE usage_action_log(id INTEGER PRIMARY KEY, user_id, action, module, ref_key, qty, status, message, ip);
    CREATE TABLE system_usage_log(user_id, user_name, activity_type, page_name, page_title, request_uri, action_detail, ip_address, user_agent, device_type, browser_name, status)");
app_session_start();
$_SESSION = ['user_id'=>'demo', 'local_login'=>false, 'login_time'=>time(), 'last_activity'=>time(), 'providername'=>'Demo'];
register_shutdown_function(static function (): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
});
