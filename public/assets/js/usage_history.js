  document.addEventListener('DOMContentLoaded', function () {
    let rawLogs = [];
    let currentFilter = 'all';
    let isShowingAll = false;

    if (typeof initDateRange === 'function') {
      initDateRange();
    }

    // วันเวลาไทยบรรทัดเดียว (สำหรับตาราง) — วันที่ใช้ formatThaiDate จาก link.html
    function renderThaiDateTable(dateStr) {
      if (!dateStr) return '<span class="text-secondary">-</span>';
      const [datePart = '', timePart = ''] = dateStr.trim().split(/[\sT]+/);
      if (datePart.split('-').length !== 3) return `<span>${escapeHtml(dateStr)}</span>`;
      const timeShort = timePart ? timePart.substring(0, 5) + ' น.' : '';
      return `${formatThaiDate(datePart)} <span class="text-secondary">${timeShort}</span>`;
    }

    function renderActivityBadge(type) {
      switch (type) {
        case 'LOGIN_SUCCESS':
          return `<span class="badge bg-primary-lt"><i class="ti ti-login fs-5 me-1" aria-hidden="true"></i>เข้าสู่ระบบ</span>`;
        case 'LOGIN_FAIL':
          return `<span class="badge bg-danger-lt"><i class="ti ti-alert-triangle fs-5 me-1" aria-hidden="true"></i>ล็อกอินผิด</span>`;
        case 'LOGIN_BLOCKED':
          return `<span class="badge bg-danger text-danger-fg"><i class="ti ti-lock fs-5 me-1" aria-hidden="true"></i>ถูกระงับชั่วคราว</span>`;
        case 'API_ACTION':
          return `<span class="badge bg-info-lt"><i class="ti ti-send fs-5 me-1" aria-hidden="true"></i>ส่งแล็บ/API</span>`;
        case 'CLEAR_LOGS':
          return `<span class="badge bg-danger-lt"><i class="ti ti-trash fs-5 me-1" aria-hidden="true"></i>ล้างข้อมูล Log</span>`;
        default:
          return `<span class="badge bg-secondary-lt"><i class="ti ti-map-pin fs-5 me-1" aria-hidden="true"></i>${escapeHtml(type)}</span>`;
      }
    }

    function renderStatusBadge(status) {
      if (status === 'SUCCESS' || status === 'OK') {
        return `<span class="badge bg-success-lt"><i class="ti ti-circle-check fs-5 me-1" aria-hidden="true"></i>สำเร็จ</span>`;
      } else if (status === 'BLOCKED') {
        return `<span class="badge bg-danger-lt"><i class="ti ti-lock fs-5 me-1" aria-hidden="true"></i>ถูกระงับ</span>`;
      } else {
        return `<span class="badge bg-danger-lt"><i class="ti ti-circle-x fs-5 me-1" aria-hidden="true"></i>ผิดพลาด</span>`;
      }
    }

    // Helper แสดงข้อมูลผู้ใช้งาน (ชื่อ (user) บรรทัดบน, ตำแหน่ง บรรทัดล่าง, ไม่มีไอคอน Avatar)
    function renderUserColumn(userId, userName, positionName) {
      // ข้อมูลจากฐานข้อมูล (เช่น username ที่พิมพ์ผิดตอนล็อกอิน) ต้อง escape ก่อนใส่ใน HTML
      const uId = escapeHtml((userId || '').trim());
      const uName = escapeHtml((userName || userId || 'ผู้ใช้งานระบบ').trim());
      const pos = escapeHtml((positionName || 'เจ้าหน้าที่').trim());

      let topText = '';
      if (uId && uName && uName.toLowerCase() !== uId.toLowerCase()) {
        topText = `<span class="fw-bold text-body-emphasis">${uName}</span> <span class="text-secondary small font-monospace">(${uId})</span>`;
      } else {
        topText = `<span class="fw-bold text-body-emphasis">${uName || uId || 'ผู้ใช้งานระบบ'}</span>`;
      }

      return `${topText} <span class="text-secondary small">· ${pos}</span>`;
    }

    function fetchUsageLogs(overrideAll) {
      if (overrideAll === true) {
        isShowingAll = true;
      } else if (overrideAll === false) {
        isShowingAll = false;
      }

      const params = { action: 'get_list' };
      if (!isShowingAll) {
        const sDate = document.getElementById('start_date').value;
        const eDate = document.getElementById('end_date').value;
        if (sDate) params.start_date = sDate;
        if (eDate) params.end_date = eDate;
      }

      document.getElementById('uhTableBody').innerHTML = tableMessage('#uhTableBody', 'กำลังโหลดข้อมูลประวัติการใช้งาน...', 'loading');

      getJson('api/usage_logs.php', params).then(function (res) {
        if (res.success) {
          rawLogs = res.data || [];
          updateSummaryCards(res.summary || {});
          renderTable();
        } else {
          document.getElementById('uhTableBody').innerHTML = tableMessage('#uhTableBody', res.error || 'เกิดข้อผิดพลาดในการโหลดข้อมูล', 'alert-triangle', 'danger');
        }
      }).catch(function (err) {
        document.getElementById('uhTableBody').innerHTML = err.data?.error
          ? tableMessage('#uhTableBody', err.data.error, 'alert-triangle', 'danger')
          : tableMessage('#uhTableBody', 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้', 'circle-x', 'danger');
      });
    }

    function updateSummaryCards(s) {
      document.getElementById('kpiTotal').textContent = Number(s.total || 0).toLocaleString('th-TH');
      document.getElementById('kpiLoginSuccess').textContent = Number(s.login_success || 0).toLocaleString('th-TH');
      document.getElementById('kpiLoginFail').textContent = Number(s.login_fail || 0).toLocaleString('th-TH');
      document.getElementById('kpiApiAction').textContent = Number(s.api_actions || 0).toLocaleString('th-TH');
    }

    function renderTable() {
      let filtered = rawLogs;
      if (currentFilter !== 'all') {
        if (currentFilter === 'LOGIN_FAIL_ALL') {
          filtered = rawLogs.filter(r => r.activity_type === 'LOGIN_FAIL' || r.activity_type === 'LOGIN_BLOCKED');
        } else if (currentFilter === 'API_ACTION') {
          filtered = rawLogs.filter(r => r.activity_type === 'API_ACTION' || r.activity_type === 'CLEAR_LOGS');
        } else {
          filtered = rawLogs.filter(r => r.activity_type === currentFilter);
        }
      }

      // ช่องค้นหา: เก็บเฉพาะรายการที่มีคำค้นอยู่ในข้อมูลช่องใดช่องหนึ่ง
      const q = document.getElementById('uhSearchInput').value.trim().toLowerCase();
      if (q) {
        filtered = filtered.filter(r => Object.values(r).join(' ').toLowerCase().includes(q));
      }

      if (filtered.length === 0) {
        document.getElementById('uhTableBody').innerHTML = tableMessage('#uhTableBody', 'ไม่พบข้อมูลประวัติการใช้งานตามเงื่อนไขที่เลือก');
        paginateRows('#uhTableBody');
        return;
      }

      let rowsHtml = '';
      filtered.forEach((item, idx) => {
        const ip = escapeHtml(item.ip_address || '127.0.0.1');
        const browser = escapeHtml(item.browser_name || 'Browser');
        const device = escapeHtml(item.device_type || 'Desktop');
        const pageTitle = escapeHtml(item.page_title || item.page_name || '-');
        const pageName = escapeHtml(item.page_name || '');

        rowsHtml += `
          <tr>
            <td class="text-center font-monospace fw-semibold text-secondary small">${idx + 1}</td>
            <td class="text-center">${renderThaiDateTable(item.created_at)}</td>
            <td>${renderUserColumn(item.user_id, item.user_name, item.position_name)}</td>
            <td class="text-center">${renderActivityBadge(item.activity_type)}</td>
            <td>
              <span class="fw-semibold text-body-emphasis">${pageTitle}</span> <span class="text-secondary font-monospace small">${pageName}</span>
            </td>
            <td class="text-center">
              <span class="badge bg-secondary-lt font-monospace">${ip}</span>
            </td>
            <td class="text-center">
              <span class="fw-semibold text-body-emphasis">${browser}</span> <span class="text-secondary small">${device}</span>
            </td>
            <td class="text-center">${renderStatusBadge(item.status)}</td>
            <td class="text-center">
              <button type="button" class="btn btn-sm btn-outline-primary btn-detail" data-bs-toggle="modal" data-bs-target="#uhModal" data-id="${escapeHtml(item.id)}">
                <i class="ti ti-search fs-4 me-1" aria-hidden="true"></i>ดู
              </button>
            </td>
          </tr>
        `;
      });

      document.getElementById('uhTableBody').innerHTML = rowsHtml;
      paginateRows('#uhTableBody');
    }

    document.getElementById('uhSearchInput').addEventListener('input', renderTable);

    for (const input of document.querySelectorAll('input[name="logFilter"]')) {
      input.addEventListener('change', function () {
        currentFilter = this.dataset.logFilter;
        renderTable();
      });
    }

    document.getElementById('btnSearchDate').addEventListener('click', function () {
      fetchUsageLogs(false);
    });

    document.getElementById('btnShowAllDates').addEventListener('click', function () {
      fetchUsageLogs(true);
    });

    for (const id of ['start_date', 'end_date']) {
      document.getElementById(id).addEventListener('change', () => fetchUsageLogs(false));
    }

    document.getElementById('btnRefreshLogs').addEventListener('click', function () {
      const btn = this;
      btn.disabled = true;
      btn.innerHTML = '<i class="ti ti-refresh fs-4 me-1" aria-hidden="true"></i>กำลังโหลด...';
      fetchUsageLogs(false);
      setTimeout(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="ti ti-refresh fs-4 me-1" aria-hidden="true"></i>รีเฟรชข้อมูล';
      }, 600);
    });

    document.getElementById('uhTableBody').addEventListener('click', async function (e) {
      const button = e.target.closest('.btn-detail');
      if (!button) return;
      const logId = button.dataset.id;
      const item = rawLogs.find(r => String(r.id) === String(logId));
      if (!item) return;

      document.getElementById('mDateThai').textContent = formatThaiDate(item.created_at, true);
      document.getElementById('mStatusBadge').innerHTML = renderStatusBadge(item.status);
      
      const uId = item.user_id || '-';
      const uName = item.user_name || uId;
      document.getElementById('mUser').textContent = `${uName} (${uId})`;
      document.getElementById('mPos').textContent = item.position_name || 'เจ้าหน้าที่';
      
      document.getElementById('mActType').textContent = item.activity_type || '-';
      document.getElementById('mPageTitle').textContent = item.page_title || item.page_name || '-';
      document.getElementById('mUri').textContent = item.request_uri || '-';
      
      document.getElementById('mIp').textContent = item.ip_address || '127.0.0.1';
      document.getElementById('mDevBrowser').textContent = `${item.device_type || 'Desktop'} / ${item.browser_name || 'Browser'}`;
      document.getElementById('mUa').textContent = item.user_agent || '-';
      const detail = document.getElementById('mDetail');
      detail.dataset.logId = logId;
      detail.textContent = item.action_detail || '-';
      if (item.audit_id) {
        try {
          const res = await getJson('api/usage_logs.php', { action: 'detail', id: item.audit_id });
          if (detail.dataset.logId === logId) detail.textContent = res.detail || '-';
        } catch {
          if (detail.dataset.logId === logId) detail.textContent = 'อ่านรายละเอียดไม่ได้';
        }
      }

    });

    document.getElementById('btnUhModalFullscreen').addEventListener('click', function () {
      const full = document.querySelector('#uhModal .modal-dialog').classList.toggle('modal-fullscreen');
      this.setAttribute('aria-pressed', String(full));
    });

    fetchUsageLogs();
  });
