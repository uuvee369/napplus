<?php
declare(strict_types=1);

/**
 * เทสต์กติกาค่าผลแล็บ — แต่ละข้อมาจากตารางในสไลด์ "Kumhos NAP Lab API" หัวข้อ 2.3–2.6
 * แก้กติกาใน app/LabValue.php แล้วให้รัน: php tests/run.php
 */

use NapLab\LabValue;

// ── 2.3 Anti-HIV ──────────────────────────────────────────
check('HIV Negative', LabValue::hiv('Negative'), ['result1' => 'Negative']);
check('HIV positive ตัวเล็ก', LabValue::hiv(' positive '), ['result1' => 'Positive']);
check('HIV Inconclusive', LabValue::hiv('Inconclusive'), ['result1' => 'Inconclusive']);
checkError('HIV Neg ส่งไม่ได้', fn() => LabValue::hiv('Neg'), 'ส่งไม่ได้');
checkError('HIV NR ส่งไม่ได้', fn() => LabValue::hiv('NR'), 'ส่งไม่ได้');
checkError('HIV ผลลบ ส่งไม่ได้', fn() => LabValue::hiv('ผลลบ'), 'ส่งไม่ได้');
checkError('HIV ว่าง', fn() => LabValue::hiv(''), 'ยังไม่มีผล');

// ── 2.6 Blood Chemistry ───────────────────────────────────
check(
    'BC ส่งเฉพาะที่มีผล',
    LabValue::bloodChemistry(['WBC' => '4,500', 'Hb' => '', 'FBS' => '98', 'SGPT (ALT)' => '35', 'TG' => 'N/A']),
    ['WBC' => '4500', 'FBS' => '98', 'SGPT (ALT)' => '35']
);
checkError('BC มีหน่วย', fn() => LabValue::bloodChemistry(['FBS' => '98 mg/dL']), 'ส่งไม่ได้');
checkError('BC ชื่อรายการผิด', fn() => LabValue::bloodChemistry(['SGPT' => '35']), 'ไม่รู้จักรายการ');
checkError('BC ไม่มีผลเลย', fn() => LabValue::bloodChemistry(['WBC' => '', 'Hb' => '-']), 'ไม่มีผล BC');
