<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/preflight.php';

// ── ค่า HIS อ่านจาก .env เท่านั้น ──
$env = ['HIS_DB_HOST' => '10.0.0.1', 'HIS_DB_NAME' => 'hos', 'HIS_DB_USER' => 'reader', 'HIS_DB_PASSWORD' => 'envpass'];
check('HIS ใช้ค่าจาก .env และ port เริ่มต้น 5432', his_config_from($env),
    ['host' => '10.0.0.1', 'port' => '5432', 'dbname' => 'hos', 'username' => 'reader', 'password' => 'envpass']);
check('HIS ไม่มีค่า = ว่าง', his_config_from([])['host'], '');

// ── ต่อ HIS: ค่าที่แทรก DSN ได้ถูกปฏิเสธก่อนต่อ ──
checkError('host มี ; ถูกปฏิเสธ', fn() => \NapLab\Database::connectHis(['host' => 'h;sslmode=disable', 'port' => '5432', 'dbname' => 'x', 'username' => 'u']), 'invalid HIS');
checkError('ชื่อฐานว่างถูกปฏิเสธ', fn() => \NapLab\Database::connectHis(['host' => 'h', 'port' => '5432', 'dbname' => '', 'username' => 'u']), 'missing HIS');
checkError('port ผิดถูกปฏิเสธ', fn() => \NapLab\Database::connectHis(['host' => 'h', 'port' => '70000', 'dbname' => 'x', 'username' => 'u']), 'invalid HIS');
check('ข้อความเมื่อค่า HIS ผิดชี้ไปที่ .env',
    str_contains(preflight_his_reason(new PDOException('invalid HIS host, port or dbname')), 'HIS_DB_HOST'), true);

// ── บัญชี NAPPLUS อ่านจาก .env เท่านั้น ──
check('NAPPLUS ใช้ค่าจาก .env', napplus_config_from(['NAPPLUS_USER' => 'LAB11111', 'NAPPLUS_PASSWORD' => 'envkey']),
    ['username' => 'LAB11111', 'password' => 'envkey']);
check('NAPPLUS ไม่มีค่า = ว่าง', napplus_config_from([]), ['username' => '', 'password' => '']);

$noCa = __DIR__ . '/missing-demo-ca.pem';
$pg = his_config_from(['HIS_DB_HOST'=>'db.example.invalid','HIS_DB_USER'=>'demo','HIS_DB_NAME'=>'demo','HIS_DB_SSL_CA'=>$noCa]);
check('อ่าน CA ตามค่าติดตั้ง', $pg['ssl_ca'], $noCa);
checkError('หยุดก่อนเปิด PostgreSQL เมื่ออ่าน CA ไม่ได้', fn() => \NapLab\Database::connectHis($pg), 'CA file');
checkError('หยุดก่อนเปิด MySQL เมื่ออ่าน CA ไม่ได้', fn() => \NapLab\Database::connectLocal('db.example.invalid', 3306, 'demo', 'demo', '', $noCa), 'CA file');
