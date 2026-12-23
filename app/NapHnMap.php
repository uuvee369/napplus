<?php
declare(strict_types=1);

namespace NapLab;

use PDO;

// เลข NAP -> HN: API ไม่ส่ง HN และ clinicmember.nap_number มักว่าง จึงเก็บคู่ที่ดึงจากเว็บ NAPPLUS ใน nap_hn_map
final class NapHnMap
{
    // รวม NBSP / zero-width ที่ติดมากับเลข NAP
    public static function normalize(string $napId): string
    {
        $napId = str_replace(["\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\x8C", "\xE2\x80\x8D"], '', $napId);
        return (string)preg_replace('/\s+/u', '', $napId);
    }

    public static function hn(string $napId): ?string
    {
        return self::hns([$napId])[$napId] ?? null;
    }

    // ค้นครั้งละกลุ่ม ใช้ทะเบียนของแอปก่อน ถ้าไม่มีจึงดู clinicmember
    public static function hns(array $ids, ?PDO $local = null, ?PDO $his = null): array
    {
        $keys = [];
        foreach ($ids as $id) {
            $key = self::normalize((string)$id);
            if ($key !== '') $keys[$id] = $key;
        }
        $map = [];
        foreach (array_chunk(array_unique($keys), 250) as $batch) {
            $local ??= Database::local();
            $in = implode(',', array_fill(0, count($batch), '?'));
            $stmt = $local->prepare("SELECT nap_id, hn FROM nap_hn_map WHERE nap_id IN ($in)");
            $stmt->execute($batch);
            foreach ($stmt as $row) {
                $hn = trim((string)$row['hn']);
                if ($hn !== '') $map[$row['nap_id']] = $hn;
            }
            $missing = array_values(array_diff($batch, array_keys($map)));
            if (!$missing) continue;
            $his ??= Database::his();
            $in = implode(',', array_fill(0, count($missing), '?'));
            $column = "REPLACE(REPLACE(REPLACE(TRIM(nap_number), ' ', ''), CHR(9), ''), CHR(160), '')";
            $stmt = $his->prepare("SELECT DISTINCT $column AS nap, hn FROM clinicmember
                WHERE $column IN ($in) AND hn IS NOT NULL");
            $stmt->execute($missing);
            foreach ($stmt as $row) {
                $nap = $row['nap'];
                $hn = trim((string)$row['hn']);
                $map[$nap] = array_key_exists($nap, $map) || $hn === '' ? null : $hn;
            }
        }
        return array_map(static fn($key) => $map[$key] ?? null, $keys);
    }

    public static function save(PDO $local, string $napId, string $hn): void
    {
        $local->prepare('
            INSERT INTO nap_hn_map (nap_id, hn) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE hn = VALUES(hn)
        ')->execute([self::normalize($napId), trim($hn)]);
    }
}
