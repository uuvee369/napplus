<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_guard.php';

// เทียบผล CD4 / VL ของ NAPPLUS กับ HOSxP XE หน้าเดียวกัน ต่างกันที่รหัสแล็บ ตัวกรอง และคอลัมน์
$labs = [
    'cd4' => [
        'title'   => 'เทียบผล CD4',
        'code'    => '201',
        'filters' => [
            ['Abs.CD4 (เซลล์)', 'data-clin-type="abs" data-status', 'kpi_abs', [
                'normal' => 'ปกติ (≥500)', 'moderate' => 'ลดลง (200-499)', 'low' => 'บกพร่อง (<200)', 'none' => 'ไม่มีค่า']],
            ['%CD4', 'data-clin-type="pct" data-status', 'kpi_pct', [
                'normal' => 'ปกติ (≥29%)', 'moderate' => 'ปานกลาง (14-28%)', 'low' => 'ต่ำมาก (<14%)', 'none' => 'ไม่มีค่า']],
        ],
        'columns' => ['รายการ Lab', 'เลขที่ใบส่งตรวจ', 'NAP Number', 'HN', 'วันที่ผล', '%CD4 (NAPPLUS)', 'Abs.CD4 (NAPPLUS)',
            'หน่วยตรวจ', 'หน่วยอื่น', 'ผลใน HOSxP XE', 'สถานะการลงผล'],
    ],
    'vl' => [
        'title'   => 'เทียบผล Viral Load (VL)',
        'code'    => '202',
        'filters' => [
            ['Viral Load (copies/mL)', 'data-clin-status', 'kpi_vl', [
                'suppressed' => 'กดเชื้อสำเร็จ (<50 / U=U)', 'viremia' => 'เฝ้าระวัง (50-999)', 'high' => 'เสี่ยงดื้อยา (≥1,000)', 'none' => 'ไม่มีค่า']],
        ],
        'columns' => ['NAP Number', 'HN', 'เลขที่ใบส่งตรวจ', 'วันที่ผล', 'ผล VL (NAPPLUS)', 'VL', 'VL log10 (คำนวณ)',
            'ตรวจพบ', 'หน่วยตรวจ', 'ผลใน HOSxP XE', 'สถานะการลงผล'],
    ],
];
$lab = $labs[$_GET['lab'] ?? ''] ?? null;
if ($lab === null) {
    header('Location: compare.php?lab=cd4');
    exit;
}

$pageTitle   = $lab['title'];
$pageScripts = ['assets/js/compare.js'];
require dirname(__DIR__) . '/app/views/layout_top.php';
?>
<div class="card mb-3">
  <div class="card-body">
    <div class="row g-2 align-items-end">
      <?php require dirname(__DIR__) . '/app/views/date_range.php'; ?>
      <div class="col-auto"><button type="button" id="searchBtn" data-lab="<?= $lab['code'] ?>" class="btn btn-primary"><span>ตรวจสอบผล</span></button></div>
    </div>
  </div>
</div>
<?php require dirname(__DIR__) . '/app/views/comparison_filters.php'; ?>
<?php foreach ($lab['filters'] as [$label, $attr, $kpiPrefix, $options]): ?>
<div class="mb-3">
  <div class="form-label"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></div>
  <div class="form-selectgroup form-selectgroup-pills" role="radiogroup" aria-label="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>">
    <?php foreach ($options as $status => $text): ?>
      <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" <?= $attr ?>="<?= $status ?>"><span class="form-selectgroup-label"><?= htmlspecialchars($text, ENT_QUOTES, 'UTF-8') ?> <span class="badge bg-secondary-lt ms-1" id="<?= $kpiPrefix ?>_<?= $status ?>">0</span></span></label>
    <?php endforeach; ?>
  </div>
</div>
<?php endforeach; ?>
<?php require dirname(__DIR__) . '/app/views/table_search.php'; ?>
<div class="card">
  <div class="card-header">
    <h2 class="card-title">ผลการเทียบกับ HOSxP XE</h2>
    <div class="card-actions"><?php require dirname(__DIR__) . '/app/views/id_toggle.php'; ?></div>
  </div>
  <div class="table-responsive">
    <table id="labTable" class="table card-table table-vcenter text-nowrap">
      <thead>
        <tr>
          <?php foreach ($lab['columns'] as $column): ?>
            <th scope="col"><?= $column === 'เลขที่ใบส่งตรวจ' ? 'เลขที่ใบส่งตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="เลขที่ใบส่งตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="เลขที่ใบส่งตรวจทางห้องปฏิบัติการใน NAPPLUS">?</span>' : htmlspecialchars($column, ENT_QUOTES, 'UTF-8') ?></th>
          <?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
        <tr><td colspan="<?= count($lab['columns']) ?>" class="text-secondary">เลือกช่วงวันที่แล้วกดค้นหา</td></tr>
      </tbody>
    </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
