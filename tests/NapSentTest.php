<?php
declare(strict_types=1);

use NapLab\NapSent;

// ใบที่ตรวจแล้ว หรือมีผลใน get_lab_result นับว่าส่งแล้ว ใบรอตรวจที่ไม่มีผลไม่นับ คืนวันที่ส่งตรวจของแต่ละคน (ค่าสมมติทั้งหมด)
$requests = [
    ['LAB_REQUEST_ID' => 'HIV-00000-1', 'PATIENT_ID' => '1111111111111', 'REQUEST_DATE' => '25691001', 'LAB_STATUS' => 'ตรวจ'],
    ['LAB_REQUEST_ID' => 'HIV-00000-2', 'PATIENT_ID' => '2222222222222', 'REQUEST_DATE' => '25691001', 'LAB_STATUS' => 'รอตรวจ'],
    ['LAB_REQUEST_ID' => 'HIV-00000-3', 'PATIENT_ID' => '3333333333333', 'REQUEST_DATE' => '25691005', 'LAB_STATUS' => 'รอตรวจ'],
    ['LAB_REQUEST_ID' => 'HIV-00000-4', 'PATIENT_ID' => '1111111111111', 'REQUEST_DATE' => '25691020', 'LAB_STATUS' => 'รอตรวจ'],
];
$results = [['LAB_REQUEST_ID' => 'HIV-00000-3']];
check('ส่งแล้ว: ตรวจแล้วหรือมีผล เก็บวันที่รายใบ', NapSent::sentDates($requests, $results),
    ['1111111111111' => ['2026-10-01'], '3333333333333' => ['2026-10-05']]);

// คนเดียวส่งใบ 1 ต.ค. แล้ว ใบ 20 ต.ค. ยังรอ ต้องไม่นับใบ 20 ต.ค. เป็นส่งแล้ว
$sent = ['101' => ['1111111111111' => ['2026-10-01']], '204' => ['000123' => ['2026-10-10']]];
check('Anti-HIV ใบวันที่ส่งแล้ว', NapSent::isSent($sent, [101], '1111111111111', '000999', '2026-10-01'), true);
check('Anti-HIV ใบอื่นของคนเดียวกันยังไม่ส่ง', NapSent::isSent($sent, [101], '1111111111111', '000999', '2026-10-20'), false);
check('Anti-HIV ใบ NAP ออกหลังวันสั่ง 3 วัน นับว่าส่งแล้ว', NapSent::isSent($sent, [101], '1111111111111', '000999', '2026-09-28'), true);
check('BC ของคนที่ส่ง Anti-HIV แล้วยังไม่ส่ง', NapSent::isSent($sent, [204], '1111111111111', '000999', '2026-10-01'), false);
check('BC เทียบด้วย HN ภายใน 14 วัน', NapSent::isSent($sent, [204], '', '000123', '2026-10-24'), true);
check('BC ห่างเกิน 14 วันยังไม่ส่ง', NapSent::isSent($sent, [204], '', '000123', '2026-10-25'), false);
check('ไม่มีประเภทที่ส่งผลออก = ยังไม่ส่ง', NapSent::isSent($sent, [], '1111111111111', '000123', '2026-10-01'), false);

// ใบเดียวมีทั้ง Anti-HIV และ BC: ส่ง HIV แล้วแต่ BC ยังรอ ใบนี้ยังไม่ส่งครบ
$both = ['101' => ['1111111111111' => ['2026-10-01']], '204' => []];
check('ใบหลายประเภท ส่งไม่ครบ = ยังไม่ส่ง', NapSent::isSent($both, [101, 204], '1111111111111', '000123', '2026-10-01'), false);
$both['204'] = ['000123' => ['2026-10-01']];
check('ใบหลายประเภท ส่งครบ = ส่งแล้ว', NapSent::isSent($both, [101, 204], '1111111111111', '000123', '2026-10-01'), true);

// นับห่าง 14 วันเป็นจำนวนวัน ไม่ใช่วินาที (เขตเวลาที่มีเวลาออมแสงทำให้ 14 วันเกิน 14×86400 วินาที)
date_default_timezone_set('America/New_York');
$dst = ['204' => ['000123' => ['2026-11-04']]];
check('BC ห่าง 14 วันข้ามวันเปลี่ยนเวลา', NapSent::isSent($dst, [204], '', '000123', '2026-10-21'), true);
date_default_timezone_set('UTC');

// ใบที่ NAP บอกว่าตรวจแล้วต้องไม่หาย เมื่อดึง get_lab_result ไม่ได้ และหาผลถึงท้ายช่วง +30 วันเหมือนหน้าส่งผล
$napSentSrc = file_get_contents(__DIR__ . '/../app/NapSent.php');
check('ดึงผลไม่ได้ยังใช้สถานะจากใบ', str_contains($napSentSrc, 'self::sentDates($requests, [])'), true);
check('หาผลถึงท้ายช่วง +30 วัน', str_contains($napSentSrc, "' +30 days'"), true);

// API ไม่รับรหัสแล็บจากผู้ใช้
$ordersSrc = file_get_contents(__DIR__ . '/../public/api/hosxp_orders.php');
check('hosxp_orders ไม่รับ custom_codes', str_contains($ordersSrc, 'custom_codes'), false);

$dashboard = file_get_contents(__DIR__ . '/../public/assets/js/index.js');
$statsSource = file_get_contents(__DIR__ . '/../public/api/stats.php');
check('การ์ดขอเฉพาะยอด', str_contains($dashboard, "summary_only: '1'"), true);
check('ตอบยอดโดยไม่แนบรายการผู้ป่วย', str_contains($statsSource, "echo json_encode(['success' => true, 'summary' => \$summary]);"), true);

$testItem = ['lab_order_number'=>'DEMO', 'lab_items_code'=>'A', 'lab_items_name'=>'Example A', 'lab_order_result'=>'12', 'reported'=>true];
$grouped = \NapLab\HosxpOrders::group([$testItem, ['lab_items_code'=>'B','lab_items_name'=>'Example B','lab_order_result'=>'42'] + $testItem]);
check('หนึ่งใบหลายรายการคงผลตรงตามชื่อ', array_column($grouped[0]['items'], 'value', 'name'), ['Example A'=>'12','Example B'=>'42']);
check('รายงานไม่แสดงผลที่ยังไม่ยืนยัน', \NapLab\HosxpOrders::group([['reported'=>false] + $testItem])[0]['items'][0]['value'], \NapLab\LabValue::NOT_REPORTED);
check('โหมดสรุปไม่สร้างผลรายคน', isset(\NapLab\HosxpOrders::group([['lab_order_number'=>'DEMO','lab_items_code'=>'A']])[0]['items']), false);

$orders = [['cid'=>'DEMO','hn'=>'DEMO-HN','order_date'=>'2099-01-02','matched_lab_codes'=>'A,B']];
$sentByType = [101=>['DEMO'=>['2099-01-02']], 204=>[]];
$groups = [101=>['A'],204=>['B']];
check('ใบผสมแยกสถานะ', NapSent::statuses($orders, $sentByType, $groups)[0], ['hiv'=>'sent','bc'=>'pending','all'=>'pending']);
check('NAP ไม่ตอบไม่ใช่รอส่ง', NapSent::statuses($orders, [], $groups)[0]['all'], 'unknown');
check('ใบเดียวตรงหลายคำสั่งไม่สรุปซ้ำ', array_column(NapSent::statuses([...$orders,...$orders], $sentByType, $groups),'hiv'), ['unknown','unknown']);
