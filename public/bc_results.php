<?php
require_once dirname(__DIR__) . '/includes/auth_guard.php';
$pageTitle = 'ดูผล Blood Chemistry ใน NAPPLUS';
$pageScripts = ['assets/js/bc_results.js'];
require dirname(__DIR__) . '/app/views/layout_top.php';
?>
<div class="card mb-3">
  <div class="card-body">
    <div class="row g-2 align-items-end">
      <?php require dirname(__DIR__) . '/app/views/date_range.php'; ?>
      <div class="col-auto"><button type="button" id="searchBtn" class="btn btn-primary"><span>ค้นหา</span></button></div>
    </div>
  </div>
</div>
<div class="mb-3">
  <?php require dirname(__DIR__) . '/app/views/bc_status_filters.php'; ?>
</div>
<?php require dirname(__DIR__) . '/app/views/bc_summary.php'; ?>
<?php require dirname(__DIR__) . '/app/views/table_search.php'; ?>
<div class="card">
  <div class="card-header">
    <h2 class="card-title">ผลตรวจใน NAPPLUS</h2>
    <div class="card-actions"><?php require dirname(__DIR__) . '/app/views/id_toggle.php'; ?></div>
  </div>
  <div class="table-responsive">
    <table aria-label="ผลตรวจใน NAPPLUS" id="labTable" class="table card-table table-vcenter text-nowrap">
      <thead>
        <tr>
          <th scope="col" rowspan="2">HN <span class="form-help ms-1" tabindex="0" role="button" aria-label="HNคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="HN ไม่ขึ้น? ไปที่ ตั้งค่าระบบ &gt; จับคู่ NAP ↔ HN">?</span></th>
          <th scope="col" rowspan="2">เลขที่ใบส่งตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="เลขที่ใบส่งตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="เลขที่ใบส่งตรวจทางห้องปฏิบัติการใน NAPPLUS">?</span></th>
          <th scope="colgroup" colspan="<?= count(\NapLab\LabValue::BC_ITEMS) ?>" class="text-center">ผลตรวจ</th>
          <th scope="col" rowspan="2">วันที่ส่งตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="วันที่ส่งตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="วันที่ในใบส่งตรวจของ NAPPLUS">?</span></th>
          <th scope="col" rowspan="2">วันที่ตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="วันที่ตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="วันที่ตรวจที่บันทึกใน NAPPLUS มีเครื่องหมายเตือนเมื่อห่างจากวันที่ส่งตรวจเกิน <?= NapLab\NapSent::DAYS ?> วัน">?</span></th>
          <th scope="col" rowspan="2">ผลการพิจารณา <span class="form-help ms-1" tabindex="0" role="button" aria-label="ผลการพิจารณาคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="ผลการพิจารณาของแล็บ มี 2 แบบ: ตรวจได้ หรือ ตรวจไม่ได้ ถ้าตรวจไม่ได้บางรายการ จะบอกจำนวนรายการที่ตรวจไม่ได้">?</span></th>
          <th scope="col" rowspan="2">สาเหตุที่ตรวจไม่ได้ <span class="form-help ms-1" tabindex="0" role="button" aria-label="สาเหตุที่ตรวจไม่ได้คืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="เหตุผลที่แล็บบันทึกไว้เมื่อตรวจรายการนั้นไม่ได้ เช่น เลือดแข็งตัว เลือดแตก หรือเลือดไม่พอ">?</span></th>
          <th scope="col" rowspan="2">สิทธิการรักษาพยาบาล</th>
        </tr>
        <tr>
          <?php foreach (\NapLab\LabValue::BC_ITEMS as $name): ?>
          <th scope="col"><?= htmlspecialchars($name) ?></th>
          <?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
        <tr><td colspan="14" class="text-secondary">เลือกช่วงวันที่แล้วกดค้นหา</td></tr>
      </tbody>
    </table>
  </div>
</div>
<script type="application/json" id="page-data"><?= json_encode(['bcItems' => \NapLab\LabValue::BC_ITEMS], JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
