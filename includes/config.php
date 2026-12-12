<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/app_settings.php';

// ออกรุ่นใหม่: แก้เลขนี้แล้วติด git tag v<เลขเดียวกัน>
const APP_VERSION = '0.1.0';

function config_get(string $path, mixed $default = null): mixed {
    if (isset(CONFIG_ENV_KEYS[$path])) return config_env()[CONFIG_ENV_KEYS[$path]] ?? $default;
    [$section, $key] = array_pad(explode('.', $path, 2), 2, '');
    return config_app_settings()[$section][$key] ?? $default;
}

function config_local_db_name(): string {
    return (string)config_get('local_db.dbname', 'naplab_db');
}

/** ชื่อโรงพยาบาล: ที่กรอกในหน้าตั้งค่า ถ้าว่างใช้ opdconfig.hospitalname ใน HOSxP (ต่อไม่ได้ = ว่าง) */
function config_hospital_name(): string {
    return trim((string)config_get('site.hospital_name', '')) ?: his_hospital()['name'];
}

/** HCODE: ที่กรอกในแท็บข้อมูลสถานพยาบาล ถ้าว่างใช้ opdconfig.hospitalcode ใน HOSxP */
function config_hcode(): string {
    return trim((string)config_get('napplus.hcode', '')) ?: his_hospital()['code'];
}

/** HCODE LAB จาก NAPPLUS_HCODE_LAB ใน .env เท่านั้น ไม่ใช้ HCODE แทน (ว่าง = ส่งผลไม่ได้) */
function config_hcode_lab(): string {
    return trim((string)config_get('napplus.hcode_lab', ''));
}

/** ชื่อและรหัสโรงพยาบาลใน HOSxP (opdconfig) อ่านครั้งเดียวต่อเซสชัน ต่อไม่ได้ = ค่าว่าง */
function his_hospital(): array {
    static $info = null;
    if ($info === null && isset($_SESSION['his_hospital'])) $info = $_SESSION['his_hospital'];
    if ($info === null) {
        $info = ['name' => '', 'code' => ''];
        $his = class_exists('\NapLab\Database') ? \NapLab\Database::hisOrNull() : null;
        if ($his) {
            try {
                $row = $his->query('SELECT hospitalname, hospitalcode FROM opdconfig LIMIT 1')->fetch(PDO::FETCH_NUM) ?: ['', ''];
                $info = ['name' => trim((string)$row[0]), 'code' => trim((string)$row[1])];
            } catch (Throwable $e) {
                error_log('his_hospital: ' . $e->getMessage());
            }
        }
        // ต่อไม่ได้ชั่วคราวไม่จำค่าว่าง ไม่งั้นค้นใบด้วย HCODE ว่างไปทั้งเซสชัน
        if ($info['code'] !== '' && session_status() === PHP_SESSION_ACTIVE) $_SESSION['his_hospital'] = $info;
    }
    return $info;
}

/** ตราที่อัปโหลดในหน้าตั้งค่า ถ้าไม่มีใช้รูปจาก HOSxP (api/hospital_emblem.php) */
function hospital_emblem_url(): string {
    foreach (['png', 'jpg', 'webp', 'gif'] as $ext) {
        $file = dirname(__DIR__) . "/public/uploads/banner_logo/banner_logo.{$ext}";
        if (file_exists($file)) return "uploads/banner_logo/banner_logo.{$ext}?v=" . filemtime($file);
    }
    return 'api/hospital_emblem.php';
}

/** รูปจาก HOSxP เป็น JPEG พื้นขาว ตัดเป็นวงกลมไม่ให้เห็นมุมขาวในโหมดมืด (รูปที่อัปโหลดไม่ตัด) */
function hospital_emblem_class(): string {
    return str_starts_with(hospital_emblem_url(), 'api/') ? 'rounded-circle' : '';
}

function config_get_list(string $path, array $default = []): array {
    $val = config_get($path, null);
    if (is_array($val)) {
        $list = $val;
    } elseif (is_string($val) && $val !== '') {
        $list = preg_split('/[,\s]+/', trim($val), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    } else {
        $list = $default;
    }
    
    $list = array_map(fn($x) => trim((string)$x), $list);
    $list = array_filter($list, strlen(...));
    return $list |> array_unique(...) |> array_values(...);
}

/** รหัสรายการแล็บใน HOSxP ของกลุ่ม hiv | pcr | cd4 | vl | bc จากหน้าตั้งค่าเท่านั้น (ยังไม่ได้ตั้ง = []) */
function config_lab_codes(string $group): array {
    $keys = [
        'hiv' => ['lab.hiv_codes'],
        'pcr' => ['lab.pcr_codes'],
        'cd4' => ['lab.code_cd4_pct', 'lab.code_cd4_abs'],
        'vl'  => ['lab.code_vl_display', 'lab.code_vl_log10'],
        'bc'  => ['bc.code_wbc', 'bc.code_hb', 'bc.code_cr', 'bc.code_chol', 'bc.code_fbs', 'bc.code_tg', 'bc.code_sgpt_alt'],
    ][$group] ?? [];
    $codes = [];
    foreach ($keys as $key) $codes = array_merge($codes, config_get_list($key));
    return array_values(array_unique($codes));
}

function config_require(string $path): string {
    $v = config_get($path, null);
    if ($v === null || $v === '') {
        throw new RuntimeException("Missing required config: {$path}");
    }
    return (string)$v;
}

// ข้อความดิบลง log เสมอ APP_ENV=development แสดงข้อความดิบแทนข้อความไทย
function app_error_message(string $public, Throwable $e): string {
    error_log($public . ': ' . $e->getMessage());
    return config_get('app.env', 'production') === 'development' ? $e->getMessage() : $public;
}

// ค่าลับจาก .env
require_once __DIR__ . '/secrets.php';
