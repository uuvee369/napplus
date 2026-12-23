<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/user_access.php';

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
    try {
        \NapLab\RequestSearch::bcCodes($settings);
    } catch (\NapLab\LabValueError $e) {
        throw new RuntimeException($e->getMessage());
    }
    // ว่างได้: ใช้รหัสจาก HOSxP (config_hcode)
    $hcode = $settings['napplus']['hcode'];
    if ($hcode !== '' && !preg_match('/^\d{5}$/D', $hcode)) throw new RuntimeException('HCODE ต้องเป็นตัวเลข 5 หลัก');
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
               COALESCE(NULLIF(TRIM(p.name), ''), NULLIF(TRIM(d.provider_id_position), '')) AS position_name
          FROM officer o
          LEFT JOIN doctor d ON d.code = o.officer_doctor_code
          LEFT JOIN doctor_position p ON p.id = d.position_id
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
               COALESCE(NULLIF(TRIM(p.name), ''), NULLIF(TRIM(d.provider_id_position), '')) AS position_name
          FROM officer o
          LEFT JOIN doctor d ON d.code = o.officer_doctor_code
          LEFT JOIN doctor_position p ON p.id = d.position_id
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
            'role'          => isset(ACCESS_ROLES[$role]) ? $role : 'staff',
        ];
    }

    // บัญชีผู้ดูแลของ NapLab เป็น Admin อยู่แล้ว ไม่เก็บปนในรายชื่อสิทธิ์ของผู้ใช้ HOSxP
    $usersMap = array_filter($usersMap, static fn($uid) => !local_admin_exists($local, (string)$uid), ARRAY_FILTER_USE_KEY);
    if (!isset($usersMap[$currentUser]) && !local_admin_exists($local, $currentUser)) {
        $usersMap[$currentUser] = ['display_name' => $currentInfo['display_name'] ?: $currentUser,
            'position_name' => $currentInfo['position_name'], 'role' => 'admin'];
    }
    if (!array_any($usersMap, fn($u) => role_can($u['role'], 'admin'))) {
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
