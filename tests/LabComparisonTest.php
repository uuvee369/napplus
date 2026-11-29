<?php
declare(strict_types=1);

use NapLab\{LabComparison, LabType};

$his = new PDO('sqlite::memory:');
$his->exec('CREATE TABLE lab_head (lab_order_number TEXT, hn TEXT, order_date TEXT)');
$his->exec('CREATE TABLE lab_order (lab_order_number TEXT, lab_items_code TEXT, lab_order_result TEXT)');
$his->exec("INSERT INTO lab_head VALUES ('A','01','2026-10-15'),('B','01','2026-10-16'),('C','02','2026-10-15')");
$his->exec("INSERT INTO lab_order VALUES ('A','11',''),('A','12',NULL),('B','11','9'),('C','11','9'),('A','99','8')");
$his->exec('PRAGMA query_only = ON');
$cd4 = LabComparison::expected(LabType::Cd4, ['result1' => '20', 'result2' => '500']);
$codes = ['%CD4' => ['11'], 'Abs.CD4' => ['12']];
$orders = LabComparison::orders($his, '01', '2026-10-15', ['11', '12']);
check('อ่านเฉพาะ HN วันที่ และรหัสแล็บที่ตรงกัน', count($orders), 2);
$compare = fn($rows) => LabComparison::compare($cd4, $codes, $rows)['status'];
check('มีใบสั่งแต่ยังว่าง', $compare($orders), 'pending');
$orders[0]['lab_order_result'] = '20.00 %';
check('ลงค่าหนึ่งช่อง', $compare($orders), 'partial');
$orders[1]['lab_order_result'] = '500';
check('ลงครบและตรง', $compare($orders), 'matched');
$orders[1]['lab_order_result'] = '501';
check('ลงแล้วแต่ต่าง', $compare($orders), 'different');
check('หาใบสั่งไม่พบ', $compare([]), 'review');
$other = $orders[0];
$other['lab_order_number'] = 'D';
check('มีใบสั่งหลายใบ', $compare([...$orders, $other]), 'review');
check('ช่องเดียวมีหลายค่าที่ขัดกัน', $compare([...$orders, array_merge($orders[0], ['lab_order_result' => '25'])]), 'review');
check('ไม่มีผลอ้างอิงจาก NAP', LabComparison::compare(['%CD4' => '-'], $codes, $orders)['status'], 'review');

$vlCodes = ['VL' => ['21','23'], 'VL log10' => ['22']];
$vl = LabComparison::expected(LabType::ViralLoad, ['result1' => '<', 'result2' => '20']);
check('log10 เก็บเครื่องหมายเดิม', $vl['VL log10'], '<1.30');
$vlRows = [
    ['lab_order_number' => 'V', 'lab_items_code' => '23', 'lab_order_result' => '<20'],
    ['lab_order_number' => 'V', 'lab_items_code' => '22', 'lab_order_result' => '< 1.3'],
];
check('VL ตรงกันรวมเครื่องหมายและรหัสสำรอง', LabComparison::compare($vl, $vlCodes, $vlRows)['status'], 'matched');
$vlRows[0]['lab_order_result'] = '20';
check('VL ขาดเครื่องหมายถือว่าต่าง', LabComparison::compare($vl, $vlCodes, $vlRows)['status'], 'different');
check('ศูนย์เป็นผลที่ลงได้จริง', LabComparison::compare(['VL' => '0'], $vlCodes,
    [array_merge($vlRows[0], ['lab_order_result' => '0.0'])])['status'], 'matched');
check('ศูนย์ไม่มี log10', LabComparison::expected(LabType::ViralLoad, ['result2' => '0'])['VL log10'], '');
check('ค่าที่แสดงมีหลักพัน', LabComparison::expected(LabType::ViralLoad, ['result2' => '1,000'])['VL log10'], '3.00');

// HOSxP อ่านอย่างเดียว ห้ามมี endpoint เขียนผล CD4/VL กลับมา
foreach (['cd4', 'vl'] as $lab) {
    check("ไม่มีช่องทางเขียนผล $lab ลง HOSxP", is_file(__DIR__ . "/../public/api/save_{$lab}_result_to_lab_order.php"), false);
}
