<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/admin_account.php';

// งานบันทึกของหน้า settings.php (ฟอร์มส่งกลับมาที่หน้านั้น) ข้อมูลไม่ผ่านจะโยน RuntimeException พร้อมข้อความภาษาไทย

function settings_save(PDO $db, array $post): void
{
    $settings = [];
    foreach (CONFIG_APP_DEFAULTS as $section => $fields) {
        foreach ($fields as $key => $_) {
            $value = $post[$section][$key] ?? null;
            if (!is_string($value)) throw new RuntimeException('ข้อมูลการตั้งค่าไม่ครบ');
            $value = trim($value);
            if ($section === 'lab' || $section === 'bc') {
                $codes = preg_split('/[,\s]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
                if (array_filter($codes, static fn($c) => !ctype_digit($c))) throw new RuntimeException('รหัสแล็บต้องเป็นตัวเลข');
                $value = implode(',', $codes);
            }
            $settings[$section][$key] = $value;
        }
    }
    // ช่องผลคู่เดียวกันห้ามใช้รหัสซ้ำกัน ไม่งั้นแยกไม่ได้ว่าผลเป็นของช่องไหน (HIV/PCR: ส่งผลผิดประเภท, CD4/VL: api/compare.php)
    foreach (['HIV/PCR' => ['hiv_codes', 'pcr_codes'], 'CD4' => ['code_cd4_pct', 'code_cd4_abs'], 'VL' => ['code_vl_display', 'code_vl_log10']] as $name => [$a, $b]) {
        if ($settings['lab'][$a] !== '' && $settings['lab'][$b] !== ''
            && array_intersect(explode(',', $settings['lab'][$a]), explode(',', $settings['lab'][$b]))) {
            throw new RuntimeException("รหัสแล็บ {$name} ซ้ำกันระหว่างสองช่อง");
        }
    }
    // ว่างได้: HCODE ใช้รหัสจาก HOSxP, HCODE LAB ใช้ HCODE (config_hcode / config_hcode_lab)
    foreach (['hcode', 'hcode_lab'] as $key) {
        $value = $settings['napplus'][$key];
        if ($value !== '' && !preg_match('/^\d{5}$/D', $value)) throw new RuntimeException('HCODE ต้องเป็นตัวเลข 5 หลัก');
    }
    try {
        config_store_settings($db, $settings);
    } catch (Throwable $e) {
        throw new RuntimeException('อ่านหรือบันทึกการตั้งค่าในฐาน NapLab ไม่สำเร็จ');
    }
}

/** เจ้าหน้าที่ที่ยังใช้งานใน HOSxP (อ่านอย่างเดียว) ใช้เป็นรายชื่อให้เลือกสิทธิ์ */
function his_officers(PDO $his): array
{
    return $his->query("
        SELECT o.officer_login_name,
               COALESCE(NULLIF(TRIM(o.officer_name), ''), o.officer_login_name) AS display_name,
               NULLIF(TRIM(d.provider_id_position), '') AS position_name
          FROM officer o
          LEFT JOIN doctor d ON d.cid = o.officer_cid
         WHERE o.officer_active = 'Y'
         ORDER BY o.officer_name, o.officer_login_name
    ")->fetchAll(PDO::FETCH_ASSOC);
}

/** ชื่อและตำแหน่งจาก HOSxP ของผู้ใช้ตามรายชื่อ login: [login => ['display_name' => ..., 'position_name' => ...]] */
function his_officer_names(PDO $his, array $logins): array
{
    if ($logins === []) return [];
    $stmt = $his->prepare("
        SELECT o.officer_login_name,
               COALESCE(NULLIF(TRIM(o.officer_name), ''), o.officer_login_name) AS display_name,
               NULLIF(TRIM(d.provider_id_position), '') AS position_name
          FROM officer o
          LEFT JOIN doctor d ON d.cid = o.officer_cid
         WHERE o.officer_login_name IN (" . implode(',', array_fill(0, count($logins), '?')) . ")
    ");
    $stmt->execute(array_values($logins));
    $names = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $names[$row['officer_login_name']] = $row;
    }
    return $names;
}

// แทนรายชื่อสิทธิ์ทั้งหมด ผู้บันทึกเป็น Admin เสมอ กันล็อกตัวเองออก
function permissions_save(PDO $local, ?PDO $his, array $rawUsers, string $currentUser, array $currentInfo): string
{
    $usersMap = [];
    foreach ($rawUsers as $item) {
        if (!is_array($item)) continue;
        $uid  = trim((string)($item['user_id'] ?? ''));
        $role = strtolower(trim((string)($item['role'] ?? 'staff')));
        if ($uid === '' || !preg_match('/^[\w\-\.@]+$/u', $uid)) continue;
        $usersMap[$uid] = [
            'display_name'  => trim((string)($item['display_name'] ?? '')) ?: $uid,
            'position_name' => trim((string)($item['position_name'] ?? '')),
            'role'          => $role === 'admin' ? 'admin' : 'staff',
        ];
    }

    // บัญชีผู้ดูแลของ NapLab เป็น Admin อยู่แล้ว ไม่เก็บปนในรายชื่อสิทธิ์ของผู้ใช้ HOSxP
    $usersMap = array_filter($usersMap, static fn($uid) => !local_admin_exists($local, (string)$uid), ARRAY_FILTER_USE_KEY);
    if (!isset($usersMap[$currentUser]) && !local_admin_exists($local, $currentUser)) {
        $usersMap[$currentUser] = ['display_name' => $currentInfo['display_name'] ?: $currentUser,
            'position_name' => $currentInfo['position_name'], 'role' => 'admin'];
    }
    if (!in_array('admin', array_column($usersMap, 'role'), true)) {
        throw new RuntimeException('กรุณาเก็บผู้ดูแลระบบไว้อย่างน้อยหนึ่งคน');
    }

    // เติมชื่อ/ตำแหน่งที่ยังว่างจาก HOSxP ถ้าเชื่อมต่อได้
    if ($his instanceof PDO) {
        try {
            foreach (his_officer_names($his, array_keys($usersMap)) as $login => $row) {
                if ($usersMap[$login]['display_name'] === $login && !empty($row['display_name'])) {
                    $usersMap[$login]['display_name'] = $row['display_name'];
                }
                if ($usersMap[$login]['position_name'] === '' && !empty($row['position_name'])) {
                    $usersMap[$login]['position_name'] = $row['position_name'];
                }
            }
        } catch (Throwable $e) {}
    }

    try {
        $local->beginTransaction();
        $local->exec('DELETE FROM `settings_access`');
        $stmt = $local->prepare('INSERT INTO `settings_access` (`user_id`, `display_name`, `position_name`, `role`) VALUES (?, ?, ?, ?)');
        foreach ($usersMap as $uid => $info) {
            $stmt->execute([$uid, $info['display_name'], $info['position_name'] ?: null, $info['role']]);
        }
        $local->commit();
    } catch (PDOException $e) {
        if ($local->inTransaction()) $local->rollBack();
        throw new RuntimeException('บันทึกสิทธิ์ในฐาน NapLab ไม่สำเร็จ');
    }

    return 'บันทึกสิทธิ์เรียบร้อยแล้ว';
}
