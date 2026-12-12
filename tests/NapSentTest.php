<?php
declare(strict_types=1);

use NapLab\NapSent;

// ใบที่ตรวจแล้ว หรือมีผลใน get_lab_result นับว่าส่งแล้ว ใบรอตรวจที่ไม่มีผลไม่นับ (ค่าสมมติทั้งหมด)
$requests = [
    ['LAB_REQUEST_ID' => 'HIV-00000-1', 'PATIENT_ID' => '1111111111111', 'LAB_STATUS' => 'ตรวจ'],
    ['LAB_REQUEST_ID' => 'HIV-00000-2', 'PATIENT_ID' => '2222222222222', 'LAB_STATUS' => 'รอตรวจ'],
    ['LAB_REQUEST_ID' => 'HIV-00000-3', 'PATIENT_ID' => '3333333333333', 'LAB_STATUS' => 'รอตรวจ'],
];
$results = [['LAB_REQUEST_ID' => 'HIV-00000-3']];
check('ส่งแล้ว: ตรวจแล้วหรือมีผล', array_keys(NapSent::patientIds($requests, $results)), [1111111111111, 3333333333333]);

// แยกตามประเภท: ส่ง Anti-HIV แล้วไม่ทำให้ใบ BC ของคนเดียวกันเป็นส่งแล้ว, BC เทียบด้วย HN
$sent = ['101' => ['1111111111111' => true], '204' => ['000123' => true]];
check('Anti-HIV ส่งแล้ว', NapSent::isSent($sent, [101], '1111111111111', '000999'), true);
check('BC ของคนที่ส่ง Anti-HIV แล้วยังไม่ส่ง', NapSent::isSent($sent, [204], '1111111111111', '000999'), false);
check('BC เทียบด้วย HN', NapSent::isSent($sent, [204], '', '000123'), true);
check('ไม่มีประเภทที่ส่งผลออก = ยังไม่ส่ง', NapSent::isSent($sent, [], '1111111111111', '000123'), false);

// CD4/VL รพ. ไม่ได้ส่งผลออก หน้ายอดใบสั่งแล็บต้องแสดง "-" ไม่ใช่ "ยังไม่ส่ง" และ API ไม่รับรหัสแล็บจากผู้ใช้
$ordersSrc = file_get_contents(__DIR__ . '/../public/api/hosxp_orders.php');
check('แถวที่ไม่ใช่งานส่งออก is_api_sent = null', str_contains($ordersSrc, '$row_types === [] ? null'), true);
check('hosxp_orders ไม่รับ custom_codes', str_contains($ordersSrc, 'custom_codes'), false);
