<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/preflight.php';

// PDOException ปลอมที่มี errorInfo แบบที่ PDO ส่งมาจริงตอนต่อไม่ได้
$pdoError = function (array $info): PDOException {
    $e = new PDOException("SQLSTATE[{$info[0]}] [{$info[1]}] {$info[2]}", (int)$info[1]);
    $e->errorInfo = $info;
    return $e;
};

check('MySQL ติดต่อเครื่องไม่ได้',
    str_contains(preflight_mysql_reason($pdoError(['HY000', 2002, 'target machine actively refused it'])), 'NAPLAB_DB_HOST'), true);
check('MySQL รหัสผ่านผิด',
    str_contains(preflight_mysql_reason($pdoError(['HY000', 1045, "Access denied for user 'x'"])), 'NAPLAB_DB_PASSWORD'), true);
check('MySQL ไม่พบฐานหรือไม่มีสิทธิ์',
    str_contains(preflight_mysql_reason($pdoError(['42000', 1044, 'Access denied to database'])), 'NAPLAB_DB_NAME'), true);
check('MySQL รหัสอื่นบอกรหัส',
    str_contains(preflight_mysql_reason($pdoError(['HY000', 9999, 'other'])), '9999'), true);

$his = fn(string $state, string $msg) => preflight_his_reason($pdoError([$state, 7, $msg]));
check('HOSxP ติดต่อเครื่องไม่ได้', str_contains($his('08006', 'connection to server at "127.0.0.1", port 5999 failed: Connection refused'), 'HIS_DB_PORT'), true);
check('HOSxP ชื่อเครื่องผิด', str_contains($his('08006', 'could not translate host name "x" to address'), 'HIS_DB_HOST'), true);
check('HOSxP รหัสผ่านผิด', str_contains($his('08006', 'FATAL:  password authentication failed for user "x"'), 'HIS_DB_PASSWORD'), true);
check('HOSxP ไม่พบฐาน', str_contains($his('08006', 'FATAL:  database "hos" does not exist'), 'HIS_DB_NAME'), true);
check('HOSxP ไม่อนุญาตเครื่องนี้', str_contains($his('08006', 'no pg_hba.conf entry for host'), 'pg_hba.conf'), true);
check('HOSxP ไม่มีสิทธิ์อ่าน officer', str_contains($his('42501', 'permission denied for table officer'), 'SELECT'), true);
check('ข้อความไม่มีรายละเอียดดิบจากฐาน', str_contains($his('08006', 'password authentication failed for user "secret_user"'), 'secret_user'), false);

// ── ส่วนเสริมของ PHP ยังไม่เปิด และรุ่น PHP ──
check('PHP ไม่มี pdo_pgsql บอกให้เปิดใน php.ini', str_contains(preflight_his_reason(new PDOException('could not find driver')), 'pdo_pgsql'), true);
check('PHP ไม่มี pdo_mysql บอกให้เปิดใน php.ini', str_contains(preflight_mysql_reason(new PDOException('could not find driver')), 'pdo_mysql'), true);
check('ข้อแรกของการตรวจคือรุ่น PHP', [preflight_checks()[0]['label'], preflight_checks()[0]['ok']], ['รุ่น PHP', PHP_VERSION_ID >= 80600]);

$dump = file_get_contents(__DIR__ . '/../napplus.sql');
foreach (require __DIR__ . '/../includes/database_schema.php' as $table => $ddl) {
    preg_match('/CREATE TABLE `' . $table . '` \((.*?)\) ENGINE=/si', $dump, $match);
    $expected = preflight_columns($ddl);
    $actual = preflight_columns($match[1] ?? '');
    sort($expected);
    sort($actual);
    check("ตาราง $table มีคอลัมน์ตาม schema", $actual, $expected);
    check("ต้องมีคอลัมน์ใน $table", count($actual) > 0, true);
}
