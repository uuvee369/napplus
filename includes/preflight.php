<?php
declare(strict_types=1);

// ตรวจความพร้อม: แต่ละข้อคืน ['label', 'ok' => true|false|null (ข้ามเพราะข้อก่อนไม่ผ่าน), 'message'] ไม่แสดงรหัสผ่าน

require_once __DIR__ . '/../app/bootstrap.php'; // โหลด config.php และคลาส Database

// ค่า HIS (HIS_DB_* ใน .env) ตรวจแยกในข้อ HOSxP
// ข้อ HOSxP ไม่กันการเข้าสู่ระบบ: บัญชีผู้ดูแลของ NapLab ยังเข้าได้ หน้า login แสดงคำเตือนแทน
const PREFLIGHT_HIS_LABEL = 'เชื่อมต่อ HOSxP (HIS)';
const PREFLIGHT_HIS_NOT_SET = 'ยังไม่ได้ตั้งค่าการเชื่อมต่อ HOSxP';

const PREFLIGHT_ENV_KEYS = ['NAPLAB_DB_HOST', 'NAPLAB_DB_NAME', 'NAPLAB_DB_USER'];
const PREFLIGHT_PHP_MIN = 80600;

/** สาเหตุที่ต่อ MySQL ไม่ได้ จากรหัส error ของ MySQL */
function preflight_mysql_reason(PDOException $e): string
{
    if (str_contains($e->getMessage(), 'could not find driver')) {
        return 'PHP ยังไม่ได้เปิดส่วนเสริม pdo_mysql เปิดใน php.ini (extension=pdo_mysql) แล้วรีสตาร์ทเว็บเซิร์ฟเวอร์';
    }
    $name = config_local_db_name();
    return match ((int)($e->errorInfo[1] ?? $e->getCode())) {
        2002, 2003, 2005, 2006 => 'ติดต่อเครื่อง MySQL ไม่ได้ ตรวจ NAPLAB_DB_HOST / NAPLAB_DB_PORT และว่าบริการ MySQL เปิดอยู่',
        1045                   => 'ชื่อผู้ใช้หรือรหัสผ่าน MySQL ไม่ถูกต้อง ตรวจ NAPLAB_DB_USER / NAPLAB_DB_PASSWORD',
        1044                   => "ไม่พบฐาน \"{$name}\" หรือบัญชี MySQL นี้ไม่มีสิทธิ์เข้า ตรวจ NAPLAB_DB_NAME และสิทธิ์ของ NAPLAB_DB_USER",
        1049                   => "ไม่พบฐานข้อมูล \"{$name}\" ใน MySQL นำเข้าฐานก่อน หรือแก้ NAPLAB_DB_NAME",
        default                => 'เชื่อมต่อ MySQL ไม่สำเร็จ (รหัส ' . (int)($e->errorInfo[1] ?? $e->getCode()) . ')',
    };
}

// PostgreSQL ส่งรหัส 7 ทุกกรณี จึงดูจากข้อความของ libpq
function preflight_his_reason(PDOException $e): string
{
    $f = ['host' => 'HIS_DB_HOST', 'port' => 'HIS_DB_PORT', 'dbname' => 'HIS_DB_NAME', 'user' => 'HIS_DB_USER', 'password' => 'HIS_DB_PASSWORD', 'where' => ' ใน .env'];
    $msg = $e->getMessage();
    $state = (string)($e->errorInfo[0] ?? '');
    return match (true) {
        str_contains($msg, 'could not find driver')
            => 'PHP ยังไม่ได้เปิดส่วนเสริม pdo_pgsql เปิดใน php.ini (extension=pdo_pgsql) แล้วรีสตาร์ทเว็บเซิร์ฟเวอร์',
        str_contains($msg, 'missing HIS'), str_contains($msg, 'invalid HIS')
            => "ค่า HIS ไม่ครบหรือรูปแบบไม่ถูกต้อง ตรวจ {$f['host']} / {$f['port']} / {$f['dbname']} / {$f['user']}{$f['where']}",
        str_contains($msg, 'password authentication failed'), str_contains($msg, 'role "')
            => "ชื่อผู้ใช้หรือรหัสผ่าน HOSxP ไม่ถูกต้อง ตรวจ {$f['user']} / {$f['password']}{$f['where']}",
        str_contains($msg, 'database "') && str_contains($msg, 'does not exist')
            => "ไม่พบฐานข้อมูล HOSxP ตามชื่อใน {$f['dbname']}{$f['where']}",
        str_contains($msg, 'no pg_hba.conf entry')
            => 'เครื่อง HOSxP ไม่อนุญาตให้เครื่องนี้เชื่อมต่อ ให้ผู้ดูแล HOSxP เพิ่มเครื่องนี้ใน pg_hba.conf',
        str_contains($msg, 'could not translate host name')
            => "ไม่รู้จักชื่อเครื่อง HOSxP ตรวจ {$f['host']}{$f['where']}",
        str_contains($msg, 'Connection refused'), str_contains($msg, 'timeout expired'), str_contains($msg, 'could not connect'), $state === '08006', $state === '08001'
            => "ติดต่อเครื่อง HOSxP ไม่ได้ ตรวจ {$f['host']} / {$f['port']}{$f['where']} เครือข่าย และไฟร์วอลล์",
        $state === '42501'
            => 'บัญชี HOSxP นี้ไม่มีสิทธิ์อ่านตาราง officer ให้สิทธิ์ SELECT',
        $state === '42P01'
            => "ไม่พบตาราง officer ฐานใน {$f['dbname']} อาจไม่ใช่ฐาน HOSxP",
        default
            => 'เชื่อมต่อ HOSxP ไม่สำเร็จ (' . ($state ?: 'ไม่ทราบสาเหตุ') . ')',
    };
}

/** ข้อความเมื่อต่อ HOSxP ไม่ได้ สำหรับ API: บอกสาเหตุกว้าง ๆ ไม่ส่งรายละเอียดจากฐาน (ยกเว้น APP_ENV=development) */
function his_error_message(Throwable $e): string
{
    $public = $e instanceof PDOException ? preflight_his_reason($e) : 'เชื่อมต่อ HOSxP ไม่สำเร็จ';
    return app_error_message($public, $e);
}

// อ่านชื่อจาก DDL ที่ installer ใช้ เพื่อไม่ต้องดูแลรายชื่อคอลัมน์ซ้ำ
function preflight_columns(string $ddl): array
{
    preg_match_all('/^\s*`?([a-z_][a-z_0-9]*)`?\s+(?:bigint|int|tinyint|varchar|char|datetime|timestamp|text|date)\b/im', $ddl, $matches);
    return $matches[1];
}

function preflight_checks(): array
{
    // 0. รุ่น PHP (ทุกไฟล์รวมไฟล์นี้ใช้ของ 8.6 รุ่นที่เก่ากว่ามากจะ error ก่อนถึงข้อนี้)
    $checks = [PHP_VERSION_ID >= PREFLIGHT_PHP_MIN
        ? ['label' => 'รุ่น PHP', 'ok' => true, 'message' => 'PHP ' . PHP_VERSION]
        : ['label' => 'รุ่น PHP', 'ok' => false, 'message' => 'PHP ' . PHP_VERSION . ' เก่าเกินไป NapLab ต้องใช้ PHP 8.6 ขึ้นไป']];

    foreach (['pdo_mysql', 'curl', 'mbstring', 'dom', 'fileinfo', 'gd'] as $extension) {
        $ok = extension_loaded($extension) && ($extension !== 'gd' || function_exists('imagewebp'));
        $checks[] = ['label' => 'PHP ' . $extension, 'ok' => $ok,
            'message' => $ok ? 'พร้อม' : ($extension === 'gd' ? 'ต้องเปิด GD ที่รองรับ WebP' : 'เปิดส่วนขยายใน php.ini')];
    }

    // 1. ไฟล์ .env
    $path = config_env_path();
    $missing = PREFLIGHT_ENV_KEYS; // อ่านไฟล์ไม่ได้ = ถือว่ายังไม่มีค่าใดเลย
    if (!is_file($path)) {
        $env = ['ok' => false, 'message' => 'ไม่พบไฟล์ .env ให้คัดลอก .env.example แล้วเปลี่ยนชื่อเป็น .env จากนั้นกรอกค่า'];
    } else {
        try {
            $missing = array_values(array_filter(PREFLIGHT_ENV_KEYS, static fn($k) => trim((string)(config_env()[$k] ?? '')) === ''));
            $env = $missing === []
                ? ['ok' => true, 'message' => $path]
                : ['ok' => false, 'message' => 'ยังไม่ได้กรอก ' . implode(', ', $missing) . " ใน {$path}"];
        } catch (Throwable $e) {
            $env = ['ok' => false, 'message' => "อ่านไฟล์ {$path} ไม่ได้ ตรวจสิทธิ์ให้บัญชีที่รัน PHP อ่านได้"];
        }
    }
    $checks[] = ['label' => 'ไฟล์ตั้งค่า .env'] + $env;
    $hasMysqlKeys = $missing === [];

    // 2. MySQL ของ NapLab และ 3. ตารางที่นำเข้า
    $db = null;
    if (!$hasMysqlKeys) {
        $checks[] = ['label' => 'เชื่อมต่อ MySQL ของ NapLab', 'ok' => null, 'message' => 'ยังไม่ได้ตั้งค่าการเชื่อมต่อฐานข้อมูล NapLab'];
    } else {
        try {
            $db = \NapLab\Database::local();
            $checks[] = ['label' => 'เชื่อมต่อ MySQL ของ NapLab', 'ok' => true, 'message' => 'ฐาน "' . config_local_db_name() . '"'];
        } catch (PDOException $e) {
            $checks[] = ['label' => 'เชื่อมต่อ MySQL ของ NapLab', 'ok' => false, 'message' => app_error_message(preflight_mysql_reason($e), $e)];
        }
    }
    if (!$db) {
        $checks[] = ['label' => 'ตารางของ NapLab', 'ok' => null, 'message' => 'รอเชื่อมต่อ MySQL ได้ก่อน'];
    } else {
        try {
            $schema = require __DIR__ . '/database_schema.php';
            $rows = $db->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()');
            $have = $rows->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
            $lack = [];
            foreach ($schema as $table => $ddl) {
                $missingFields = array_diff(preflight_columns($ddl), $have[$table] ?? []);
                if ($missingFields) $lack[] = $table . ' (' . implode(', ', $missingFields) . ')';
            }
            $checks[] = ['label' => 'ตารางของ NapLab', 'ok' => !$lack,
                'message' => $lack ? 'ขาด ' . implode(', ', $lack) : 'ครบ ' . count($schema) . ' ตาราง'];
        } catch (Throwable) {
            $checks[] = ['label' => 'ตารางของ NapLab', 'ok' => false, 'message' => 'ตรวจโครงสร้างตารางไม่ได้'];
        }
    }

    // 4. HOSxP อ่านอย่างเดียว (HIS_DB_* ใน .env)
    $his = his_config();
    $hisMissing = array_keys(array_filter(['HIS_DB_HOST' => $his['host'], 'HIS_DB_NAME' => $his['dbname'], 'HIS_DB_USER' => $his['username']],
        static fn($v) => trim((string)$v) === ''));
    if ($hisMissing !== []) {
        $checks[] = ['label' => PREFLIGHT_HIS_LABEL, 'ok' => false, 'message' => PREFLIGHT_HIS_NOT_SET];
    } else {
        try {
            \NapLab\Database::his()->query('SELECT 1 FROM officer LIMIT 1');
            $checks[] = ['label' => PREFLIGHT_HIS_LABEL, 'ok' => true, 'message' => 'อ่านตาราง officer ได้'];
        } catch (PDOException $e) {
            $checks[] = ['label' => PREFLIGHT_HIS_LABEL, 'ok' => false, 'message' => app_error_message(preflight_his_reason($e), $e)];
        }
    }

    return $checks;
}

/** ข้อที่ต้องผ่านก่อนเปิดหน้าล็อกอิน (.env, MySQL, ตาราง) ผ่านครบหรือยัง */
function preflight_ready(?array $checks = null): bool
{
    $checks ??= preflight_checks();
    return array_all($checks, static fn($c) => $c['ok'] === true || $c['label'] === PREFLIGHT_HIS_LABEL);
}

/** ข้อความเตือนเรื่อง HOSxP สำหรับหน้าล็อกอิน (ว่าง = ต่อได้) */
function preflight_his_warning(?array $checks = null): string
{
    return array_find($checks ?? preflight_checks(), static fn($c) => $c['label'] === PREFLIGHT_HIS_LABEL && $c['ok'] !== true)['message'] ?? '';
}
