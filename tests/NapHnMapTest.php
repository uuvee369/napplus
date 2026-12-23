<?php
declare(strict_types=1);

check('NAP ID มีเว้นวรรค', \NapLab\NapHnMap::normalize(' D4-2099- 000001 '), 'D4-2099-000001');
check('NAP ID มี NBSP / zero-width', \NapLab\NapHnMap::normalize("D4-2099\u{00A0}-000001\u{200B}"), 'D4-2099-000001');

$mapDb = new class extends Pdo\Sqlite {
    public int $queries = 0;
    public function __construct() { parent::__construct('sqlite::memory:'); }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->queries++;
        return parent::prepare($query, $options);
    }
};
$mapDb->createFunction('chr', mb_chr(...), 1);
$mapDb->exec("CREATE TABLE nap_hn_map(nap_id TEXT, hn TEXT);
    CREATE TABLE clinicmember(nap_number TEXT, hn TEXT);
    INSERT INTO nap_hn_map VALUES ('DEMO','LOCAL');
    INSERT INTO clinicmember VALUES ('DEMO','OTHER'), ('MISS','ONE'), ('TWO','ONE'), ('TWO','OTHER')");
$mapped = \NapLab\NapHnMap::hns(['DE MO', 'MISS', 'TWO'], $mapDb, $mapDb);
check('ค้นเป็นชุด เคารพทะเบียนและไม่เดา HN', $mapped, ['DE MO'=>'LOCAL','MISS'=>'ONE','TWO'=>null]);
foreach ([1, 100, 501] as $size) {
    $mapDb->queries = 0;
    $list = array_map(fn($i) => "DEMO-$i", range(1, $size));
    \NapLab\NapHnMap::hns($list, $mapDb, $mapDb);
    check("จำนวนคำค้นเมื่อไม่พบคู่ $size ใบ", $mapDb->queries, 2 * (int)ceil($size / 250));
}

$mapDb->exec("CREATE TABLE lab_head(hn, lab_order_number, order_date, report_date, confirm_report);
    CREATE TABLE lab_order(lab_order_number, lab_items_code TEXT, lab_order_result, confirm);
    INSERT INTO lab_head VALUES ('A',1,'2099-01-09','2099-01-09','Y'), ('A',2,'2099-01-11','2099-01-12','Y'),
        ('B',3,'2099-01-10','2099-01-10','Y'), ('A',4,'2099-03-01','2099-03-03','Y');
    INSERT INTO lab_order VALUES (1,'demo','1','Y'), (2,'demo','2','Y'), (3,'demo','3','N'), (4,'demo','4','Y')");
$targets = [['A','2099-01-10'], ['B','2099-01-10'], ['A','2099-03-01'], ['A','2099-01-09'], ['A','2099-04-01']];
$rows = \NapLab\RequestSearch::bcOrders($mapDb, $targets, ['demo']);
check('ห่างเท่ากัน วันรายงานใหม่มาก่อน', array_column($rows[0], 'lab_order_result'), ['2','1']);
check('แยก HN และไม่แสดงผลที่ยังไม่ยืนยัน', $rows[1][0]['lab_order_result'], \NapLab\LabValue::NOT_REPORTED);
check('คนเดิมคนละช่วง', array_column($rows[2], 'lab_order_result'), ['4']);
check('วันตรงมาก่อน', $rows[3][0]['lab_order_result'], '1');
check('นอกช่วงไม่ใช้ส่ง', isset($rows[4]), false);
$hint = \NapLab\RequestSearch::bcOrders($mapDb, [4 => $targets[4]], ['demo'], true);
check('คำเตือนคืนวันที่ไม่มีค่าผล', $hint[4][0], ['hn'=>'A','order_date'=>'2099-03-01']);
