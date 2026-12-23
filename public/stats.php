<?php
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'สถิติการส่งผล';
$pageScripts = [
    'assets/vendor/libs/apex-charts/apexcharts.min.js',
    'assets/js/stats.js',
];
require dirname(__DIR__) . '/app/views/layout_top.php';
?>
<div class="card mb-3">
  <div class="card-body">
    <div class="row g-2 align-items-end">
      <?php require dirname(__DIR__) . '/app/views/date_range.php'; ?>
      <div class="col-12 col-sm-6 col-xl-3 col-xxl-2">
        <label class="form-label" for="selectLabType">ประเภทแล็บ</label>
        <select id="selectLabType" class="form-select">
        <option value="all" selected>ทุกประเภท</option>
        <option value="hiv">Anti-HIV</option>
        <option value="bc">เคมีเลือด (BC)</option>
        </select>
      </div>
      <div class="col-auto"><button type="button" id="btnSearch" class="btn btn-primary">ค้นหา</button></div>
    </div>
  </div>
</div>
<div class="card mb-3">
  <div class="card-header"><h2 class="card-title">สรุปการส่งผล</h2></div>
  <div class="table-responsive">
    <table aria-label="สรุปการส่งผล" class="table card-table table-vcenter">
      <thead><tr><th scope="col">กลุ่ม</th><th scope="col">ทั้งหมด</th><th scope="col">ส่งแล้ว</th><th scope="col">ยังไม่ส่ง</th><th scope="col">ตรวจสอบไม่ได้</th><th scope="col" class="w-25">อัตราส่ง</th></tr></thead>
      <tbody>
        <?php foreach (['all' => 'รวม', 'hiv' => 'Anti-HIV', 'bc' => 'BC'] as $key => $label): ?>
          <tr>
            <th scope="row"><?= $label ?></th>
            <?php foreach (['total' => 'ทั้งหมด', 'sent' => 'ส่งแล้ว', 'pending' => 'ยังไม่ส่ง', 'unknown' => 'ตรวจสอบไม่ได้'] as $status => $statusLabel): ?>
              <td><div class="form-selectgroup"><label class="form-selectgroup-item"><input type="radio" name="statFilter" class="form-selectgroup-input" data-stat-filter="<?= $key ?>-<?= $status ?>" aria-label="กรอง <?= $label ?> <?= $statusLabel ?>"<?= $key === 'all' && $status === 'total' ? ' checked' : '' ?>><span class="form-selectgroup-label" id="stat-<?= $key ?>-<?= $status ?>">0</span></label></div></td>
            <?php endforeach; ?>
            <td>
              <div class="d-flex align-items-center">
                <div class="progress progress-sm flex-grow-1 me-2"><div class="progress-bar bg-success" id="stat-<?= $key ?>-bar" style="width: 0%" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" aria-label="อัตราส่ง <?= $label ?>"></div></div>
                <span id="stat-<?= $key ?>-rate">0%</span>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<div class="row row-cards mb-3">
  <div class="col-12">
    <div class="card h-100">
      <div class="card-header flex-wrap gap-2">
        <div><h2 class="card-title" id="timelineChartTitle">การส่งผลรายวัน</h2><div id="timelineChartSubtitle" class="card-subtitle"></div></div>
      </div>
      <div class="card-body"><div id="chartTimeline"></div></div>
    </div>
  </div>
  <div class="col-12">
    <div class="card h-100">
      <div class="card-header flex-wrap gap-2">
        <div><h2 class="card-title">การส่งผลแยกตามประเภทแล็บ</h2></div>
      </div>
      <div class="card-body"><div id="chartCategoryBar"></div></div>
    </div>
  </div>
</div>
<div class="card mb-3" id="labItemSummaryCard">
  <div class="card-header flex-wrap gap-2">
    <div><h2 class="card-title">สรุปตามรายการตรวจ</h2><div class="card-subtitle" id="labItemSummarySubtitle"></div></div>
    <div class="card-actions"><button type="button" id="btnExportLabItemSummary" class="btn">CSV ปิดตัวตน</button>
      <?php if ($canExport): ?><button type="button" id="btnExportFull" class="btn">CSV ข้อมูลเต็ม</button><?php endif; ?>
    </div>
  </div>
  <div class="card-body py-2">รายการตรวจ <span id="labItemCountVal">0</span> รายการ</div>
  <div class="table-responsive">
    <table aria-label="สรุปตามรายการตรวจ" id="labItemSummaryTable" class="table card-table table-vcenter text-nowrap">
            <thead>
                <tr class="text-center align-middle">
                    <th scope="col">#</th>
                    <th scope="col">หมวดหมู่ LAB</th>
                    <th scope="col">รหัส LAB</th>
                    <th scope="col" class="text-start">ชื่อรายการตรวจ LAB</th>
                    <th scope="col">สั่งตรวจทั้งหมด</th>
                    <th scope="col">ส่ง API แล้ว</th>
                    <th scope="col">ยังไม่ส่ง API</th>
                    <th scope="col">ตรวจสอบไม่ได้</th>
                    <th scope="col">ผู้ป่วยนอก (OPD)</th>
                    <th scope="col">ผู้ป่วยใน (IPD)</th>
                    <th scope="col">อัตราส่งสำเร็จ (%)</th>
                    <th scope="col">การกรอง</th>
                </tr>
            </thead>
            <tbody id="labItemSummaryTbody">
        <tr><td colspan="12" class="text-secondary">เลือกช่วงวันที่แล้วกดค้นหา</td></tr>
            </tbody>
            <tfoot id="labItemSummaryTfoot" class="fw-semibold">
            </tfoot>
        </table>
  </div>
</div>
<div class="card mb-3">
  <div class="card-header flex-wrap gap-2">
    <div><h2 class="card-title">รายละเอียดคำสั่งตรวจ</h2><div class="card-subtitle" id="tableSubtitle"></div></div>
    <div class="card-actions btn-list"><?php require dirname(__DIR__) . '/app/views/id_toggle.php'; ?><button type="button" id="btnExportExcel" class="btn">ส่งออก CSV</button></div>
  </div>
  <div class="card-body py-2"><span id="activeFilterBadge">ทั้งหมด</span> · <span id="rowCountBadge">0 รายการ</span></div>
  <div class="table-responsive">
    <table aria-label="รายละเอียดคำสั่งตรวจ" id="statLabTable" class="table card-table table-vcenter text-nowrap">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">ส่ง API</th>
                    <th scope="col">วันที่สั่งตรวจ</th>
                    <th scope="col">เวลา</th>
                    <th scope="col">HN</th>
                    <th scope="col">เลขบัตรประชาชน</th>
                    <th scope="col">ชื่อ-สกุล ผู้ป่วย</th>
                    <th scope="col">อายุ</th>
                    <th scope="col">เพศ</th>
                    <th scope="col">ประเภท</th>
                    <th scope="col">กลุ่มแล็บ</th>
                    <th scope="col">รายการและผลตรวจ</th>
                    <th scope="col">สถานะรายงาน</th>
                </tr>
            </thead>
            <tbody id="statLabTableBody">
        <tr><td colspan="13" class="text-secondary">เลือกช่วงวันที่แล้วกดค้นหา</td></tr>
            </tbody>
        </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
