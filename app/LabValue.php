<?php
declare(strict_types=1);

namespace NapLab;

// แปลงผลจาก HIS เป็น TEST_RESULT ตามคู่มือตารางที่ 2 ค่าผิดโยน LabValueError (ข้อความไทยบอกว่าต้องแก้อะไร)
final class LabValue
{
    public const HIV_RESULTS = ['Negative', 'Positive', 'Inconclusive'];

    public const BC_ITEMS = ['WBC', 'Hb', 'Cr', 'Chol', 'FBS', 'TG', 'SGPT (ALT)'];

    // ไม่แปลงคำอื่น (Neg, NR, ผลลบ) เพราะเสี่ยงส่งผลผิด ให้แก้ใน HIS แทน
    public static function hiv(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            throw new LabValueError('ยังไม่มีผล HIV ใน HIS');
        }

        foreach (self::HIV_RESULTS as $allowed) {
            if (strcasecmp($value, $allowed) === 0) {
                return ['result1' => $allowed];
            }
        }

        throw new LabValueError("ผล HIV \"$value\" ส่งไม่ได้ ต้องเป็น Negative, Positive หรือ Inconclusive");
    }

    // ส่งเฉพาะรายการที่มีผล ไม่ครบ 7 รายการก็ส่งได้
    public static function bloodChemistry(array $items): array
    {
        $result = [];
        foreach ($items as $name => $value) {
            if (!in_array($name, self::BC_ITEMS, true)) {
                throw new LabValueError("ไม่รู้จักรายการ BC \"$name\" (รับเฉพาะ " . implode(', ', self::BC_ITEMS) . ')');
            }

            $value = trim((string)$value);
            if ($value === '' || $value === '-' || strtoupper($value) === 'N/A') {
                continue;
            }

            $number = self::number($value);
            if ($number === null) {
                throw new LabValueError("ค่า $name \"$value\" ส่งไม่ได้ ต้องเป็นตัวเลขอย่างเดียว ไม่มีหน่วย");
            }
            $result[$name] = $number;
        }

        if ($result === []) {
            throw new LabValueError('ไม่มีผล BC รายการใดเลยในใบสั่งแล็บนี้');
        }
        return $result;
    }

    // ตัดจุลภาคให้ ('1,250' => '1250') มีหน่วยหรือตัวอักษร คืน null
    public static function number(string $value): ?string
    {
        $clean = str_replace(',', '', trim($value));
        return preg_match('/^\d+(?:\.\d+)?$/', $clean) ? $clean : null;
    }
}
