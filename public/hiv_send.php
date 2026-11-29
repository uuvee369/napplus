<?php
require_once dirname(__DIR__) . '/includes/auth_guard.php';
$pageTitle = 'ส่งผล HIV/PCR เข้า NAPPLUS';
$pageScripts = ['assets/js/hiv_send.js'];
require dirname(__DIR__) . '/app/views/layout_top.php';
?>
<div class="card mb-3">
  <div class="card-body">
    <div class="row g-2 align-items-end">
      <?php require dirname(__DIR__) . '/app/views/date_range.php'; ?>
      <div class="col-12 col-sm-6 col-xl-2">
        <label for="lab_type" class="form-label">ประเภทแล็บ</label>
        <select id="lab_type" class="form-select">
        <option value="101">Anti-HIV</option>
        <option value="102">PCR</option>
        </select>
      </div>
      <div class="col-auto"><button type="button" id="searchBtn" class="btn btn-primary"><span>ค้นหา</span></button></div>
    </div>
  </div>
</div>
<div class="mb-3">
  <?php $sendPage = true; require dirname(__DIR__) . '/app/views/hiv_status_filters.php'; ?>
</div>
<div id="fixAlert" class="alert alert-warning d-none" role="alert">
  <div class="alert-icon"><i class="ti ti-alert-triangle" aria-hidden="true"></i></div>
  <div>
    <h4 class="alert-heading">พบ <span id="fixAlertCount">0</span> ใบที่ผลใน HOSxP ส่งไม่ได้</h4>
    <div class="alert-description">ส่งได้เฉพาะ <?= htmlspecialchars(implode(', ', \NapLab\LabValue::HIV_RESULTS)) ?> (ตามคู่มือ สปสช.) ให้แล็บแก้ผลใน HOSxP แล้วค้นหาใหม่</div>
  </div>
</div>
<?php require dirname(__DIR__) . '/app/views/table_search.php'; ?>
<div class="card">
  <div class="card-header">
    <h2 class="card-title">รายการส่งผล</h2>
    <div class="card-actions btn-list"><?php require dirname(__DIR__) . '/app/views/id_toggle.php'; ?><span class="d-none" id="sendAllBar"><button type="button" id="btnSendAll" class="btn btn-primary" disabled>ส่งทั้งหมดเข้า NAPPLUS (<span id="pendingCount">0</span>)</button></span></div>
  </div>
  <div class="table-responsive">
    <table id="orderTable" class="table card-table table-vcenter text-nowrap">
      <thead>
        <tr>
          <th scope="col">HN</th>
          <th scope="col">เลขบัตรประชาชน</th>
          <th scope="col">เลขที่ใบส่งตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="เลขที่ใบส่งตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="เลขที่ใบส่งตรวจทางห้องปฏิบัติการใน NAPPLUS">?</span></th>
          <th scope="col">วันที่ส่งตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="วันที่ส่งตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="วันที่ในใบส่งตรวจของ NAPPLUS">?</span></th>
          <th scope="col">วันที่รายงาน <span class="form-help ms-1" tabindex="0" role="button" aria-label="วันที่รายงานคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="วันที่รายงานผล Lab ใน HOSxP">?</span></th>
          <th scope="col">ผลการตรวจ</th>
          <th scope="col">สาเหตุที่ตรวจไม่ได้ <span class="form-help ms-1" tabindex="0" role="button" aria-label="สาเหตุที่ตรวจไม่ได้คืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="เหตุผลที่แล็บบันทึกไว้เมื่อตรวจไม่ได้ เช่น ตัวอย่างไม่เพียงพอ">?</span></th>
          <th scope="col">ข้อผิดพลาด <span class="form-help ms-1" tabindex="0" role="button" aria-label="ข้อผิดพลาดคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="ข้อความแจ้งข้อผิดพลาดที่ NAPPLUS ตอบกลับมากับผลของใบนี้">?</span></th>
          <th scope="col">สถานะ <span class="form-help ms-1" tabindex="0" role="button" aria-label="สถานะคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="สถานะใบส่งตรวจใน NAPPLUS: ส่งแล้ว = ตรวจ, ยังไม่ส่ง = รอตรวจ, ยกเลิก = ไม่ตรวจ">?</span></th>
        </tr>
      </thead>
      <tbody>
        <tr><td colspan="9" class="text-secondary">เลือกช่วงวันที่แล้วกดค้นหา</td></tr>
      </tbody>
    </table>
  </div>
</div>
<script>window.PAGE = <?= json_encode(['hivResults' => \NapLab\LabValue::HIV_RESULTS], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
