<?php
declare(strict_types=1);

namespace NapLab;

// แปลงผลจาก HIS เป็น TEST_RESULT ตามคู่มือตารางที่ 2 ค่าผิดโยน LabValueError (ข้อความไทยบอกว่าต้องแก้อะไร)
final class LabValue
{
    public const HIV_RESULTS = ['Negative', 'Positive', 'Inconclusive'];

    public const BC_ITEMS = [
        'wbc' => 'WBC', 'hb' => 'Hb', 'cr' => 'Cr', 'chol' => 'Chol',
        'fbs' => 'FBS', 'tg' => 'TG', 'sgpt_alt' => 'SGPT (ALT)',
    ];

    // ใช้แทนค่าผลที่แล็บพิมพ์แล้วแต่ยังไม่รายงาน เป็นข้อความจึงส่งไม่ได้ และห้ามส่งเป็นตรวจไม่ได้ (SendCheck)
    public const NOT_REPORTED = 'แล็บยังไม่รายงานผล';

    /** แถวผลจาก HOSxP: คอลัมน์ reported = lab_head.confirm_report และ lab_order.confirm เป็น Y ทั้งคู่ */
    public static function reportedOnly(array $row): array
    {
        if (!$row['reported'] && trim((string)$row['lab_order_result']) !== '') $row['lab_order_result'] = self::NOT_REPORTED;
        unset($row['reported']);
        return $row;
    }

    // ชื่อรายการ BC ที่ NAPPLUS ตอบกลับ (Chol., sGPT(ALT)) เป็นชื่อใน BC_ITEMS
    public static function bcItemFromNap(string $name): ?string
    {
        return match (preg_replace('/[^a-z0-9]/', '', strtolower($name))) {
            'wbc' => 'WBC',
            'hb', 'hemoglobin' => 'Hb',
            'cr', 'creatinine' => 'Cr',
            'chol', 'cholesterol' => 'Chol',
            'fbs' => 'FBS',
            'tg', 'triglyceride' => 'TG',
            'sgptalt', 'sgpt', 'alt' => 'SGPT (ALT)',
            default => null,
        };
    }

    // ผล HIV ที่ NAPPLUS ตอบกลับ (result1 = 1/2/3, result2 = คำ อาจว่าง) เป็นคำเดียวกับ HIV_RESULTS ไม่รู้จัก = ''
    public static function hivFromNap(array $testResult): string
    {
        $codes = ['1' => 'Positive', '2' => 'Negative', '3' => 'Inconclusive'];
        $word = trim((string)($testResult['result2'] ?? '')) ?: trim((string)($testResult['result1'] ?? ''));
        return $codes[$word] ?? array_find(self::HIV_RESULTS, fn($r) => strcasecmp($r, $word) === 0) ?? '';
    }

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

    public static function hivResult(string $value, string $reason): array
    {
        return self::resultFields(trim($value) === '', fn() => self::hiv($value), $reason);
    }

    public static function bloodChemistryResult(array $items, string $reason): array
    {
        return self::resultFields($items === [], fn() => self::bloodChemistry($items), $reason);
    }

    // ช่องผลของใบหนึ่งใบ: ไม่มีผลเลยแต่กรอกสาเหตุ = ตรวจไม่ได้ (IS_DETECTED 2)
    // สาเหตุเป็นเว้นวรรค = ลบสาเหตุเดิม (ลองกับ NAPPLUS แล้วว่าเว้นวรรคทับข้อความเดิมได้)
    private static function resultFields(bool $noResult, callable $testResult, string $reason): array
    {
        $clear = $reason !== '' && trim($reason) === '';
        $reason = trim($reason);
        if (mb_strlen($reason) > 300) {
            throw new LabValueError('สาเหตุที่ตรวจไม่ได้ยาวเกิน 300 ตัวอักษร');
        }
        $notDetected = $noResult && $reason !== '';
        return [
            'IS_DETECTED'       => $notDetected ? '2' : '1',
            'TEST_RESULT'       => $notDetected ? '' : $testResult(),
            'REMARK_NODETECTED' => $clear ? ' ' : $reason,
        ];
    }

    // ตัดจุลภาคให้ ('1,250' => '1250') มีหน่วยหรือตัวอักษร คืน null
    public static function number(string $value): ?string
    {
        $value = trim($value);
        if (!preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)(?:\.[0-9]+)?$/D', $value)) return null;
        return str_replace(',', '', $value);
    }
}
