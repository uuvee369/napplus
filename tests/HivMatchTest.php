<?php
declare(strict_types=1);

use NapLab\HivMatch;

$req = fn(string $id, string $cid = '1234567890123', string $date = '25691015') =>
    ['LAB_REQUEST_ID' => $id, 'PATIENT_ID' => $cid, 'REQUEST_DATE' => $date, 'LAB_STATUS' => 'รอตรวจ'];
$his = fn(string $result, string $cid = '1234567890123') =>
    ['cid' => $cid, 'hn' => '000001', 'order_date' => '2026-10-15', 'report_date' => '2026-10-16', 'lab_order_result' => $result];

$one = HivMatch::rows([$his('Negative')], [$req('HIV-00000-0001')]);
check('hiv จับคู่ CID + วันที่', [$one[0]['hn'], $one[0]['lab_order_result']], ['000001', 'Negative']);

$same = HivMatch::rows([$his('Negative'), $his('Negative')], [$req('HIV-00000-0001')]);
check('hiv ผลซ้ำค่าเดิม', $same[0]['lab_order_result'], 'Negative');

$case = HivMatch::rows([$his('negative'), $his('Negative')], [$req('HIV-00000-0001')]);
check('hiv ต่างแค่ตัวพิมพ์', $case[0]['lab_order_result'], 'negative');

$conflict = HivMatch::rows([$his('Inconclusive'), $his('Positive')], [$req('HIV-00000-0001')]);
check('hiv ผลขัดกันในวันเดียว ไม่เลือกให้', $conflict[0]['lab_order_result'], 'Inconclusive / Positive');

$numOnly = HivMatch::rows([$his('0.12')], [$req('HIV-00000-0001')]);
check('hiv มีแต่ตัวเลข ใช้ตัวเลข', $numOnly[0]['lab_order_result'], '0.12');

$missing = HivMatch::rows([], [$req('HIV-00000-0002')]);
check('hiv หาผลไม่เจอ ยังแสดงใบ', [count($missing), $missing[0]['hn'], $missing[0]['lab_order_result']], [1, '', '']);

$otherPerson = HivMatch::rows([$his('Positive', '9999999999999')], [$req('HIV-00000-0004')]);
check('hiv ไม่จับผลของคนอื่น', $otherPerson[0]['lab_order_result'], '');

// วันสั่งใน HOSxP กับวันส่งตรวจใน NAP ห่างกันได้ไม่เกิน 14 วัน (เคยเจอใบ NAP ออกหลังวันสั่ง 3 วัน)
$on = fn(string $result, string $date) => ['order_date' => $date] + $his($result);
$near = HivMatch::rows([$on('Negative', '2026-10-12')], [$req('HIV-00000-0005')]);
check('hiv วันห่าง 3 วันยังจับได้', [$near[0]['order_date'], $near[0]['lab_order_result']], ['2026-10-12', 'Negative']);

$edge = HivMatch::rows([$on('Negative', '2026-10-01')], [$req('HIV-00000-0006')]);
check('hiv วันห่าง 14 วันยังจับได้', $edge[0]['lab_order_result'], 'Negative');

$far = HivMatch::rows([$on('Negative', '2026-09-30')], [$req('HIV-00000-0006')]);
check('hiv วันห่างเกิน 14 วันไม่จับ', $far[0]['lab_order_result'], '');

$exactFirst = HivMatch::rows([$on('Positive', '2026-10-14'), $on('Negative', '2026-10-15')], [$req('HIV-00000-0007')]);
check('hiv วันตรงมาก่อนวันใกล้', $exactFirst[0]['lab_order_result'], 'Negative');

$nearest = HivMatch::rows([$on('Negative', '2026-10-10'), $on('negative', '2026-10-13')], [$req('HIV-00000-0008')]);
check('hiv ผลเหมือนกันหลายวัน ใช้วันที่ใกล้ที่สุด', [$nearest[0]['order_date'], isset($nearest[0]['CHOICES'])], ['2026-10-13', false]);

// ผลต่างกันหลายวัน ไม่เดา ให้เจ้าหน้าที่เลือก (ใกล้สุดก่อน)
$choose = HivMatch::rows([$on('Positive', '2026-10-10'), $on('Negative', '2026-10-13')], [$req('HIV-00000-0008')])[0];
check('hiv ผลต่างกันหลายวัน ให้เลือก', [$choose['lab_order_result'], $choose['order_date'], array_column($choose['CHOICES'], 'lab_order_result', 'order_date')],
    ['', '', ['2026-10-13' => 'Negative', '2026-10-10' => 'Positive']]);
$blank = HivMatch::rows([$on('Negative', '2026-10-10'), $on('', '2026-10-14')], [$req('HIV-00000-0008')])[0];
check('hiv วันใกล้กว่ายังไม่มีผล ไม่หยิบวันอื่นให้เอง', array_column($blank['CHOICES'], 'lab_order_result'), ['', 'Negative']);
$noneOk = HivMatch::rows([$on('รอผล', '2026-10-10'), $on('ตรวจซ้ำ', '2026-10-14')], [$req('HIV-00000-0008')])[0];
check('hiv ไม่มีวันไหนส่งได้ ต้องแก้ผล', [$noneOk['lab_order_result'], isset($noneOk['CHOICES'])], ['ตรวจซ้ำ / รอผล', false]);

$tie = HivMatch::rows([$on('Positive', '2026-10-13'), $on('Negative', '2026-10-17')], [$req('HIV-00000-0009')]);
check('hiv ห่างเท่ากันผลต่างกัน ให้เลือก', array_column($tie[0]['CHOICES'], 'lab_order_result'), ['Positive', 'Negative']);

// ใบสั่งเดียวห้ามใช้กับสองใบ NAP: ส่งผลครั้งเดียวซ้ำให้สองใบคือผลผิดใบหนึ่ง
$claimed = HivMatch::rows([$on('Negative', '2026-10-15')], [$req('HIV-00000-0010'), $req('HIV-00000-0011', date: '25691018')]);
check('hiv ใบสั่งที่จับวันตรงแล้ว ไม่ให้ใบอื่นใช้ซ้ำ', [$claimed[0]['lab_order_result'], $claimed[1]['lab_order_result']], ['Negative', '']);

$otherHn = ['hn' => 'DEMO-B'] + $his('Negative');
foreach ([[$his('1.0'), $otherHn], [$otherHn, $his('1.0')]] as $duplicate) {
    $blocked = HivMatch::rows($duplicate, [$req('TEST')])[0];
    check('หลาย HN ต้องไม่จับคู่', [isset($blocked['MATCH_ERROR']), $blocked['hn'], $blocked['lab_order_result']], [true, '', '']);
}
check('CID ว่างห้ามจับคู่', isset(HivMatch::rows([$his('Negative', '')], [$req('TEST', '')])[0]['MATCH_ERROR']), true);
$valid = HivMatch::rows([$his('Negative')], [['LAB_STATUS' => 'ไม่ตรวจ'] + $req('VOID'), $req('ACTIVE')]);
check('ใบยกเลิกไม่แย่งวัน', array_column($valid, 'lab_order_result'), ['', 'Negative']);
$patients = new PDO('sqlite::memory:');
$patients->exec("CREATE TABLE patient (cid TEXT, hn TEXT)");
$patients->exec("INSERT INTO patient VALUES ('DEMO','A'), ('DEMO','B'), ('UNIQUE','C')");
check('ตรวจทะเบียนรวม HN ที่ไม่มีผลด้วย', HivMatch::uniqueHns($patients, ['DEMO','UNIQUE']), ['UNIQUE'=>'C']);
check('ไม่พบทะเบียนห้ามส่ง', isset(HivMatch::rows([], [$req('TEST')], [])[0]['MATCH_ERROR']), true);
