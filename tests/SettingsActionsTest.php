<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/settings_actions.php';

// ตำแหน่งในแท็บสิทธิ์ต้องมาจาก doctor แถวเดียวกับตอนล็อกอิน (จับด้วย cid ได้ตำแหน่งน้อยกว่ามาก)
$actionsSrc = file_get_contents(__DIR__ . '/../includes/settings_actions.php');
check('แท็บสิทธิ์ join doctor แบบเดียวกับล็อกอิน', substr_count($actionsSrc, 'd.code = o.officer_doctor_code'), 2);
$cidJoins = array_filter([...glob(__DIR__ . '/../includes/*.php'), ...glob(__DIR__ . '/../public/*.php'), ...glob(__DIR__ . '/../public/api/*.php')],
    fn($f) => str_contains(file_get_contents($f), 'd.cid = o.officer_cid'));
check('ไม่มีที่ไหนจับตำแหน่งด้วย cid', array_map(basename(...), array_values($cidJoins)), []);

// ตำแหน่งที่ตั้งใน HOSxP (doctor_position) มีเกือบทุกคน ช่องของ Provider ID มีแค่บางคน ทุกที่ต้องอ่านแบบเดียวกัน
foreach (['includes/settings_actions.php' => 2, 'public/login_verify.php' => 1, 'public/api/usage_logs.php' => 1] as $file => $count) {
    check("ตำแหน่งจาก doctor_position ก่อน: $file", substr_count(file_get_contents(__DIR__ . "/../$file"),
        "COALESCE(NULLIF(TRIM(p.name), ''), NULLIF(TRIM(d.provider_id_position), '')) AS position_name"), $count);
}

// ชื่อเจ้าหน้าที่จาก HOSxP อาจมี UTF-8 เสีย ไม่ให้ json_encode คืน false แล้วหน้าว่าง
check('ประวัติการใช้งานทน UTF-8 เสีย', str_contains(file_get_contents(__DIR__ . '/../public/api/usage_logs.php'), "'count'   => count(\$rows)\n        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)"), true);

// ── บันทึกสิทธิ์: ใช้ SQLite ในหน่วยความจำแทนฐาน NapLab ──
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE settings_access (user_id TEXT, display_name TEXT, position_name TEXT, role TEXT)');
$me = ['display_name' => 'ฉัน', 'position_name' => 'นักเทคนิค'];
$rows = fn() => $db->query('SELECT user_id, role FROM settings_access ORDER BY user_id')->fetchAll(PDO::FETCH_KEY_PAIR);

check('บันทึกสิทธิ์: ข้อความ',
    permissions_save($db, null, [['user_id' => 'admin1', 'role' => 'admin'], ['user_id' => 'staff1', 'role' => 'staff']], 'admin1', $me),
    'บันทึกสิทธิ์เรียบร้อยแล้ว');
check('บันทึกสิทธิ์: แทนรายชื่อเดิมทั้งหมด', $rows(), ['admin1' => 'admin', 'staff1' => 'staff']);

permissions_save($db, null, [['user_id' => 'staff1', 'role' => 'admin']], 'me', $me);
check('ผู้บันทึกไม่อยู่ในรายชื่อ ถูกเพิ่มเป็น Admin', $rows(), ['me' => 'admin', 'staff1' => 'admin']);

checkError('ต้องมี Admin อย่างน้อยหนึ่งคน',
    fn() => permissions_save($db, null, [['user_id' => 'me', 'role' => 'staff']], 'me', $me), 'อย่างน้อยหนึ่งคน');
check('บันทึกไม่ผ่าน รายชื่อเดิมยังอยู่', $rows(), ['me' => 'admin', 'staff1' => 'admin']);

permissions_save($db, null, [['user_id' => 'me', 'role' => 'admin'], ['user_id' => "bad' id", 'role' => 'admin'], 'not-an-array', ['user_id' => 'x1', 'role' => 'root']], 'me', $me);
check('ข้ามชื่อผู้ใช้ไม่ถูกต้อง และ role แปลกเป็น staff', $rows(), ['me' => 'admin', 'x1' => 'staff']);

// ── ตรวจค่าตั้งค่า: ทุกกรณีโยนก่อนบันทึก ──
$valid = CONFIG_APP_DEFAULTS;
$valid['napplus']['hcode'] = '12345';
$with = function (string $section, string $key, string $value) use ($valid): array {
    $valid[$section][$key] = $value;
    return $valid;
};
checkError('ตั้งค่าไม่ครบ', fn() => settings_save($db, ['site' => $valid['site']]), 'ไม่ครบ');
checkError('HCODE ไม่ใช่ 5 หลัก', fn() => settings_save($db, $with('napplus', 'hcode', '1234')), 'HCODE');
// ฐานทดสอบไม่มีตาราง app_settings จึงล้มตอนบันทึก แต่ต้องผ่านการตรวจ HCODE มาก่อน
try { settings_save($db, $with('napplus', 'hcode', '')); $hcodeError = ''; } catch (RuntimeException $e) { $hcodeError = $e->getMessage(); }
check('HCODE ว่างได้ (ใช้รหัสจาก HOSxP)', str_contains($hcodeError, 'HCODE'), false);
checkError('รหัสแล็บมีตัวอักษร', fn() => settings_save($db, $with('bc', 'code_wbc', '4,a')), 'ตัวเลข');

// ── ผู้บันทึกเป็นบัญชีผู้ดูแลของ NapLab: ไม่ถูกใส่ในรายชื่อสิทธิ์ และชื่อนั้นถูกตัดออกถ้าส่งมา ──
$db->exec('CREATE TABLE naplab_admins (username TEXT PRIMARY KEY, password_hash TEXT)');
$db->exec("INSERT INTO naplab_admins VALUES ('naplab-admin', 'x')");
permissions_save($db, null, [['user_id' => 'his-admin', 'role' => 'admin'], ['user_id' => 'naplab-admin', 'role' => 'admin']], 'naplab-admin', $me);
check('บัญชีผู้ดูแลของ NapLab ไม่อยู่ในรายชื่อสิทธิ์', $rows(), ['his-admin' => 'admin']);
checkError('บัญชี NapLab บันทึกโดยไม่มี Admin จาก HOSxP ไม่ได้',
    fn() => permissions_save($db, null, [['user_id' => 'staff9', 'role' => 'staff']], 'naplab-admin', $me), 'อย่างน้อยหนึ่งคน');

$overlap = CONFIG_APP_DEFAULTS;
$overlap['bc']['code_hb'] = '900001';
$overlap['bc']['code_cr'] = '0900001';
checkError('รหัสซ้ำข้ามรายการ BC', fn() => settings_save($db, $overlap), 'ซ้ำ');
$overlap['bc']['code_cr'] = '';
$overlap['lab']['hiv_codes'] = '900001';
checkError('รหัสซ้ำข้ามกลุ่ม', fn() => settings_save($db, $overlap), 'ซ้ำ');
checkError('ปิดการส่งเมื่อข้อมูลเก่ามีรหัสซ้ำ', fn() => \NapLab\RequestSearch::bcCodes($overlap), 'ซ้ำ');
