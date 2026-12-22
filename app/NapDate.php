<?php
declare(strict_types=1);

namespace NapLab;

// HIS ค.ศ. 2026-10-15 <-> NAP พ.ศ. 25691015
final class NapDate
{
    /** '2026-10-15' => '25691015' (รูปแบบผิด คืน '') */
    public static function toNap(string $isoDate): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($isoDate));
        if ($date === false) {
            return '';
        }
        $buddhistYear = (int)$date->format('Y') + 543;
        return $buddhistYear . $date->format('md');
    }

    /** '25691015' => '2026-10-15' (รูปแบบผิด คืน '') */
    public static function toIso(string $napDate): string
    {
        $napDate = trim($napDate);
        if (!preg_match('/^\d{8}$/', $napDate)) {
            return '';
        }
        $year  = (int)substr($napDate, 0, 4) - 543;
        $month = (int)substr($napDate, 4, 2);
        $day   = (int)substr($napDate, 6, 2);
        if (!checkdate($month, $day, $year)) {
            return '';
        }
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    // วันที่ตรวจที่ส่งเข้า NAPPLUS ได้: ไม่ใช่อนาคต ไม่เก่าเกิน 3 ปี (เผื่อ 1 วัน เพราะเซิร์ฟเวอร์อาจตั้งเวลา UTC)
    public static function canSend(string $napDate, string $today = 'today'): bool
    {
        $iso = self::toIso($napDate);
        return $iso >= date('Y-m-d', strtotime("$today -3 years")) && $iso <= date('Y-m-d', strtotime("$today +1 day"));
    }

    // ป้ายในหน้าดูผล: 'year' = ปีที่ตรวจผิด, 'date' = ห่างวันที่ส่งตรวจเกิน $maxDays วัน, '' = ปกติ
    public static function resultFlag(string $requestDate, string $resultDate, int $maxDays, string $today = 'today'): string
    {
        $result  = self::toIso($resultDate);
        $request = self::toIso($requestDate);
        $today   = date('Y-m-d', strtotime($today));
        if ($result === '' || ($request === '' && $result <= $today)) {
            return ''; // ไม่รู้วันที่ส่งตรวจ บอกได้แค่ว่าวันที่ตรวจเป็นอนาคตหรือไม่
        }
        $days = new \DateTimeImmutable($request ?: $today)->diff(new \DateTimeImmutable($result))->days;
        return $days > 300 ? 'year' : ($days > $maxDays ? 'date' : '');
    }
}
