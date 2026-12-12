<?php
declare(strict_types=1);

use NapLab\HivMatch;

$req = fn(string $id, string $cid = '1234567890123', string $date = '25691015') =>
    ['LAB_REQUEST_ID' => $id, 'PATIENT_ID' => $cid, 'REQUEST_DATE' => $date, 'LAB_STATUS' => 'รอตรวจ'];
$his = fn(string $result, string $cid = '1234567890123') =>
    ['cid' => $cid, 'hn' => '000001', 'order_date' => '2026-10-15', 'report_date' => '2026-10-16', 'lab_order_result' => $result];

$one = HivMatch::rows([$his('Negative')], [$req('HIV-00000-0001')], []);
check('hiv จับคู่ CID + วันที่', [$one[0]['hn'], $one[0]['lab_order_result']], ['000001', 'Negative']);

$same = HivMatch::rows([$his('Negative'), $his('Negative')], [$req('HIV-00000-0001')], []);
check('hiv ผลซ้ำค่าเดิม', $same[0]['lab_order_result'], 'Negative');

$case = HivMatch::rows([$his('negative'), $his('Negative')], [$req('HIV-00000-0001')], []);
check('hiv ต่างแค่ตัวพิมพ์', $case[0]['lab_order_result'], 'negative');

$conflict = HivMatch::rows([$his('Inconclusive'), $his('Positive')], [$req('HIV-00000-0001')], []);
check('hiv ผลขัดกันในวันเดียว ไม่เลือกให้', $conflict[0]['lab_order_result'], 'Inconclusive / Positive');

$numOnly = HivMatch::rows([$his('0.12')], [$req('HIV-00000-0001')], []);
check('hiv มีแต่ตัวเลข ใช้ตัวเลข', $numOnly[0]['lab_order_result'], '0.12');

$missing = HivMatch::rows([], [$req('HIV-00000-0002')], []);
check('hiv หาผลไม่เจอ ยังแสดงใบ', [count($missing), $missing[0]['hn'], $missing[0]['lab_order_result']], [1, '', '']);

$otherPerson = HivMatch::rows([$his('Positive', '9999999999999')], [$req('HIV-00000-0004')], []);
check('hiv ไม่จับผลของคนอื่น', $otherPerson[0]['lab_order_result'], '');

$nap = HivMatch::rows([], [$req('HIV-00000-0003')], ['HIV-00000-0003' => ['REMARK_NODETECTED' => 'เลือดแข็ง', 'ERROR_MESSAGE' => '']]);
check('hiv เอาเหตุผลตรวจไม่ได้จาก NAP', $nap[0]['REMARK_NODETECTED'], 'เลือดแข็ง');
