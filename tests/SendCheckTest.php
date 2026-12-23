<?php
declare(strict_types=1);

// ค่าที่ส่งต้องเป็นค่าที่เซิร์ฟเวอร์อ่านจาก HOSxP หรือ NAPPLUS เอง ไม่ใช่ค่าที่แก้ในเบราว์เซอร์

use NapLab\LabType;
use NapLab\LabValue;
use NapLab\SendCheck;

$ok = function (?array $allowed, string $date, array $results): string {
    SendCheck::verify($allowed, $date, $results);
    return 'ผ่าน';
};

$hiv = SendCheck::hiv(['REQUEST_DATE' => '25990107', 'lab_order_result' => 'Negative ', 'NAP_RESULT' => 'Positive', 'EDIT_DATE' => '25990108']);
check('SendCheck HIV ตรงกับ HOSxP', $ok($hiv, '25990107', ['HIV' => 'negative']), 'ผ่าน');
check('SendCheck HIV ผลเดิมใน NAPPLUS', $ok($hiv, '25990108', ['HIV' => 'Positive']), 'ผ่าน');
checkError('SendCheck HIV ค่าปลอม', fn() => SendCheck::verify($hiv, '25990107', ['HIV' => 'Inconclusive']), 'ไม่ตรงกับผลใน HOSxP');
checkError('SendCheck วันที่ปลอม', fn() => SendCheck::verify($hiv, '25990109', ['HIV' => 'Negative']), 'วันที่ตรวจไม่ตรง');
checkError('SendCheck ใบที่ไม่ได้ค้นหา', fn() => SendCheck::verify(null, '25990107', ['HIV' => 'Negative']), 'ไม่พบใบนี้');
checkError('SendCheck มีผลแล้วส่งตรวจไม่ได้', fn() => SendCheck::verify($hiv, '25990107', []), 'มีผลใน HOSxP แล้ว');
$many = SendCheck::hiv(['REQUEST_DATE' => '25990107', 'lab_order_result' => '', 'CHOICES' => [['lab_order_result' => 'Negative'], ['lab_order_result' => 'Positive']]]);
check('SendCheck HIV ผลที่เลือกจากหลายวัน', $ok($many, '25990107', ['HIV' => 'Positive']), 'ผ่าน');
checkError('SendCheck HIV ผลที่ไม่มีให้เลือก', fn() => SendCheck::verify($many, '25990107', ['HIV' => 'Inconclusive']), 'ไม่ตรงกับผลใน HOSxP');
checkError('SendCheck HIV มีผลให้เลือก ส่งตรวจไม่ได้ไม่ได้', fn() => SendCheck::verify($many, '25990107', []), 'มีผลใน HOSxP แล้ว');
$none = SendCheck::hiv(['REQUEST_DATE' => '25990107', 'lab_order_result' => '']);
check('SendCheck ไม่มีผล ส่งตรวจไม่ได้', $ok($none, '25990107', []), 'ผ่าน');
checkError('SendCheck HIV ผลพิมพ์ไม่ตรงคำ ส่งตรวจไม่ได้ไม่ได้', fn() => SendCheck::verify(SendCheck::hiv(['REQUEST_DATE' => '25990107', 'lab_order_result' => 'Negative / Positive']), '25990107', []), 'มีผลใน HOSxP แล้ว');
checkError('SendCheck ไม่มีผลแต่ส่งผล', fn() => SendCheck::verify($none, '25990107', ['HIV' => 'Negative']), 'ไม่ตรงกับผลใน HOSxP');

$bc = SendCheck::bc([
    'REQUEST_DATE' => '25990107',
    'HIS_LAB_ORDERS' => [
        ['lab_items_code' => 11, 'lab_order_result' => '', 'order_date' => '2056-01-08'],
        ['lab_items_code' => 11, 'lab_order_result' => '1250', 'order_date' => '2056-01-08'],
        ['lab_items_code' => 11, 'lab_order_result' => '900', 'order_date' => '2056-01-05'],
        ['lab_items_code' => 12, 'lab_order_result' => 'CBC Clot', 'order_date' => '2056-01-08'],
    ],
    'NAP_RESULTS' => [['LAB_ITEM' => 'sGPT(ALT)', 'RESULT_DATE' => '25990109', 'TEST_RESULT' => ['result1' => '20']]],
], ['11' => 'WBC', '12' => 'Hb']);
check('SendCheck BC วันที่ที่ส่งได้', $bc['dates'], ['25990107', '25990108', '25990109']);
check('SendCheck BC ค่า HOSxP และ NAPPLUS', $ok($bc, '25990108', ['WBC' => '1,250', 'SGPT (ALT)' => '20']), 'ผ่าน');
checkError('SendCheck BC ผลที่หน้าเว็บไม่ได้เลือก', fn() => SendCheck::verify($bc, '25990108', ['WBC' => '900']), 'ไม่ตรงกับผลใน HOSxP');
checkError('SendCheck BC รายการที่ไม่มีผล', fn() => SendCheck::verify($bc, '25990108', ['FBS' => '95']), 'ไม่ตรงกับผลใน HOSxP');
$clot = SendCheck::bc(['REQUEST_DATE' => '25990107', 'HIS_LAB_ORDERS' => [['lab_items_code' => 12, 'lab_order_result' => 'CBC Clot', 'order_date' => '2056-01-08']]], ['12' => 'Hb']);
check('SendCheck BC มีแต่ข้อความ ส่งตรวจไม่ได้', $ok($clot, '25990107', []), 'ผ่าน');

$wait = SendCheck::bc(['REQUEST_DATE' => '25990107', 'HIS_LAB_ORDERS' => [['lab_items_code' => 12, 'lab_order_result' => LabValue::NOT_REPORTED, 'order_date' => '2056-01-08']]], ['12' => 'Hb']);
checkError('SendCheck BC แล็บยังไม่รายงาน ส่งตรวจไม่ได้ไม่ได้', fn() => SendCheck::verify($wait, '25990107', []), 'มีผลใน HOSxP แล้ว');

$_SESSION['send_check'] = [];
SendCheck::remember(LabType::AntiHiv, ['A' => $hiv]);
SendCheck::remember(LabType::AntiHiv, ['B' => $none]);
check('SendCheck ค้นหาสองครั้งยังจำใบแรก', SendCheck::recall(LabType::AntiHiv, 'A'), $hiv);
check('SendCheck แยกประเภทแล็บ', SendCheck::recall(LabType::BloodChemistry, 'A'), null);
unset($_SESSION['send_check']);

check('ชื่อรายการ BC จาก NAPPLUS', array_map(LabValue::bcItemFromNap(...), ['WBC', 'Cr.', 'Chol.', 'sGPT(ALT)', 'xyz']), ['WBC', 'Cr', 'Chol', 'SGPT (ALT)', null]);

foreach (['MATCH_ERROR' => 'อ่านไม่ได้', 'LAB_STATUS' => 'ไม่ตรวจ'] as $key => $reason) {
    $blocked = SendCheck::bc([$key => $reason, 'REQUEST_DATE' => '25990107', 'HIS_LAB_ORDERS' => []], []);
    checkError('ระงับใบ BC ที่ข้อมูลไม่พร้อม', fn() => SendCheck::verify($blocked, '25990107', []), 'ไม่พบใบนี้');
}
check('อ่านสำเร็จแต่ไม่มีผล BC ส่งพร้อมสาเหตุได้', $ok(SendCheck::bc(['REQUEST_DATE' => '25990107', 'HIS_LAB_ORDERS' => []], []), '25990107', []), 'ผ่าน');

$badNumber = ['HIS_LAB_ORDERS' => [['lab_items_code' => 'DEMO', 'lab_order_result' => '1,2']]];
check('ค่ากำกวมไม่กลายเป็นตรวจไม่ได้', SendCheck::bc($badNumber, ['DEMO' => 'Hb']), null);

$_SESSION = ['user_id' => 'demo'];
$fresh = ['LAB_REQUEST_ID' => 'DEMO', 'REQUEST_DATE' => '25990107', 'LAB_STATUS' => 'รอตรวจ', 'hn' => 'DEMO-A', 'lab_order_result' => 'Negative'];
$fixture = [$fresh];
$kind = LabType::AntiHiv;
SendCheck::capture($kind, $fixture, '2056-01-07', '2056-01-07');
$version = $fixture[0]['SEND_VERSION'];
check('ทวนใบเดิมได้', SendCheck::current($kind, 'DEMO', $version, fn() => [$fresh]), $fresh);
foreach (['hn' => 'DEMO-B', 'LAB_STATUS' => 'ไม่ตรวจ', 'lab_order_result' => 'Positive'] as $key => $newValue) {
    SendCheck::capture($kind, $fixture, '2056-01-07', '2056-01-07');
    checkError("หยุดเมื่อ $key เปลี่ยน", fn() => SendCheck::current($kind, 'DEMO', $version, fn() => [[$key => $newValue] + $fresh]), 'เปลี่ยนแปลง');
}
SendCheck::capture($kind, $fixture, '2056-01-07', '2056-01-07');
$_SESSION['user_id'] = 'demo-other';
checkError('เปลี่ยนผู้ใช้', fn() => SendCheck::current($kind, 'DEMO', $version, fn() => [$fresh]), 'เปลี่ยนแปลง');
SendCheck::capture($kind, $fixture, '2056-01-07', '2056-01-07');
$_SESSION['send_check'][$kind->value]['DEMO']['expires'] = 1;
checkError('ใบหมดอายุ', fn() => SendCheck::current($kind, 'DEMO', $fixture[0]['SEND_VERSION'], fn() => [$fresh]), 'หมดอายุ');
checkError('ส่งเพิ่มบนใบใหม่ไม่ได้', fn() => SendCheck::operation($kind, $fresh, 'more', '25990107', ['HIV'=>'Negative']), 'สถานะใบ');
$previous = ['LAB_STATUS'=>'ตรวจ','NAP_RESULT'=>'Positive','EDIT_DATE'=>'25990107'] + $fresh;
checkError('แก้สาเหตุต้องใช้ผลเดิม', fn() => SendCheck::operation($kind, $previous, 'remark', '25990107', ['HIV'=>'Negative']), 'สถานะใบ');
SendCheck::operation($kind, $previous, 'remark', '25990107', ['HIV'=>'Positive']);
SendCheck::operation($kind, $previous, 'edit', '25990107', ['HIV'=>'Negative']);
$partial = ['LAB_STATUS'=>'ตรวจ','REQUEST_DATE'=>'25990107', 'HIS_LAB_ORDERS'=>[['lab_items_code'=>'demo','lab_order_result'=>'10']],
    'NAP_RESULTS'=>[['LAB_ITEM'=>'Hb','RESULT_DATE'=>'25990108','TEST_RESULT'=>['result1'=>'8']]]];
SendCheck::operation(LabType::BloodChemistry, $partial, 'more', '25990108', ['TG'=>'10'], ['demo'=>'TG']);
checkError('ส่งเพิ่มไม่ทับค่าเดิม', fn() => SendCheck::operation(LabType::BloodChemistry, $partial, 'more', '25990108', ['Hb'=>'10'], ['demo'=>'Hb']), 'สถานะใบ');
$_SESSION = [];

foreach (['3', 'N', 'ไม่อนุมัติ'] as $approval) {
    $rejected = [['REQUEST_APPROVED_STATUS' => $approval] + $fresh];
    SendCheck::capture($kind, $rejected, '2056-01-07', '2056-01-07');
    check('ใบไม่อนุมัติไม่มีรุ่นสำหรับส่ง', isset($rejected[0]['SEND_VERSION']), false);
    checkError('ตรวจซ้ำแม้ส่งรายใบ', fn() => SendCheck::operation($kind, $rejected[0], 'send', '25990107', ['HIV'=>'Negative']), 'สถานะ');
}
// วันที่ตรวจที่เลือกได้: เฉพาะวันที่ของใบ (ใช้วันใกล้ปัจจุบัน เพราะเก่าเกิน 3 ปีหรืออนาคตส่งไม่ได้)
$iso = fn(int $daysAgo) => date('Y-m-d', strtotime("-$daysAgo days"));
$nap = fn(int $daysAgo) => \NapLab\NapDate::toNap($iso($daysAgo));
$new = ['LAB_REQUEST_ID' => 'DEMO', 'REQUEST_DATE' => $nap(20), 'LAB_STATUS' => 'รอตรวจ', 'order_date' => $iso(18), 'lab_order_result' => 'Negative'];
$old = ['LAB_STATUS' => 'ตรวจ', 'NAP_RESULT' => 'Negative', 'NAP_RESULT_DATE' => $nap(15), 'EDIT_DATE' => $nap(15)] + $new;
check('วันที่เลือกได้ HIV ใบใหม่', SendCheck::dates($kind, $new), [$nap(20) => 'ส่งตรวจ', $nap(18) => 'สั่งแล็บ']);
check('วันที่เลือกได้ HIV ใบที่ส่งแล้ว', SendCheck::dates($kind, $old), [$nap(20) => 'ส่งตรวจ', $nap(18) => 'สั่งแล็บ', $nap(15) => 'เดิม']);
check('HIV สั่งแล็บก่อนวันส่งตรวจ ไม่ให้เลือก', SendCheck::dates($kind, ['order_date' => $iso(22)] + $new), [$nap(20) => 'ส่งตรวจ']);
check('ส่งแล้วแต่ไม่รู้วันเดิม เลือกไม่ได้', SendCheck::dates($kind, ['NAP_RESULT_DATE' => ''] + $old), []);
check('ใบเก่าเกิน 3 ปี เลือกไม่ได้', SendCheck::dates($kind, ['REQUEST_DATE' => $nap(2000), 'order_date' => $iso(1998)] + $new), []);
$_SESSION = ['user_id' => 'demo'];
$fixture = [$new];
SendCheck::capture($kind, $fixture, $iso(20), $iso(20));
check('รายการวันที่ไม่ทำให้รุ่นของใบเปลี่ยน', [(array)$fixture[0]['DATES'], SendCheck::current($kind, 'DEMO', $fixture[0]['SEND_VERSION'], fn() => [$new])], [SendCheck::dates($kind, $new), $new]);
$_SESSION = [];
$pick = function (LabType $type, array $row, string $mode, string $date, array $results, array $codes = []): string {
    SendCheck::operation($type, $row, $mode, $date, $results, $codes);
    return 'ผ่าน';
};
$neg = ['HIV' => 'Negative'];
check('HIV ส่งด้วยวันสั่งแล็บ', $pick($kind, $new, 'send', $nap(18), $neg), 'ผ่าน');
check('HIV แก้เฉพาะวันที่ตรวจ', $pick($kind, $old, 'remark', $nap(20), $neg), 'ผ่าน');
checkError('HIV วันที่ที่ไม่มีในใบ', fn() => $pick($kind, $new, 'send', $nap(17), $neg), 'วันที่ตรวจไม่ตรง');
$bcKind = LabType::BloodChemistry;
$bcNew = ['LAB_REQUEST_ID' => 'DEMO', 'REQUEST_DATE' => $nap(20), 'LAB_STATUS' => 'รอตรวจ', 'HIS_LAB_ORDERS' => [['lab_items_code' => 'demo', 'lab_order_result' => '10', 'order_date' => $iso(18)]]];
$bcOld = ['LAB_STATUS' => 'ตรวจ', 'NAP_RESULTS' => [['LAB_ITEM' => 'Hb', 'RESULT_DATE' => $nap(18), 'TEST_RESULT' => ['result1' => '8']]]] + $bcNew;
check('BC ส่งด้วยวันส่งตรวจ', $pick($bcKind, $bcNew, 'send', $nap(20), ['TG' => '10'], ['demo' => 'TG']), 'ผ่าน');
check('BC แก้เฉพาะวันที่ตรวจ', $pick($bcKind, $bcOld, 'remark', $nap(20), ['Hb' => '8'], ['demo' => 'TG']), 'ผ่าน');
checkError('BC แก้วันที่ต้องส่งผลเดิมครบ', fn() => $pick($bcKind, $bcOld, 'remark', $nap(20), [], ['demo' => 'TG']), 'ตรวจไม่ได้');
checkError('BC ส่งเพิ่มต้องใช้วันเดิม', fn() => $pick($bcKind, $bcOld, 'more', $nap(20), ['TG' => '10'], ['demo' => 'TG']), 'สถานะใบ');
$bcMixed = $bcOld;
$bcMixed['NAP_RESULTS'][] = ['LAB_ITEM' => 'Cr.', 'RESULT_DATE' => $nap(15), 'TEST_RESULT' => ['result1' => '1']];
check('BC แต่ละรายการคนละวัน เลือกไม่ได้', SendCheck::dates($bcKind, $bcMixed), []);

$view = SendCheck::bcView(['HIS_LAB_ORDERS' => [
    ['lab_items_code' => 'DEMO', 'lab_order_result' => '2'],
    ['lab_items_code' => 'DEMO', 'lab_order_result' => '3'],
], 'NAP_RESULTS' => [['LAB_ITEM' => 'Glucose', 'TEST_RESULT' => ['result1'=>'4']]]], ['DEMO'=>'Hb']);
check('แสดงค่าที่เลือกตามลำดับเดียวกับตอนส่ง', $view['BC_VALUES']['hb'], '2');
check('ไม่ผูก Glucose กับ FBS เอง', $view['NAP_VALUES'], []);
check('ไม่คืนแถว HIS ดิบ', isset($view['HIS_LAB_ORDERS']), false);

$hivView = SendCheck::hivView(['HIS_VERSION'=>'demo', 'extra'=>'demo', 'DATES'=>['demo'],
    'CHOICES'=>[['order_date'=>'2099-04-01','lab_order_result'=>'Negative','extra'=>'test']]]);
check('หน้าส่ง HIV เห็นเฉพาะวันที่และค่าที่ต้องแสดง', $hivView, ['DATES'=>['demo'],
    'CHOICES'=>[['order_date'=>'2099-04-01','lab_order_result'=>'Negative']]]);

$withRemark = $partial;
$withRemark['NAP_RESULTS'][0]['REMARK_NODETECTED'] = 'demo';
checkError('ส่งเพิ่มเปลี่ยนสาเหตุไม่ได้', fn() => SendCheck::operation(LabType::BloodChemistry, $withRemark, 'more', '25990108', ['TG'=>'10'], ['demo'=>'TG'], 'changed'), 'สถานะใบ');
$priorRemark = SendCheck::bcView($withRemark, ['demo'=>'TG'])['NAP_REMARK'];
check('ส่งเพิ่มใช้สาเหตุจากเซิร์ฟเวอร์', $priorRemark, 'demo');
SendCheck::operation(LabType::BloodChemistry, $withRemark, 'more', '25990108', ['TG'=>'10'], ['demo'=>'TG'], $priorRemark);
