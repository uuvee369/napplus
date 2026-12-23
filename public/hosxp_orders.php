<?php
require_once dirname(__DIR__) . '/includes/auth_guard.php';

$pageTitle = 'ยอดใบสั่งแล็บใน HOSxP';
$pageScripts = [
    'assets/js/hosxp_orders.js',
];
require dirname(__DIR__) . '/app/views/layout_top.php';
?>
<div class="card mb-3">
  <div class="card-body">
    <div class="row g-2 align-items-end">
      <?php require dirname(__DIR__) . '/app/views/date_range.php'; ?>
      <div class="col-12 col-sm-6 col-xl-3 col-xxl-2">
        <label for="lab_type" class="form-label">ประเภทแล็บ</label>
        <select id="lab_type" class="form-select fw-medium">
        <option value="hiv" selected>Anti-HIV</option>
        <option value="bc">เคมีเลือด (BC)</option>
        <option value="all">ทั้งหมด</option>
        </select>
      </div>
      <div class="col-auto"><button type="button" id="searchBtn" class="btn btn-primary"><span>ค้นหา</span></button></div>
    </div>
  </div>
</div>
<div class="mb-3">
<div class="form-selectgroup form-selectgroup-pills" role="radiogroup" aria-label="กรองรายการ">
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="all" checked><span class="form-selectgroup-label">ทั้งหมด <span class="badge bg-secondary-lt ms-2" id="kpiTotal">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="opd"><span class="form-selectgroup-label">ผู้ป่วยนอก (OPD) <span class="badge bg-secondary-lt ms-2" id="kpiOpd">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="ipd"><span class="form-selectgroup-label">ผู้ป่วยใน (IPD) <span class="badge bg-secondary-lt ms-2" id="kpiIpd">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="reported"><span class="form-selectgroup-label">รายงานผลแล้ว <span class="badge bg-secondary-lt ms-2" id="kpiReported">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="pending"><span class="form-selectgroup-label">รอรายงานผล <span class="badge bg-secondary-lt ms-2" id="kpiPending">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="api_sent"><span class="form-selectgroup-label">ส่ง API แล้ว <span class="badge bg-secondary-lt ms-2" id="kpiApiSent">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="api_pending"><span class="form-selectgroup-label">ยังไม่ส่ง API <span class="badge bg-secondary-lt ms-2" id="kpiApiPending">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="api_unknown"><span class="form-selectgroup-label">ตรวจสอบไม่ได้ <span class="badge bg-secondary-lt ms-2" id="kpiApiUnknown">0</span></span></label>
</div>
</div>
<div class="card">
  <div class="card-header">
    <h2 class="card-title">ใบสั่งแล็บ</h2>
    <div class="card-actions btn-list" id="tableToolbar"><?php require dirname(__DIR__) . '/app/views/id_toggle.php'; ?><button type="button" id="btnExportExcel" class="btn">CSV ปิดตัวตน</button>
      <?php if ($canExport): ?><button type="button" id="btnExportFull" class="btn">CSV ข้อมูลเต็ม</button><?php endif; ?>
    </div>
  </div>
  <div class="table-responsive">
    <table aria-label="ใบสั่งแล็บ" id="hosxpLabTable" class="table card-table table-vcenter text-nowrap">
      <thead>
        <tr>
          <th scope="col">#</th>
          <th scope="col">ส่ง API</th>
          <th scope="col">วันที่สั่ง</th>
          <th scope="col">เวลา</th>
          <th scope="col">HN</th>
          <th scope="col">เลขบัตรประชาชน</th>
          <th scope="col">ชื่อ-สกุล ผู้ป่วย</th>
          <th scope="col">อายุ (ปี)</th>
          <th scope="col">เพศ</th>
          <th scope="col">ประเภท</th>
          <th scope="col">รายการและผลตรวจ</th>
          <th scope="col">สถานะรายงานผล</th>
        </tr>
      </thead>
      <tbody>
        <tr><td colspan="12" class="text-secondary">เลือกช่วงวันที่แล้วกดค้นหา</td></tr>
      </tbody>
    </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
