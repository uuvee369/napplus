<?php
declare(strict_types=1);

namespace NapLab;

// LAB_TYPE ตามคู่มือ NAPPLUS ตารางที่ 1
enum LabType: string
{
    case AntiHiv        = '101';
    case Pcr            = '102';
    case Cd4            = '201';
    case ViralLoad      = '202';
    case DrugResistance = '203';
    case BloodChemistry = '204';

    // API ตอบเป็นชื่อ เช่น "CD4", "Viral Load " (มีช่องว่างท้าย), "VL" ไม่รู้จัก คืน null
    public static function fromApiName(string $name): ?self
    {
        $key = strtoupper(str_replace(' ', '', trim($name)));

        return match ($key) {
            '101', 'ANTIHIV', 'ANTI-HIV'           => self::AntiHiv,
            '102', 'PCR'                           => self::Pcr,
            '201', 'CD4'                           => self::Cd4,
            '202', 'VIRALLOAD', 'VL'               => self::ViralLoad,
            '203', 'DRUGRESISTANCE', 'DR'          => self::DrugResistance,
            '204', 'BLOODCHEMISTRY', 'BC'          => self::BloodChemistry,
            default                                => null,
        };
    }
}
