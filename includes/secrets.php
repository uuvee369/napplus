<?php
declare(strict_types=1);

// ค่าลับอ่านจาก .env เท่านั้น (HIS_DB_*, NAPPLUS_*) ไม่เก็บในฐาน ไม่มีช่องแก้ในหน้าเว็บ

require_once __DIR__ . '/config.php';

const HIS_ENV_KEYS = ['host' => 'HIS_DB_HOST', 'port' => 'HIS_DB_PORT', 'dbname' => 'HIS_DB_NAME', 'username' => 'HIS_DB_USER', 'password' => 'HIS_DB_PASSWORD'];
const NAP_AUTH_ENV_KEYS = ['username' => 'NAPPLUS_USER', 'password' => 'NAPPLUS_PASSWORD'];

/** ค่าจาก .env ตามรายการ [ช่อง => คีย์] ช่องที่ว่างใช้ $defaults */
function secret_env_values(array $env, array $envKeys, array $defaults = []): array
{
    $values = [];
    foreach ($envKeys as $field => $envKey) {
        $value = trim((string)($env[$envKey] ?? ''));
        $values[$field] = $value !== '' ? (string)$env[$envKey] : (string)($defaults[$field] ?? '');
    }
    return $values;
}

function his_config_from(array $env): array
{
    $config = secret_env_values($env, HIS_ENV_KEYS, ['port' => '5432']);
    if (trim($env['HIS_DB_SSL_CA'] ?? '') !== '') $config['ssl_ca'] = trim($env['HIS_DB_SSL_CA']);
    return $config;
}

function his_config(): array
{
    static $config = null;
    return $config ??= his_config_from(config_env());
}

function napplus_config_from(array $env): array
{
    return secret_env_values($env, NAP_AUTH_ENV_KEYS);
}

function napplus_config(): array
{
    static $config = null;
    return $config ??= napplus_config_from(config_env());
}

/** ตั้งบัญชี NAPPLUS ครบหรือยัง (หน้าที่เรียก NAP แบบเสริมใช้ข้ามเมื่อยังไม่ตั้ง) */
function napplus_configured(): bool
{
    $c = napplus_config();
    return trim($c['username']) !== '' && $c['password'] !== '';
}
