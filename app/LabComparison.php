<?php
declare(strict_types=1);

namespace NapLab;

use PDO;

final class LabComparison
{
    /** ค่าจาก NAP ที่ต้องเห็นในใบสั่งเดียวกัน พร้อมชื่อช่องที่ใช้บนหน้าจอ */
    public static function expected(LabType $type, array $values): array
    {
        $first = trim((string)($values['result1'] ?? ''));
        $second = trim((string)($values['result2'] ?? ''));
        if ($type === LabType::Cd4) {
            return ['%CD4' => $first, 'Abs.CD4' => $second];
        }
        $display = trim($first . ' ' . $second);
        if ($second === '' && in_array($first, ['=', '<', '>', '<=', '>=', '≤', '≥'], true)) {
            $display = '';
        }
        $value = self::normalize($display);
        $log = '';
        if (preg_match('/^(<=|>=|<|>)?(\d+(?:\.\d+)?)$/D', $value, $m) && (float)$m[2] > 0) {
            $log = $m[1] . number_format(log10((float)$m[2]), 2, '.', '');
        }
        return ['VL' => $display, 'VL log10' => $log];
    }

    /** รักษาเครื่องหมายขีดจำกัดและค่า 0 เมื่อเทียบตัวเลข */
    private static function normalize(string $value, bool $percent = false): string
    {
        $s = trim(strtr(mb_strtolower($value), ['≤' => '<=', '≥' => '>=']));
        if ($percent) $s = rtrim(rtrim($s, '%'));
        if (in_array($s, ['', '-', 'n/a', 'null'], true)) return '';
        if (preg_match('/^(<=|>=|<|>|=)?\s*(\d+|\d{1,3}(?:,\d{3})+)(?:\.(\d+))?$/D', $s, $m)) {
            $integer = ltrim(str_replace(',', '', $m[2]), '0');
            $fraction = rtrim($m[3] ?? '', '0');
            return ($m[1] === '=' ? '' : $m[1]) . ($integer === '' ? '0' : $integer)
                . ($fraction === '' ? '' : '.' . $fraction);
        }
        return preg_replace('/\s+/u', ' ', $s);
    }

    /** อ่านเฉพาะใบสั่งของ HN วันส่งตรวจ และรหัสแล็บที่กำหนดในระบบ */
    public static function orders(PDO $his, string $hn, string $orderDate, array $codes): array
    {
        $marks = implode(',', array_fill(0, count($codes), '?'));
        $q = $his->prepare("SELECT lo.lab_order_number, lo.lab_items_code, lo.lab_order_result
            FROM lab_head lh JOIN lab_order lo ON lo.lab_order_number = lh.lab_order_number
            WHERE lh.hn = ? AND lh.order_date = ? AND lo.lab_items_code IN ($marks)
            ORDER BY lo.lab_order_number, lo.lab_items_code");
        $q->execute([$hn, $orderDate, ...$codes]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function review(string $reason): array
    {
        return ['status' => 'review', 'detail' => $reason, 'order' => '', 'his' => []];
    }

    public static function compare(array $expected, array $codes, array $rows): array
    {
        $orders = array_unique(array_column($rows, 'lab_order_number'));
        if (!$orders) return self::review('ไม่พบใบสั่งของรายการตรวจนี้ในวันที่ส่งตรวจ');
        if (count($orders) !== 1) return self::review('พบหลายใบสั่งของการตรวจนี้ในวันเดียวกัน');

        $wanted = $present = 0;
        $different = false;
        $actual = [];
        foreach ($expected as $label => $nap) {
            $percent = $label === '%CD4';
            $observed = [];
            foreach ($rows as $row) {
                if (!in_array((string)$row['lab_items_code'], $codes[$label], true)) continue;
                $raw = trim((string)$row['lab_order_result']);
                $key = self::normalize($raw, $percent);
                if ($key !== '') $observed[$key] = $raw;
            }
            if (count($observed) > 1) return self::review("พบหลายค่าของ $label ในใบสั่งเดียวกัน");
            $actual[$label] = $observed ? (string)reset($observed) : '';
            $target = self::normalize($nap, $percent);
            if ($target === '') continue;
            $wanted++;
            if (!$observed) continue;
            $present++;
            if (!array_key_exists($target, $observed)) $different = true;
        }
        if (!$wanted) return self::review('ไม่มีค่าผลจาก NAPPLUS ให้เทียบ');
        $status = match (true) {
            $different => 'different',
            $present === 0 => 'pending',
            $present < $wanted => 'partial',
            default => 'matched',
        };
        return ['status' => $status, 'detail' => '', 'order' => (string)reset($orders), 'his' => $actual];
    }
}
