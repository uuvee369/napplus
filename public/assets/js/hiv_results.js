// ผล Anti-HIV ใน NAPPLUS (api/results.php)
document.addEventListener('DOMContentLoaded', function () {
    initDateRange('thisMonth');

    let currentHivResultData = [];
    let activeResultFilter = 'all';
    const HIV_RESULT_CODES = { '1': 'Positive', '2': 'Negative', '3': 'Inconclusive' };

    function updateKpiSummary(data) {
        let total = Array.isArray(data) ? data.length : 0;
        let neg = 0, pos = 0, inc = 0;
        if (Array.isArray(data)) {
            data.forEach(item => {
                let cat = getHivResultCategory(item.TEST_RESULT);
                if (cat === 'negative') neg++;
                else if (cat === 'positive') pos++;
                else if (cat === 'inconclusive') inc++;
            });
        }
        document.getElementById('kpiTotal').textContent = Number(total).toLocaleString('th-TH');
        document.getElementById('kpiNegative').textContent = Number(neg).toLocaleString('th-TH');
        document.getElementById('kpiPositive').textContent = Number(pos).toLocaleString('th-TH');
        document.getElementById('kpiInconclusive').textContent = Number(inc).toLocaleString('th-TH');
        document.getElementById('kpiDateIssue').textContent = data.filter(item => item.DATE_FLAG).length.toLocaleString('th-TH');
    }

    // ผลการพิจารณา (IS_DETECTED): NAP ตอบเป็นคำไทย บางระบบเป็นรหัส 1/2/3 ตามคู่มือ
    function detectedBadge(value) {
        const v = { '1': 'ตรวจได้', '2': 'ตรวจไม่ได้' }[value] || value;
        if (!v || v === '-') return '-';
        return `<span class="badge ${v === 'ตรวจได้' ? 'bg-success-lt' : 'bg-danger-lt'}">${escapeHtml(v)}</span>`;
    }

    function renderAntihivTable(data) {
        if (!Array.isArray(data)) data = [];

        let filtered = data.filter(item => {
            if (activeResultFilter === 'all') return true;
            if (activeResultFilter === 'date') return item.DATE_FLAG !== '';
            let cat = getHivResultCategory(item.TEST_RESULT);
            return cat === activeResultFilter;
        });

        let rows = filtered.map(item => `<tr>
            <td>${hnHtml(item.HN === '-' ? '' : item.HN)}</td>
            <td>${patientIdHtml(item.PATIENT_ID)}</td>
            <td>${renderHivResultBadge(item.TEST_RESULT)}</td>
            <td>${escapeHtml(item.REQUEST_DATE)}</td>
            <td>${escapeHtml(item.RESULT_DATE)}${dateFlagBadge(item.DATE_FLAG, item.REQUEST_DATE, item.RESULT_DATE)}</td>
            <td>${escapeHtml(item.LAB_REQUEST_ID)}${approvalBadge(item)}</td>
            <td>${detectedBadge(item.IS_DETECTED)}</td>
            <td>${escapeHtml(item.REMARK_NODETECTED)}</td>
            <td>${escapeHtml(item.PATIENT_RIGHT || '-')}</td>
        </tr>`).join('');

        document.querySelector('#labTable tbody').innerHTML = rows || tableMessage('#labTable tbody');
        paginateRows('#labTable tbody');
    }

    renderAntihivTable([]);

    for (const input of document.querySelectorAll('input[name="tableFilter"]')) {
        input.addEventListener('change', function () {
            activeResultFilter = this.dataset.filter;
            renderAntihivTable(currentHivResultData);
        });
    }

    const resetSearch = watchSearch(() => {
        currentHivResultData = [];
        updateKpiSummary([]);
        renderAntihivTable([]);
    });

    document.getElementById('searchBtn').addEventListener('click', function () {
        const isCurrent = resetSearch();
        const startDate = document.getElementById('start_date').value;
        const endDate = document.getElementById('end_date').value;

        if(!startDate || !endDate) {
            uiAlert('คำเตือน', 'กรุณาเลือกช่วงวันที่ให้ครบถ้วน', 'warning');
            return;
        }

        showSearchProgress('กำลังค้นหาผลตรวจ Anti-HIV...');

        postJson('api/results.php', { start_date: startDate, end_date: endDate, lab_type: '101' }).then(function (data) {
            if (!isCurrent()) return;
                if (data.RESULT === "1" && Array.isArray(data.LAB_RESULT)) {
                    currentHivResultData = data.LAB_RESULT.map(item => {
                        let resValue = '-';
                        if(item.TEST_RESULT) {
                            // บางใบ NAP ส่งมาแค่รหัส result1 ช่องคำ result2 ว่าง: แปลงรหัสเป็นคำ (ดู docs/nap-flow.md)
                            resValue = item.TEST_RESULT.result2 || HIV_RESULT_CODES[item.TEST_RESULT.result1] || item.TEST_RESULT.result1 || '-';
                        }

                        return {
                            LAB_REQUEST_ID: item.LAB_REQUEST_ID || '-',
                            REQUEST_DATE: formatThaiDate(napToIso(item.REQUEST_DATE)),
                            RESULT_DATE: formatThaiDate(napToIso(item.RESULT_DATE)),
                            DATE_FLAG: item.DATE_FLAG || '',
                            PATIENT_RIGHT: item.PATIENT_RIGHT ?? '',
                            REQUEST_APPROVED_STATUS: item.REQUEST_APPROVED_STATUS ?? '',
                            REQUEST_APPROVED_REMARK: item.REQUEST_APPROVED_REMARK ?? '',
                            HN: item.HN || '-',
                            PATIENT_ID: item.PATIENT_ID || '',
                            IS_DETECTED: String(item.IS_DETECTED ?? '').trim(),
                            REMARK_NODETECTED: String(item.REMARK_NODETECTED ?? '').trim() || '-',
                            TEST_RESULT: resValue
                        };
                    });

                    activeResultFilter = 'all';
                    document.querySelector('input[data-filter="all"]').checked = true;

                    updateKpiSummary(currentHivResultData);
                    renderAntihivTable(currentHivResultData);
                    hideSearchProgress();
                } else {
                    currentHivResultData = [];
                    updateKpiSummary([]);
                    renderAntihivTable([]);
                    // uiAlert เปลี่ยนเนื้อหาหน้าต่าง "กำลังค้นหา" ที่เปิดอยู่เป็นข้อความแจ้ง
                    uiAlert('ไม่พบข้อมูล', 'ไม่พบผลตรวจในช่วงเวลาที่เลือก', 'info');
                }
            }).catch(function (err) {
                if (!isCurrent()) return;
                uiAlert('เกิดข้อผิดพลาด', 'ไม่สามารถเชื่อมต่อ API ได้', 'error');
            });
    });
});
