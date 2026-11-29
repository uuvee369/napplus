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
}
