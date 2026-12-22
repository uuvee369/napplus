<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/usage_log.php';

// เฉพาะ Admin
if (!user_is_admin($local_conn, $_SESSION['user_id'] ?? '')) {
    $_SESSION['flash_error'] = 'คุณไม่มีสิทธิ์เข้าถึงหน้าประวัติการใช้งาน (เฉพาะผู้ดูแลระบบ Admin เท่านั้น)';
    header('Location: index.php');
    exit();
}

$pageTitle   = 'ประวัติการใช้งาน';
$pageScripts = ['assets/js/usage_history.js'];
require dirname(__DIR__) . '/app/views/layout_top.php';
?>
<div class="card mb-3">
  <div class="card-body">
    <div class="row g-2 align-items-end">
      <?php require dirname(__DIR__) . '/app/views/date_range.php'; ?>
      <div class="col-auto"><button type="button" id="btnSearchDate" class="btn btn-primary">ค้นหา</button></div>
      <div class="col-auto"><button type="button" id="btnShowAllDates" class="btn">ทุกช่วงเวลา</button></div>
    </div>
  </div>
</div>
<div class="card">
  <div class="card-header flex-wrap gap-2">
    <div><h2 class="card-title">บันทึกการใช้งาน</h2></div>
    <div class="card-actions btn-list">
      <button type="button" class="btn" id="btnRefreshLogs">รีเฟรช</button>
    </div>
  </div>
  <div class="card-body border-bottom">
    <div class="form-selectgroup form-selectgroup-pills mb-3" role="radiogroup" aria-label="กรองกิจกรรม">
      <label class="form-selectgroup-item"><input type="radio" name="logFilter" class="form-selectgroup-input" data-log-filter="all" checked><span class="form-selectgroup-label">ทั้งหมด <span class="badge bg-secondary-lt ms-1" id="kpiTotal">0</span></span></label>
      <label class="form-selectgroup-item"><input type="radio" name="logFilter" class="form-selectgroup-input" data-log-filter="LOGIN_SUCCESS"><span class="form-selectgroup-label">เข้าสู่ระบบสำเร็จ <span class="badge bg-secondary-lt ms-1" id="kpiLoginSuccess">0</span></span></label>
      <label class="form-selectgroup-item"><input type="radio" name="logFilter" class="form-selectgroup-input" data-log-filter="LOGIN_FAIL_ALL"><span class="form-selectgroup-label">ล็อกอินผิด / ระงับ <span class="badge bg-secondary-lt ms-1" id="kpiLoginFail">0</span></span></label>
      <label class="form-selectgroup-item"><input type="radio" name="logFilter" class="form-selectgroup-input" data-log-filter="API_ACTION"><span class="form-selectgroup-label">ส่งแล็บและ API <span class="badge bg-secondary-lt ms-1" id="kpiApiAction">0</span></span></label>
    </div>
    <label class="form-label" for="uhSearchInput">ค้นหาในรายการ</label>
    <input type="search" id="uhSearchInput" class="form-control" placeholder="ผู้ใช้, IP, หน้าเว็บ หรือกิจกรรม">
  </div>
  <div class="table-responsive">
    <table aria-label="บันทึกการใช้งาน" id="uhTable" class="table card-table table-vcenter text-nowrap">
      <thead>
        <tr>
          <th scope="col" class="text-center">ลำดับ</th>
          <th scope="col" class="text-center">วัน-เวลา</th>
          <th scope="col">ผู้ใช้งาน</th>
          <th scope="col" class="text-center">ประเภทกิจกรรม</th>
          <th scope="col">หน้าที่เข้าใช้ / กิจกรรม</th>
          <th scope="col" class="text-center">IP เครื่อง</th>
          <th scope="col" class="text-center">อุปกรณ์ / Browser</th>
          <th scope="col" class="text-center">สถานะ</th>
          <th scope="col" class="text-center">ดูเพิ่ม</th>
        </tr>
      </thead>
      <tbody id="uhTableBody">
        <tr>
          <td colspan="9" class="text-center py-5 text-secondary">
            <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
            กำลังโหลดข้อมูลประวัติการใช้งาน...
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</div>
<div class="modal fade" id="uhModal" tabindex="-1" aria-labelledby="usageModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header gap-2">
          <h5 id="usageModalTitle" class="modal-title mb-0 flex-grow-1 d-flex align-items-center gap-2">
            <i class="ti ti-list" aria-hidden="true"></i> รายละเอียดประวัติการใช้งาน
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิดหน้าต่าง"></button>
        </div>

        <div class="modal-body">
          <dl class="datagrid">
            <div class="datagrid-item"><dt class="datagrid-title">วันและเวลา</dt><dd class="datagrid-content text-break" id="mDateThai">-</dd></div>
            <div class="datagrid-item"><dt class="datagrid-title">ผู้ใช้งาน</dt><dd class="datagrid-content text-break" id="mUser">-</dd></div>
            <div class="datagrid-item"><dt class="datagrid-title">ตำแหน่ง</dt><dd class="datagrid-content text-break" id="mPos">-</dd></div>
            <div class="datagrid-item"><dt class="datagrid-title">ประเภทกิจกรรม</dt><dd class="datagrid-content text-break" id="mActType">-</dd></div>
            <div class="datagrid-item"><dt class="datagrid-title">สถานะ</dt><dd class="datagrid-content text-break" id="mStatusBadge">-</dd></div>
            <div class="datagrid-item"><dt class="datagrid-title">หน้าที่เข้าใช้</dt><dd class="datagrid-content text-break" id="mPageTitle">-</dd></div>
            <div class="datagrid-item"><dt class="datagrid-title">URI</dt><dd class="datagrid-content text-break" id="mUri">-</dd></div>
            <div class="datagrid-item"><dt class="datagrid-title">IP</dt><dd class="datagrid-content text-break" id="mIp">-</dd></div>
            <div class="datagrid-item"><dt class="datagrid-title">อุปกรณ์</dt><dd class="datagrid-content text-break" id="mDevBrowser">-</dd></div>
            <div class="datagrid-item"><dt class="datagrid-title">User-Agent</dt><dd class="datagrid-content text-break" id="mUa">-</dd></div>
            <div class="datagrid-item"><dt class="datagrid-title">รายละเอียดกิจกรรม</dt><dd class="datagrid-content text-break" id="mDetail">-</dd></div>
          </dl>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" id="btnUhModalFullscreen" aria-pressed="false">เต็มจอ</button>
          <button type="button" class="btn btn-primary px-5" data-bs-dismiss="modal">ปิดหน้าต่าง</button>
        </div>
      </div>
    </div>
  </div>

<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
