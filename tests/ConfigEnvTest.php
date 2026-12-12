<?php
declare(strict_types=1);

$sample = <<<'ENV'
# ทดสอบโดยไม่ต้องใช้ไฟล์ของเซิร์ฟเวอร์
NAME='โรงพยาบาล "ทดสอบ"'
PASSWORD='ab\\cd\'e#f=$X'
QUOTED="a\"b" # comment
ID=00123
FLAG=false
EMPTY=
VALUE=p@ss;#ok # comment
ENV;
$env = config_parse_env("\xEF\xBB\xBF" . str_replace("\n", "\r\n", $sample));
check('อ่านภาษาไทยจาก .env', $env['NAME'], 'โรงพยาบาล "ทดสอบ"');
check('รักษารหัสผ่านและ $ ตามตัวอักษร', $env['PASSWORD'], 'ab\\cd\'e#f=$X');
check('เครื่องหมายคำพูดคู่และหมายเหตุ', $env['QUOTED'], 'a"b');
check('รักษาเลขศูนย์นำหน้า', $env['ID'], '00123');
check('ไม่แปลงข้อความเป็น boolean', $env['FLAG'], 'false');
check('รักษาค่าว่าง', $env['EMPTY'], '');
check('รักษา # ในค่า', $env['VALUE'], 'p@ss;#ok');
checkError('ปฏิเสธชื่อซ้ำ', fn() => config_parse_env("A=x\nA=y"), 'บรรทัด 2');
checkError('ปฏิเสธ quote ที่ไม่ปิด', fn() => config_parse_env("SECRET='x"), 'บรรทัด 1');
checkError('ปฏิเสธบรรทัดที่อ่านไม่ได้', fn() => config_parse_env('not an assignment'), 'บรรทัด 1');
check('ตัวอย่างครอบคลุมทุกค่า deploy', array_keys(config_parse_env(file_get_contents(__DIR__ . '/../.env.example'))), array_values(CONFIG_ENV_KEYS));
// ต่อ HOSxP ไม่ได้ตอนเปิดหน้าล็อกอิน ห้ามจำค่าว่างไว้ทั้งเซสชัน ไม่งั้นค้นใบด้วย HCODE ว่างจนออกจากระบบ
check('ไม่เก็บ HCODE ว่างลงเซสชัน', (bool)preg_match("/\\\$info\['code'\] !== ''[^;]*\\\$_SESSION\['his_hospital'\] = \\\$info/", file_get_contents(__DIR__ . '/../includes/config.php')), true);
foreach (CONFIG_APP_DEFAULTS as $section => $values) {
    foreach (array_keys($values) as $key) {
        check("มีแหล่งค่าเดียวสำหรับ $section.$key", isset(CONFIG_ENV_KEYS["$section.$key"]), false);
    }
}
