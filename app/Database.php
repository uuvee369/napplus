<?php
declare(strict_types=1);

namespace NapLab;

use PDO;

// ทุกที่ขอ connection จากที่นี่ ห้าม new PDO เอง: his() = HOSxP (HIS_DB_*), local() = MySQL ของแอป (NAPLAB_DB_*) ต่อครั้งเดียวต่อ request
final class Database
{
    private static ?PDO $his = null;
    private static ?PDO $local = null;

    public static function his(): PDO
    {
        if (self::$his === null) {
            self::$his = self::connectHis(his_config());
        }
        return self::$his;
    }

    // ค่าว่างหรือมีอักขระที่แทรก DSN ได้ โยน PDOException
    public static function connectHis(array $c): PDO
    {
        $port = filter_var($c['port'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        foreach (['host', 'dbname', 'username'] as $field) {
            if (trim((string)($c[$field] ?? '')) === '') throw new \PDOException("missing HIS {$field}");
        }
        if ($port === false || preg_match('/[;\s=]/', $c['host'] . $c['dbname'])) {
            throw new \PDOException('invalid HIS host, port or dbname');
        }
        $his = new PDO(
            "pgsql:host={$c['host']};port={$port};dbname={$c['dbname']};connect_timeout=8",
            (string)$c['username'],
            (string)($c['password'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $his->exec("SET default_transaction_read_only = on");
        $his->exec("SET client_encoding TO 'UTF8'");
        return $his;
    }

    public static function local(): PDO
    {
        if (self::$local === null) {
            $host = (string)config_get('local_db.host', 'localhost');
            $port = (int)config_get('local_db.port', 3306);
            $name = config_local_db_name();

            self::$local = new PDO(
                "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                (string)config_require('local_db.username'),
                (string)config_get('local_db.password', ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        }
        return self::$local;
    }

    // null ถ้าต่อไม่ได้ (หน้าที่ต้องทำงานต่อแม้ไม่มีฐาน)
    public static function localOrNull(): ?PDO
    {
        try {
            return self::local();
        } catch (\RuntimeException $e) {
            return null;
        }
    }

    // null ถ้าต่อไม่ได้ ข้อความจากฐานมีชื่อเครื่องและบัญชี จึงลง log เท่านั้น
    public static function hisOrNull(): ?PDO
    {
        try {
            return self::his();
        } catch (\RuntimeException $e) {
            error_log('HOSxP connection failed: ' . $e->getMessage());
            return null;
        }
    }
}
