<?php
require_once dirname(__DIR__) . '/includes/auth_guard.php';
// รหัสรายการ BC ใน HIS จากหน้าตั้งค่าเท่านั้น (JS ใช้จับคู่ผล) ยังไม่ได้ตั้ง = ว่าง ช่องนั้นแสดง N/A และไม่ถูกส่ง
$bcCodes = [];
foreach (['wbc', 'hb', 'cr', 'chol', 'fbs', 'tg', 'sgpt_alt'] as $item) {
    $bcCodes[$item] = (string) config_get("bc.code_$item", '');
}
$pageTitle = 'ส่งผล Blood Chemistry เข้า NAPPLUS';
$pageScripts = ['assets/js/bc_send.js'];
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
  <?php $sendPage = true; require dirname(__DIR__) . '/app/views/bc_status_filters.php'; ?>
</div>
<?php require dirname(__DIR__) . '/app/views/bc_summary.php'; ?>
<?php require dirname(__DIR__) . '/app/views/table_search.php'; ?>
<div class="card">
  <div class="card-header">
    <h2 class="card-title">รายการส่งผล</h2>
    <div class="card-actions btn-list"><?php require dirname(__DIR__) . '/app/views/id_toggle.php'; ?><span class="d-none" id="sendAllBar"><button type="button" id="btnSendAll" class="btn btn-primary" disabled>ส่งทั้งหมดเข้า NAPPLUS (<span id="pendingCount">0</span>)</button></span></div>
  </div>
  <div class="table-responsive" id="lab-results-container">
    <table aria-label="รายการส่งผล" id="labTable" class="table card-table table-vcenter text-nowrap">
      <thead>
        <tr>
          <th scope="col" rowspan="2">HN <span class="form-help ms-1" tabindex="0" role="button" aria-label="HNคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="HN ไม่ขึ้น? ไปที่ ตั้งค่าระบบ &gt; จับคู่ NAP ↔ HN">?</span></th>
          <th scope="col" rowspan="2">เลขที่ใบส่งตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="เลขที่ใบส่งตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="เลขที่ใบส่งตรวจทางห้องปฏิบัติการใน NAPPLUS">?</span></th>
          <th scope="colgroup" colspan="7" class="text-center">ผลตรวจ</th>
          <th scope="col" rowspan="2">สถานะ <span class="form-help ms-1" tabindex="0" role="button" aria-label="สถานะคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="สถานะใบส่งตรวจใน NAPPLUS: ส่งแล้ว = ตรวจ, ยังไม่ส่ง = รอตรวจ, ยกเลิก = ไม่ตรวจ">?</span></th>
          <th scope="col" rowspan="2">สาเหตุที่ตรวจไม่ได้ <span class="form-help ms-1" tabindex="0" role="button" aria-label="สาเหตุที่ตรวจไม่ได้คืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="กรอกก่อนกดส่ง เมื่อมีรายการที่ตรวจไม่ได้ เช่น ตัวอย่างไม่เพียงพอ">?</span></th>
          <th scope="col" rowspan="2">สถานะการอนุมัติ</th>
          <th scope="col" rowspan="2">วันที่ส่งตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="วันที่ส่งตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="วันที่ในใบส่งตรวจของ NAPPLUS">?</span></th>
          <th scope="col" rowspan="2">วันที่ตรวจ <span class="form-help ms-1" tabindex="0" role="button" aria-label="วันที่ตรวจคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="วันที่ตรวจที่บันทึกใน NAPPLUS ขึ้นหลังส่งผลแล้ว">?</span></th>
          <th scope="col" rowspan="2">ผลการพิจารณา <span class="form-help ms-1" tabindex="0" role="button" aria-label="ผลการพิจารณาคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="ตรวจได้ หรือตรวจไม่ได้ ขึ้นหลังส่งผลแล้ว">?</span></th>
          <th scope="col" rowspan="2">เลขทะเบียนผู้ป่วย <span class="form-help ms-1" tabindex="0" role="button" aria-label="เลขทะเบียนผู้ป่วยคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="เลข NAP ID ของผู้ป่วย">?</span></th>
          <th scope="col" rowspan="2">สิทธิการรักษาพยาบาล</th>
          <th scope="col" rowspan="2">รหัสหน่วยบริการที่ส่งตรวจ</th>
          <th scope="col" rowspan="2">รหัสหน่วยบริการที่ตรวจ</th>
          <th scope="col" rowspan="2">วันที่สั่ง Lab <span class="form-help ms-1" tabindex="0" role="button" aria-label="วันที่สั่ง Lab คืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="วันที่สั่ง Lab ใน HOSxP">?</span></th>
          <th scope="col" rowspan="2">วันที่รายงาน <span class="form-help ms-1" tabindex="0" role="button" aria-label="วันที่รายงานคืออะไร" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="วันที่รายงานผล Lab ใน HOSxP">?</span></th>
          <th scope="col" rowspan="2">ลำดับที่</th>
        </tr>
        <tr>
          <th scope="col">WBC</th>
          <th scope="col">Hb</th>
          <th scope="col">Cr.</th>
          <th scope="col">Chol</th>
          <th scope="col">FBS</th>
          <th scope="col">TG</th>
          <th scope="col">SGPT (ALT)</th>
        </tr>
      </thead>
      <tbody>
        <tr><td colspan="22" class="text-secondary">เลือกช่วงวันที่แล้วกดค้นหา</td></tr>
      </tbody>
    </table>
  </div>
</div>
<script>window.PAGE = <?= json_encode(['bcCodes' => $bcCodes], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
