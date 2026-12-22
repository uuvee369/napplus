<?php
require_once dirname(__DIR__) . '/includes/auth_guard.php';
$pageTitle = 'ดูผล HIV/PCR ใน NAPPLUS';
$pageScripts = ['assets/js/hiv_results.js'];
require dirname(__DIR__) . '/app/views/layout_top.php';
?>
<div class="card mb-3">
  <div class="card-body">
    <div class="row g-2 align-items-end">
      <?php require dirname(__DIR__) . '/app/views/date_range.php'; ?>
      <div class="col-12 col-sm-6 col-xl-2">
        <label for="lab_type" class="form-label">ประเภทแล็บ</label>
        <select id="lab_type" class="form-select">
        <option value="101" selected>Anti-HIV</option>
        <option value="102">PCR</option>
        </select>
      </div>
      <div class="col-auto"><button type="button" id="searchBtn" class="btn btn-primary"><span>ค้นหา</span></button></div>
    </div>
  </div>
</div>
<div class="mb-3">
  <?php require dirname(__DIR__) . '/app/views/hiv_status_filters.php'; ?>
</div>
<?php require dirname(__DIR__) . '/app/views/table_search.php'; ?>
<div class="card">
  <div class="card-header">
    <h2 class="card-title">ผลตรวจใน NAPPLUS</h2>
    <div class="card-actions"><?php require dirname(__DIR__) . '/app/views/id_toggle.php'; ?></div>
  </div>
  <div class="table-responsive">
    <table id="labTable" class="table card-table table-vcenter text-nowrap">
      <thead>
        <tr>
          <th scope="col">HN</th>
          <th scope="col">เลขบัตรประชาชน</th>
          <th scope="col">เลขที่ใบส่งตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="เลขที่ใบส่งตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="เลขที่ใบส่งตรวจทางห้องปฏิบัติการใน NAPPLUS">?</span></th>
          <th scope="col">วันที่ส่งตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="วันที่ส่งตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="วันที่ในใบส่งตรวจของ NAPPLUS">?</span></th>
          <th scope="col">วันที่ตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="วันที่ตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="วันที่ตรวจที่บันทึกใน NAPPLUS มีป้ายเตือนเมื่อไม่ตรงกับวันที่ส่งตรวจ">?</span></th>
          <th scope="col">รหัสสถานที่ตรวจ</th>
          <th scope="col">การตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="การตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="ผลการพิจารณาของแล็บ: ตรวจได้, ตรวจไม่ได้ หรือ Unamplifiable (ขยายสารพันธุกรรมไม่ได้ ใช้กับ PCR เท่านั้น)">?</span></th>
          <th scope="col">ผลการตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="ผลการตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="ผลที่ NAPPLUS เก็บไว้: Positive, Negative, Inconclusive">?</span></th>
          <th scope="col">สาเหตุที่ตรวจไม่ได้ <span class="form-help ms-1" tabindex="0" role="button" aria-label="สาเหตุที่ตรวจไม่ได้คืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="เหตุผลที่แล็บบันทึกไว้เมื่อตรวจไม่ได้ เช่น ตัวอย่างไม่เพียงพอ">?</span></th>
          <th scope="col">ข้อผิดพลาด <span class="form-help ms-1" tabindex="0" role="button" aria-label="ข้อผิดพลาดคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="ข้อความแจ้งข้อผิดพลาดที่ NAPPLUS ตอบกลับมากับผลของใบนี้">?</span></th>
        </tr>
      </thead>
      <tbody>
        <tr><td colspan="10" class="text-secondary">เลือกช่วงวันที่แล้วกดค้นหา</td></tr>
      </tbody>
    </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
