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
check('BC ของคนที่ส่ง Anti-HIV แล้วยังไม่ส่ง', NapSent::isSent($sent, [204], '1111111111111', '000999', '2026-10-01'), false);
check('BC เทียบด้วย HN ภายใน 7 วัน', NapSent::isSent($sent, [204], '', '000123', '2026-10-15'), true);
check('BC ห่างเกิน 7 วันยังไม่ส่ง', NapSent::isSent($sent, [204], '', '000123', '2026-10-25'), false);
check('ไม่มีประเภทที่ส่งผลออก = ยังไม่ส่ง', NapSent::isSent($sent, [], '1111111111111', '000123', '2026-10-01'), false);

// CD4/VL รพ. ไม่ได้ส่งผลออก หน้ายอดใบสั่งแล็บต้องแสดง "-" ไม่ใช่ "ยังไม่ส่ง" และ API ไม่รับรหัสแล็บจากผู้ใช้
$ordersSrc = file_get_contents(__DIR__ . '/../public/api/hosxp_orders.php');
check('แถวที่ไม่ใช่งานส่งออก is_api_sent = null', str_contains($ordersSrc, '$row_types === [] ? null'), true);
check('hosxp_orders ไม่รับ custom_codes', str_contains($ordersSrc, 'custom_codes'), false);
