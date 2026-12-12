document.addEventListener('DOMContentLoaded', function () {
    initDateRange();

    let currentHosxpData = [];
    let activeFilter = 'all';

    function formatSex(sex) {
        if (sex === '1' || sex === 1 || sex === 'ชาย' || sex === 'M') {
            return '<span class="text-info fw-semibold"><i class="ti ti-gender-male fs-5 me-1" aria-hidden="true"></i>ชาย</span>';
        }
        if (sex === '2' || sex === 2 || sex === 'หญิง' || sex === 'F') {
            return '<span class="text-danger fw-semibold"><i class="ti ti-gender-female fs-5 me-1" aria-hidden="true"></i>หญิง</span>';
        }
        return sex ? escapeHtml(sex) : '-';
    }

    // null = ไม่ใช่งานที่ รพ. ส่งผลออก (CD4/VL) ไม่นับทั้งส่งแล้วและยังไม่ส่ง
    function apiSent(item) {
        return item.is_api_sent === null || item.is_api_sent === undefined ? null : Number(item.is_api_sent) === 1;
    }

    function renderApiSentBadge(item) {
        const sent = apiSent(item);
        if (sent === null) return '-';
        if (sent) {
            return '<span class="badge bg-success-lt"><i class="ti ti-check fs-5 me-1" aria-hidden="true"></i>ส่งแล้ว</span>';
        }
        return '<span class="badge bg-danger-lt"><i class="ti ti-x fs-5 me-1" aria-hidden="true"></i>ยังไม่ส่ง</span>';
    }

    function renderLabResultText(text) {
        let t = escapeHtml(String(text || '').trim());
        if (!t || t === '-' || t === 'null') {
            return '<span class="text-secondary">-</span>';
        }
        let lower = t.toLowerCase();
        if (lower.includes('neg') || lower.includes('non') || lower === 'negative') {
            return `<span class="badge bg-success-lt"><i class="ti ti-check fs-5 me-1" aria-hidden="true"></i>${t}</span>`;
        }
        if (lower.includes('pos') || lower.includes('react') || lower === 'positive') {
            return `<span class="badge bg-danger-lt"><i class="ti ti-x fs-5 me-1" aria-hidden="true"></i>${t}</span>`;
        }
        return `<span class="fw-bold">${t}</span>`;
    }

    function renderLabResultNumeric(val) {
        if (val === null || val === undefined || val === '') {
            return '<span class="text-secondary">-</span>';
        }
        let num = parseFloat(val);
        if (!isNaN(num)) {
            let isHigh = num >= 1.0;
            let color = isHigh ? 'text-danger' : 'text-success';
            return `<span class="fw-bold font-monospace ${color}">${escapeHtml(val)}</span>`;
        }
        return `<span class="fw-bold">${escapeHtml(val)}</span>`;
    }

    function renderReportStatusBadge(status) {
        let s = escapeHtml(String(status || '').trim());
        if (!s || s === '-' || s === 'null') {
            return '<span class="badge bg-warning-lt"><i class="ti ti-clock fs-5 me-1" aria-hidden="true"></i>รอรายงานผล</span>';
        }
        if (s.includes('รายงาน') || s.includes('เสร็จ') || s.includes('Complete') || s.includes('ตรวจแล้ว')) {
            return `<span class="badge bg-info-lt"><i class="ti ti-circle-check fs-5 me-1" aria-hidden="true"></i>${s}</span>`;
        }
        return `<span class="badge bg-warning-lt"><i class="ti ti-clock fs-5 me-1" aria-hidden="true"></i>${s}</span>`;
    }

    function renderTypeBadge(type) {
        let t = String(type || '').toUpperCase().trim();
        if (t === 'OPD') {
            return '<span class="badge bg-success-lt">OPD</span>';
        }
        if (t === 'IPD') {
            return '<span class="badge bg-primary-lt">IPD</span>';
        }
        return t ? `<span class="badge bg-success-lt">${escapeHtml(t)}</span>` : '-';
    }

    // สร้าง 1 แถวของตาราง (ข้อมูลจากเซิร์ฟเวอร์ต้อง escape ก่อนใส่ใน HTML)
    function buildRow(item) {
        return `<tr>
            <td class="text-center text-secondary fw-bold">${escapeHtml(item.row_number)}</td>
            <td class="text-center">${renderApiSentBadge(item)}</td>
            <td class="text-center">${formatThaiDate(item.order_date)}</td>
            <td class="text-center">${item.order_time ? escapeHtml(item.order_time.substring(0, 5)) + ' น.' : '-'}</td>
            <td class="text-center fw-bold text-primary">${hnHtml(item.hn)}</td>
            <td class="text-center">${patientIdHtml(item.cid)}</td>
            <td class="text-start fw-bold">${nameHtml(item.ptname)}</td>
            <td class="text-center">${item.age ? escapeHtml(item.age) + ' ปี' : '-'}</td>
            <td class="text-center">${formatSex(item.sex)}</td>
            <td class="text-center">${renderTypeBadge(item.type_opd_ipd)}</td>
            <td class="text-start">${item.lab_name ? `<span class="small text-body fw-semibold">${escapeHtml(item.lab_name)}</span>` : '-'}</td>
            <td class="text-center">${renderLabResultText(item.lab_result_text)}</td>
            <td class="text-center">${renderLabResultNumeric(item.lab_result_numeric)}</td>
            <td class="text-center">${renderReportStatusBadge(item.report_status)}</td>
        </tr>`;
    }

    // กรองข้อมูลตามการ์ด KPI ที่เลือกอยู่ (ใช้ทั้งตารางและไฟล์ CSV)
    function filterByCard(data) {
        return data.filter(item => {
            if (activeFilter === 'all') return true;
            let type = String(item.type_opd_ipd || '').toUpperCase().trim();
            if (activeFilter === 'opd') return type === 'OPD';
            if (activeFilter === 'ipd') return type === 'IPD';

            let status = String(item.report_status || '').trim();
            let isReported = status && (status.includes('รายงาน') || status.includes('เสร็จ') || status.includes('Complete') || status.includes('ตรวจแล้ว'));
            if (activeFilter === 'reported') return isReported;
            if (activeFilter === 'pending') return !isReported;

            if (activeFilter === 'api_sent') return apiSent(item) === true;
            if (activeFilter === 'api_pending') return apiSent(item) === false;

            return true;
        });
    }

    function updateKpiSummary(data) {
        let total = Array.isArray(data) ? data.length : 0;
        let opd = 0, ipd = 0, reported = 0, pending = 0;
        let apiSentCount = 0, apiPending = 0;

        if (Array.isArray(data)) {
            data.forEach(item => {
                let type = String(item.type_opd_ipd || '').toUpperCase().trim();
                if (type === 'OPD') opd++;
                else if (type === 'IPD') ipd++;

                let status = String(item.report_status || '').trim();
                if (status && (status.includes('รายงาน') || status.includes('เสร็จ') || status.includes('Complete') || status.includes('ตรวจแล้ว'))) {
                    reported++;
                } else {
                    pending++;
                }

                const sent = apiSent(item);
                if (sent === true) apiSentCount++;
                else if (sent === false) apiPending++;
            });
        }

        document.getElementById('kpiTotal').textContent = Number(total).toLocaleString('th-TH');
        document.getElementById('kpiOpd').textContent = Number(opd).toLocaleString('th-TH');
        document.getElementById('kpiIpd').textContent = Number(ipd).toLocaleString('th-TH');
        document.getElementById('kpiReported').textContent = Number(reported).toLocaleString('th-TH');
        document.getElementById('kpiPending').textContent = Number(pending).toLocaleString('th-TH');
        document.getElementById('kpiApiSent').textContent = Number(apiSentCount).toLocaleString('th-TH');
        document.getElementById('kpiApiPending').textContent = Number(apiPending).toLocaleString('th-TH');
    }

    function renderHosxpTable(data) {
        let filtered = Array.isArray(data) ? filterByCard(data) : [];
        document.querySelector('#hosxpLabTable tbody').innerHTML = filtered.length
            ? filtered.map(buildRow).join('')
            : tableMessage('#hosxpLabTable tbody');
        paginateRows('#hosxpLabTable tbody');
    }

    for (const input of document.querySelectorAll('input[name="tableFilter"]')) {
        input.addEventListener('change', function () {
            activeFilter = this.dataset.filter;
            renderHosxpTable(currentHosxpData);
        });
    }

    document.getElementById('searchBtn').addEventListener('click', function () {
        let startDate = document.getElementById('start_date').value;
        let endDate = document.getElementById('end_date').value;
        let labType = document.getElementById('lab_type').value;

        if (!startDate || !endDate) {
            uiAlert('กรุณาเลือกวันที่', 'โปรดระบุช่วงวันที่เริ่มต้นและวันที่สิ้นสุดให้ครบถ้วน', 'warning');
            return;
        }

        showSearchProgress('กำลังดึงข้อมูลคำสั่งตรวจจาก HOSxP XE...');

        postJson('api/hosxp_orders.php', { start_date: startDate, end_date: endDate, lab_type: labType }).then(function (res) {
                if (res && res.success && Array.isArray(res.data)) {
                    currentHosxpData = res.data;
                    activeFilter = 'all';
                    document.querySelector('input[data-filter="all"]').checked = true;

                    updateKpiSummary(currentHosxpData);
                    renderHosxpTable(currentHosxpData);

                    // uiAlert เปลี่ยนหน้าต่าง "กำลังโหลด" ที่เปิดอยู่เป็นข้อความแจ้งเตือนเลย ไม่ต้องปิดก่อน
                    if (currentHosxpData.length === 0) {
                        uiAlert('ไม่พบคำสั่งตรวจ', `ไม่พบรายการคำสั่งตรวจ LAB ในช่วงวันที่ ${formatThaiDate(startDate)} ถึง ${formatThaiDate(endDate)}`, 'info');
                    } else {
                        hideSearchProgress();
                    }
                } else {
                    currentHosxpData = [];
                    updateKpiSummary([]);
                    renderHosxpTable([]);
                    uiAlert('เกิดข้อผิดพลาด', escapeHtml(res?.error || 'ไม่สามารถดึงข้อมูลได้ โปรดลองใหม่อีกครั้ง'), 'error');
                }
            }).catch(function (err) {
                console.error('Fetch HOSxP Lab Error:', err);
                currentHosxpData = [];
                updateKpiSummary([]);
                renderHosxpTable([]);
                uiAlert('เกิดข้อผิดพลาด', escapeHtml(err.data?.error || 'ไม่สามารถเชื่อมต่อฐานข้อมูล HOSxP XE ได้ (' + err.message + ')'), 'error');
            });
    });

    document.getElementById('btnExportExcel').addEventListener('click', function () {
        if (!currentHosxpData || currentHosxpData.length === 0) {
            uiAlert('ไม่มีข้อมูลสำหรับส่งออก', 'กรุณากดค้นหาข้อมูลก่อนทำการส่งออกไฟล์', 'warning');
            return;
        }

        let exportData = filterByCard(currentHosxpData);

        if (exportData.length === 0) {
            uiAlert('ไม่มีข้อมูลในหมวดหมู่นี้', 'ไม่พบรายการที่ตรงกับตัวกรองที่เลือก', 'warning');
            return;
        }

        let csvRows = [[
            'ลำดับ', 'สถานะส่ง API', 'วันที่สั่งตรวจ', 'เวลาสั่งตรวจ', 'HN', 'เลขบัตรประชาชน', 'ชื่อ-สกุล ผู้ป่วย',
            'อายุ (ปี)', 'เพศ', 'ประเภทผู้ป่วย',
            'รายการตรวจ', 'ผลตรวจ (Text)', 'ผลตรวจ (COI)', 'สถานะรายงานผล', 'รหัสคำสั่งตรวจ'
        ]];
        exportData.forEach((item, index) => {
            let sexText = '-';
            if (item.sex === '1' || item.sex === 1 || item.sex === 'ชาย' || item.sex === 'M') sexText = 'ชาย';
            else if (item.sex === '2' || item.sex === 2 || item.sex === 'หญิง' || item.sex === 'F') sexText = 'หญิง';
            else if (item.sex) sexText = item.sex;

            let statusText = item.report_status ? item.report_status : 'รอรายงานผล';
            let apiSentText = { true: 'ส่งแล้ว', false: 'ยังไม่ส่ง', null: '-' }[apiSent(item)];

            csvRows.push([
                index + 1,
                apiSentText,
                item.order_date || '-',
                item.order_time ? item.order_time.substring(0, 5) + ' น.' : '-',
                item.hn || '-',
                item.cid || '-',
                item.ptname || '-',
                item.age ? Number(item.age) : '-',
                sexText,
                item.type_opd_ipd || '-',
                item.lab_name || '-',
                item.lab_result_text || '-',
                item.lab_result_numeric || '-',
                statusText,
                item.lab_order_number || '-'
            ]);
        });

        let startDate = document.getElementById('start_date').value || 'date';
        let endDate = document.getElementById('end_date').value || 'date';
        let filename = `ยอดตรวจ_LAB_HOSxP_XE_${startDate}_ถึง_${endDate}.csv`;

        downloadCsv(filename, csvRows);

        uiToast(`ดาวน์โหลดไฟล์ "${filename}" (${csvRows.length - 1} รายการ) เรียบร้อยแล้ว`, 'success');
    });
});
