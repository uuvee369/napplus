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
