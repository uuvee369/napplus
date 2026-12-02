<?php
declare(strict_types=1);

// ค่าของแอปที่บันทึกใน MySQL ของ NapLab เท่านั้น
const CONFIG_APP_DEFAULTS = [
    'site' => ['hospital_name' => ''], // ว่าง = ใช้ชื่อจาก HOSxP (config_hospital_name)
    'napplus' => ['hcode' => '', 'hcode_lab' => ''],
    // รหัสแล็บของแต่ละ รพ. ไม่เหมือนกัน เริ่มว่าง ให้ผู้ดูแลเลือกจากรายการใน HOSxP ในหน้าตั้งค่า
    'lab' => ['hiv_codes' => '', 'pcr_codes' => '', 'code_cd4_pct' => '', 'code_cd4_abs' => '', 'code_vl_display' => '', 'code_vl_log10' => ''],
    'bc' => ['code_wbc' => '', 'code_hb' => '', 'code_cr' => '', 'code_chol' => '', 'code_fbs' => '', 'code_tg' => '', 'code_sgpt_alt' => ''],
];

function config_app_settings(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    require_once __DIR__ . '/../app/Database.php';
    $rows = \NapLab\Database::local()->query('SELECT setting_key, setting_value FROM app_settings');
    $settings = [];
    foreach ($rows as $row) {
        [$section, $key] = explode('.', $row['setting_key'], 2);
        $settings[$section][$key] = $row['setting_value'];
    }
    // ตารางที่นำเข้ามาว่างหรือขาดบางค่า ใช้ค่าเริ่มต้นไปก่อน ผู้ดูแลบันทึกค่าจริงในหน้าตั้งค่า
    return $cache = array_replace_recursive(CONFIG_APP_DEFAULTS, $settings);
}

// ผู้เรียกส่งเฉพาะคีย์ที่อนุญาต การรัน installer ซ้ำจะเก็บค่าที่มีอยู่
function config_store_settings(PDO $db, array $settings, bool $onlyMissing = false): void {
    $update = $onlyMissing ? 'setting_key = setting_key' : 'setting_value = ?';
    $sql = 'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE ' . $update;
    $db->beginTransaction();
    try {
        $stmt = $db->prepare($sql);
        foreach ($settings as $section => $items) {
            foreach ($items as $key => $value) {
                $args = [$section . '.' . $key, (string)$value];
                if (!$onlyMissing) $args[] = (string)$value;
                $stmt->execute($args);
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
