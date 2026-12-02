<?php
declare(strict_types=1);

// ย้ายจาก config.ini เดิมไป .env ครั้งเดียว: php tools/configure.php migrate
// ติดตั้งใหม่ไม่ใช้ไฟล์นี้: กรอก .env นำเข้าฐาน MySQL เอง แล้วเปิดเว็บ หน้า setup.php จะตรวจและแจ้งปัญหา
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';

// ถอดเฉพาะระหว่างย้ายจากระบบเดิม ถ้ากุญแจหายให้หยุดก่อนเขียนข้อมูล
function legacy_env_value(array $config, string $section, string $key, string $default): string {
    $value = (string)($config[$section][$key] ?? $default);
    if (!in_array("$section.$key", ['db.his_password', 'local_db.password', 'napplus.password'], true)
        || !str_starts_with($value, 'enc:')) return $value;
    $keyFile = dirname(__DIR__) . '/sys/_sk.php'; // ที่อยู่ของกุญแจในระบบเดิม
    if (is_file($keyFile)) require_once $keyFile;
    $raw = base64_decode(substr($value, 4), true);
    if (!defined('_KUMHOS_SK') || $raw === false || strlen($raw) <= 16) {
        throw new RuntimeException("ตรวจไฟล์กุญแจเดิมสำหรับ $section.$key");
    }
    $plain = openssl_decrypt(substr($raw, 16), 'AES-256-CBC', hash('sha256', _KUMHOS_SK, true), OPENSSL_RAW_DATA, substr($raw, 0, 16));
    if ($plain === false || $plain === '') throw new RuntimeException("ถอดรหัส $section.$key ไม่สำเร็จ");
    return $plain;
}

function migrate_env(array $legacy, array $template): array {
    foreach (CONFIG_ENV_KEYS as $path => $key) {
        [$section, $field] = explode('.', $path);
        if ($section === 'session') continue;
        $default = $template[$key];
        if ($key === 'NAPLAB_DB_NAME') $default = 'kumhos_napp_db';
        if ($key === 'NAPLAB_DB_USER') $default = 'root'; // ค่าเดิมของการติดตั้งก่อนใช้ .env
        $template[$key] = legacy_env_value($legacy, $section, $field, $default);
    }
    $absolute = max(1, (int)($legacy['site']['session_timeout'] ?? 30));
    $template['SESSION_MAX_MINUTES'] = (string)$absolute;
    $template['SESSION_IDLE_MINUTES'] = (string)min(5, $absolute);
    return $template;
}

function connect_naplab_db(array $env): PDO {
    foreach (['NAPLAB_DB_HOST', 'NAPLAB_DB_NAME', 'NAPLAB_DB_USER', 'HIS_DB_HOST', 'HIS_DB_NAME', 'HIS_DB_USER'] as $key) {
        if (trim($env[$key] ?? '') === '') throw new RuntimeException("กรุณากำหนด $key");
    }
    $name = $env['NAPLAB_DB_NAME'];
    $host = $env['NAPLAB_DB_HOST'];
    $port = filter_var($env['NAPLAB_DB_PORT'] ?? 3306, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($port === false || str_contains($host, ';') || !preg_match('/^[a-zA-Z0-9_-]+$/D', $name)) {
        throw new RuntimeException('ตรวจชื่อฐาน Host และ Port ของ NapLab');
    }
    return new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $env['NAPLAB_DB_USER'], $env['NAPLAB_DB_PASSWORD'] ?? '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
}

function write_new_env(string $path, array $env): void {
    $text = '';
    foreach ($env as $key => $value) {
        if (strpbrk($value, "\r\n\0") !== false) throw new RuntimeException("ค่า $key ต้องอยู่หนึ่งบรรทัด");
        $text .= $key . "='" . str_replace(['\\', "'"], ['\\\\', "\\'"], $value) . "'\n";
    }
    if (config_parse_env($text) !== $env) throw new RuntimeException('ทวนค่า .env ไม่สำเร็จ');
    $tmp = tempnam(dirname($path), '.naplab-');
    if ($tmp === false) throw new RuntimeException('สร้างไฟล์ชั่วคราวไม่ได้');
    try {
        if (realpath(dirname($tmp)) !== realpath(dirname($path)) || !chmod($tmp, 0600)
            || file_put_contents($tmp, $text) !== strlen($text) || !@link($tmp, $path)) {
            throw new RuntimeException('สร้าง .env ไม่สำเร็จ ตรวจสิทธิ์และไฟล์เดิมแล้วรันซ้ำ');
        }
    } finally {
        unlink($tmp);
    }
}

try {
    if (($argv[1] ?? '') !== 'migrate') throw new RuntimeException('ใช้ php tools/configure.php migrate (ติดตั้งใหม่ให้กรอก .env แล้วเปิดเว็บ)');
    $root = dirname(__DIR__);
    $ini = $root . '/config.ini';
    $envPath = config_env_path();
    $seed = CONFIG_APP_DEFAULTS;
    if (!is_file($ini) || !($legacy = @parse_ini_file($ini, true, INI_SCANNER_TYPED))) {
        throw new RuntimeException('อ่าน config.ini เดิมไม่ได้');
    }
    $dir = realpath(dirname($envPath));
    if ($dir === false || $dir === $root || str_starts_with($dir . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('สร้างโฟลเดอร์ส่วนตัวนอกโฟลเดอร์เว็บสำหรับ .env ก่อน');
    }
    $env = migrate_env($legacy, config_parse_env(file_get_contents($root . '/.env.example')));
    // ป้องกันการย้ายไปคนละฐานกับที่เว็บจะใช้
    foreach ($env as $key => $value) {
        $override = getenv($key);
        if ($override !== false && $override !== $value) throw new RuntimeException("ค่า $key ใน environment ไม่ตรงกับต้นทาง");
    }
    if (is_file($envPath)) {
        $saved = config_parse_env(file_get_contents($envPath));
        foreach ($env as $key => $value) {
            if (($saved[$key] ?? null) !== $value) throw new RuntimeException("พบ .env เดิมที่มีค่า $key ต่างกัน จึงหยุดการย้าย");
        }
    }
    foreach (CONFIG_APP_DEFAULTS as $section => $fields) {
        $present = array_intersect_key($legacy[$section] ?? [], $fields);
        if ($section === 'lab' && is_array($present['hiv_codes'] ?? null)) {
            $present['hiv_codes'] = implode(',', $present['hiv_codes']);
        }
        // รหัสแล็บที่ไม่มีในรุ่นเดิมให้แต่ละงานใช้ค่า fallback เดิมต่อไป
        $seed[$section] = $section === 'site' ? array_replace($fields, $present) : $present;
    }
    $db = connect_naplab_db($env);
    $schema = require $root . '/includes/database_schema.php';
    foreach ($schema as $ddl) $db->exec($ddl);
    // รองรับตารางสิทธิ์จากรุ่นก่อนที่ยังไม่มีชื่อ ตำแหน่ง หรือ role
    $columns = $db->query('SHOW COLUMNS FROM settings_access')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['display_name' => 'VARCHAR(255) NULL', 'position_name' => 'VARCHAR(255) NULL', 'role' => "VARCHAR(20) NOT NULL DEFAULT 'staff'"] as $column => $definition) {
        if (!in_array($column, $columns, true)) $db->exec("ALTER TABLE settings_access ADD COLUMN $column $definition");
    }
    config_store_settings($db, $seed, true);
    if (!is_file($envPath)) write_new_env($envPath, $env);
    echo "ฐาน NapLab พร้อมใช้งาน\n";
} catch (Throwable $e) {
    $reason = $e instanceof PDOException ? 'เชื่อมต่อหรือเตรียมฐาน MySQL ไม่สำเร็จ (' . $e->getCode() . ')' : $e->getMessage();
    fwrite(STDERR, $reason . "\n");
    exit(1);
}
