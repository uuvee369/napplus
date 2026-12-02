<?php
declare(strict_types=1);

// ค่าที่ต้องรู้ก่อนเชื่อมฐาน และนโยบายที่ดูแลตอน deploy
const CONFIG_ENV_KEYS = [
    'db.his_host' => 'HIS_DB_HOST', 'db.his_port' => 'HIS_DB_PORT',
    'db.his_dbname' => 'HIS_DB_NAME', 'db.his_username' => 'HIS_DB_USER', 'db.his_password' => 'HIS_DB_PASSWORD',
    'local_db.host' => 'NAPLAB_DB_HOST', 'local_db.port' => 'NAPLAB_DB_PORT',
    'local_db.dbname' => 'NAPLAB_DB_NAME', 'local_db.username' => 'NAPLAB_DB_USER', 'local_db.password' => 'NAPLAB_DB_PASSWORD',
    'napplus.username' => 'NAPPLUS_USER', 'napplus.password' => 'NAPPLUS_PASSWORD', 'napplus.nap_key_expires' => 'NAPPLUS_KEY_EXPIRES', 'napplus.hcode_lab' => 'NAPPLUS_HCODE_LAB',
    'app.env' => 'APP_ENV',
    'session.idle' => 'SESSION_IDLE_MINUTES', 'session.max' => 'SESSION_MAX_MINUTES',
    'app.log_retention_days' => 'LOG_RETENTION_DAYS',
];

// ลำดับ: NAPLAB_ENV_FILE > .env ในโฟลเดอร์โปรเจกต์ (ตอน dev, .htaccess บล็อกไว้) > พาธนอก web root (ตอน deploy)
function config_env_path(): string {
    $path = getenv('NAPLAB_ENV_FILE');
    if ($path !== false && $path !== '') return $path;
    $project = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (is_file($project)) return $project;
    return PHP_OS_FAMILY === 'Windows'
        ? (getenv('ProgramData') ?: 'C:/ProgramData') . '/NapLab/.env'
        : '/etc/naplab/.env';
}

// รับ KEY=value หนึ่งค่าต่อบรรทัด รักษาเลขศูนย์นำหน้าและ $ ในรหัสผ่าน
function config_parse_env(string $text): array {
    $values = [];
    foreach (preg_split('/\r\n|\n|\r/', preg_replace('/^\xEF\xBB\xBF/', '', $text)) as $i => $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (!preg_match('/^([A-Z_][A-Z0-9_]*)\s*=\s*(.*)$/D', $line, $m) || array_key_exists($m[1], $values)) {
            throw new RuntimeException('รูปแบบ .env ไม่ถูกต้องหรือคีย์ซ้ำ บรรทัด ' . ($i + 1));
        }
        [, $key, $value] = $m;
        if (str_starts_with($value, '"') || str_starts_with($value, "'")) {
            $quote = $value[0];
            $decoded = '';
            for ($j = 1, $len = strlen($value); $j < $len; $j++) {
                $c = $value[$j];
                if ($c === $quote) break;
                if ($c === '\\' && $j + 1 < $len && in_array($value[$j + 1], [$quote, '\\'], true)) {
                    $c = $value[++$j];
                }
                $decoded .= $c;
            }
            if ($j === $len || !preg_match('/^\s*(?:#.*)?$/D', substr($value, $j + 1))) {
                throw new RuntimeException('ตรวจเครื่องหมายคำพูดใน .env บรรทัด ' . ($i + 1));
            }
            $value = $decoded;
        } else {
            $value = rtrim(preg_replace('/(?:^|\s+)#.*$/', '', $value));
        }
        $values[$key] = $value;
    }
    return $values;
}

function config_env(): array {
    static $env = null;
    if ($env !== null) return $env;
    $path = config_env_path();
    $text = is_file($path) ? @file_get_contents($path) : '';
    if ($text === false) throw new RuntimeException('อ่านไฟล์ .env ไม่สำเร็จ');
    $values = config_parse_env($text);
    foreach (CONFIG_ENV_KEYS as $key) {
        $process = getenv($key);
        if ($process !== false) $values[$key] = $process;
    }
    return $env = $values;
}
