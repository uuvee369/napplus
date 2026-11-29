<?php
declare(strict_types=1);

namespace NapLab;

use PDO;
use Throwable;

// เลข NAP -> HN: API ไม่ส่ง HN และ clinicmember.nap_number มักว่าง จึงเก็บคู่ที่ดึงจากเว็บ NAPPLUS ใน nap_hn_map
final class NapHnMap
{
    // รวม NBSP / zero-width ที่ติดมากับเลข NAP
    public static function normalize(string $napId): string
    {
        $napId = str_replace(["\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\x8C", "\xE2\x80\x8D"], '', $napId);
        return (string)preg_replace('/\s+/u', '', $napId);
    }

    // ดูตารางของแอปก่อน ไม่เจอค่อยดู clinicmember
    public static function hn(string $napId): ?string
    {
        $napId = self::normalize($napId);
        if ($napId === '') {
            return null;
        }

        try {
            $st = Database::local()->prepare('SELECT hn FROM nap_hn_map WHERE nap_id = ?');
            $st->execute([$napId]);
            $hn = $st->fetchColumn();
            if ($hn !== false && $hn !== '') {
                return (string)$hn;
            }
        } catch (Throwable $e) {
            // ฐานของแอปเชื่อมไม่ได้ หรือยังไม่มีตาราง: ใช้ HOSxP อย่างเดียว
            error_log('NapHnMap local lookup: ' . $e->getMessage());
        }

        $st = Database::his()->prepare("
            SELECT DISTINCT hn FROM clinicmember
             WHERE REPLACE(REPLACE(REPLACE(TRIM(nap_number), ' ', ''), CHR(9), ''), CHR(160), '') = ?
               AND hn IS NOT NULL
            LIMIT 2
        ");
        $st->execute([$napId]);
        $matches = $st->fetchAll(PDO::FETCH_COLUMN);
        return count($matches) === 1 && $matches[0] !== '' ? (string)$matches[0] : null;
    }

    public static function save(PDO $local, string $napId, string $hn): void
    {
        $local->prepare('
            INSERT INTO nap_hn_map (nap_id, hn) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE hn = VALUES(hn)
        ')->execute([self::normalize($napId), trim($hn)]);
    }
}
