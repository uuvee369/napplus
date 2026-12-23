<?php
declare(strict_types=1);

/**
 * เทสต์กติกาค่าผลแล็บ — แต่ละข้อมาจากตารางในสไลด์ "Kumhos NAP Lab API" หัวข้อ 2.3–2.6
 * แก้กติกาใน app/LabValue.php แล้วให้รัน: php tests/run.php
 */

use NapLab\LabValue;

// ผลที่แล็บพิมพ์แล้วแต่ยังไม่รายงาน (Y ไม่ครบสองช่อง) ต้องส่งไม่ได้ ช่องว่างยังเป็นช่องว่าง
$reported = fn($ok, $v) => LabValue::reportedOnly(['lab_order_result' => $v, 'reported' => $ok]);
check('ผลที่รายงานแล้วใช้ค่าเดิม', $reported(true, 'Negative'), ['lab_order_result' => 'Negative']);
check('ผลที่ยังไม่รายงาน', [$reported(false, 'Negative')['lab_order_result'], $reported(null, '95')['lab_order_result']], [LabValue::NOT_REPORTED, LabValue::NOT_REPORTED]);
check('ยังไม่มีผล ไม่ใช่ยังไม่รายงาน', $reported(false, '')['lab_order_result'], '');

// ── 2.3 Anti-HIV ──────────────────────────────────────────
check('HIV Negative', LabValue::hiv('Negative'), ['result1' => 'Negative']);
check('HIV positive ตัวเล็ก', LabValue::hiv(' positive '), ['result1' => 'Positive']);
check('HIV Inconclusive', LabValue::hiv('Inconclusive'), ['result1' => 'Inconclusive']);
checkError('HIV Neg ส่งไม่ได้', fn() => LabValue::hiv('Neg'), 'ส่งไม่ได้');
checkError('HIV NR ส่งไม่ได้', fn() => LabValue::hiv('NR'), 'ส่งไม่ได้');
checkError('HIV ผลลบ ส่งไม่ได้', fn() => LabValue::hiv('ผลลบ'), 'ส่งไม่ได้');
checkError('HIV ว่าง', fn() => LabValue::hiv(''), 'ยังไม่มีผล');

check('HIV มีผล ไม่มีสาเหตุ', LabValue::hivResult('Negative', ''), ['IS_DETECTED' => '1', 'TEST_RESULT' => ['result1' => 'Negative'], 'REMARK_NODETECTED' => '']);
check('HIV ไม่มีผล มีสาเหตุ = ตรวจไม่ได้', LabValue::hivResult('', ' ตัวอย่างไม่เพียงพอ '), ['IS_DETECTED' => '2', 'TEST_RESULT' => '', 'REMARK_NODETECTED' => 'ตัวอย่างไม่เพียงพอ']);
check('HIV ลบสาเหตุเดิมด้วยเว้นวรรค', LabValue::hivResult('Positive', ' '), ['IS_DETECTED' => '1', 'TEST_RESULT' => ['result1' => 'Positive'], 'REMARK_NODETECTED' => ' ']);
checkError('HIV ไม่มีทั้งผลและสาเหตุ', fn() => LabValue::hivResult('', ' '), 'ยังไม่มีผล');
checkError('HIV มีสาเหตุแต่ผลผิดคำ ไม่กลายเป็นตรวจไม่ได้', fn() => LabValue::hivResult('Neg', 'x'), 'ส่งไม่ได้');

// ── 2.6 Blood Chemistry ───────────────────────────────────
check(
    'BC ส่งเฉพาะที่มีผล',
    LabValue::bloodChemistry(['WBC' => '4,500', 'Hb' => '', 'FBS' => '98', 'SGPT (ALT)' => '35', 'TG' => 'N/A']),
    ['WBC' => '4500', 'FBS' => '98', 'SGPT (ALT)' => '35']
);
checkError('BC มีหน่วย', fn() => LabValue::bloodChemistry(['FBS' => '98 mg/dL']), 'ส่งไม่ได้');
checkError('BC ชื่อรายการผิด', fn() => LabValue::bloodChemistry(['SGPT' => '35']), 'ไม่รู้จักรายการ');
checkError('BC ไม่มีผลเลย', fn() => LabValue::bloodChemistry(['WBC' => '', 'Hb' => '-']), 'ไม่มีผล BC');

// สาเหตุที่ตรวจไม่ได้: NAPPLUS เก็บใบละหนึ่งข้อความ ใบที่มีผลบางรายการยังเป็น "ตรวจได้"
check('BC มีผลบางรายการพร้อมสาเหตุ', LabValue::bloodChemistryResult(['WBC' => '4500'], ' ไม่ได้ส่งตรวจ FBS '),
    ['IS_DETECTED' => '1', 'TEST_RESULT' => ['WBC' => '4500'], 'REMARK_NODETECTED' => 'ไม่ได้ส่งตรวจ FBS']);
check('BC ไม่มีผลเลย มีสาเหตุ = ตรวจไม่ได้', LabValue::bloodChemistryResult([], 'ตัวอย่างไม่เพียงพอ'),
    ['IS_DETECTED' => '2', 'TEST_RESULT' => '', 'REMARK_NODETECTED' => 'ตัวอย่างไม่เพียงพอ']);
check('BC ลบสาเหตุเดิมด้วยเว้นวรรค', LabValue::bloodChemistryResult(['WBC' => '4500'], ' '),
    ['IS_DETECTED' => '1', 'TEST_RESULT' => ['WBC' => '4500'], 'REMARK_NODETECTED' => ' ']);
checkError('BC ไม่มีทั้งผลและสาเหตุ', fn() => LabValue::bloodChemistryResult([], ' '), 'ไม่มีผล BC');
checkError('BC มีสาเหตุแต่ค่าผิด ไม่กลายเป็นตรวจไม่ได้', fn() => LabValue::bloodChemistryResult(['WBC' => 'CBC Clot'], 'เลือดแข็ง'), 'ส่งไม่ได้');
checkError('BC สาเหตุยาวเกิน 300 ตัวอักษร', fn() => LabValue::bloodChemistryResult([], str_repeat('ก', 301)), '300');

check('ผล HIV จาก NAPPLUS มีคำ', LabValue::hivFromNap(['result2' => 'Negative', 'result1' => '2']), 'Negative');
check('ผล HIV จาก NAPPLUS มีแต่รหัส', LabValue::hivFromNap(['result2' => '', 'result1' => '1']), 'Positive');
check('ผล HIV จาก NAPPLUS ไม่รู้จัก', LabValue::hivFromNap(['result2' => '', 'result1' => '9']), '');

foreach (['1,2','1,,000','1,00,000','1234,000','12 mg','5.2,0'] as $bad) {
    check("ปฏิเสธรูปแบบ $bad", LabValue::number($bad), null);
}
check('คั่นหลักพันและมีทศนิยม', LabValue::number('1,234,000.50'), '1234000.50');
