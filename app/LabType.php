<?php
declare(strict_types=1);

namespace NapLab;

// LAB_TYPE ตามคู่มือ NAPPLUS ตารางที่ 1
enum LabType: string
{
    case AntiHiv        = '101';
    case Pcr            = '102';
    case Cd4            = '201'; // 201/202 ใช้แค่หาคู่ NAP ↔ HN (NapplusWeb)
    case ViralLoad      = '202';
    case DrugResistance = '203';
    case BloodChemistry = '204';

    // API ตอบเป็นชื่อ เช่น "ANTIHIV" บางค่ามีช่องว่างท้าย ไม่รู้จัก คืน null
    public static function fromApiName(string $name): ?self
    {
        $key = strtoupper(str_replace(' ', '', trim($name)));

        return match ($key) {
            '101', 'ANTIHIV', 'ANTI-HIV'           => self::AntiHiv,
            '102', 'PCR'                           => self::Pcr,
            '203', 'DRUGRESISTANCE', 'DR'          => self::DrugResistance,
            '204', 'BLOODCHEMISTRY', 'BC'          => self::BloodChemistry,
            default                                => null,
        };
    }
}
