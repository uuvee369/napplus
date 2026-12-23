// ผล BC ใน NAPPLUS (api/results.php) รวมรายการเป็นแถวละใบ
document.addEventListener('DOMContentLoaded', function () {
    initDateRange('thisMonth');

    const ITEM_KEYS = Object.keys(window.PAGE.bcItems);
    let currentBcResultData = [];
    let activeBcFilter = { type: 'all', lab: null, status: null };

    function updateBcKpiSummary(data) {
        let total = Array.isArray(data) ? data.length : 0;
        let sent = 0, pending = 0;
        const stats = Object.fromEntries(ITEM_KEYS.map(key => [key, { normal: 0, abnormal: 0, none: 0 }]));

        if (Array.isArray(data)) {
            data.forEach(item => {
                const hasAnyResult = ITEM_KEYS.some(k => item[k] && !['-', 'null'].includes(item[k]));
                if (hasAnyResult || (item.RESULT_DATE && item.RESULT_DATE !== '-')) {
                    sent++;
                } else {
                    pending++;
                }

                for (const key of ITEM_KEYS) stats[key][getBcResultCategory(key, item[key])]++;
            });
        }

        document.getElementById('kpiTotal').textContent = Number(total).toLocaleString('th-TH');
        document.getElementById('kpiSent').textContent = Number(sent).toLocaleString('th-TH');
        document.getElementById('kpiPending').textContent = Number(pending).toLocaleString('th-TH');
        document.getElementById('kpiDateIssue').textContent = data.filter(item => item.DATE_FLAG).length.toLocaleString('th-TH');

        Object.keys(stats).forEach(lab => {
            document.getElementById(`kpi_${lab}_normal`).textContent = Number(stats[lab].normal).toLocaleString('th-TH');
            document.getElementById(`kpi_${lab}_abnormal`).textContent = Number(stats[lab].abnormal).toLocaleString('th-TH');
            document.getElementById(`kpi_${lab}_none`).textContent = Number(stats[lab].none).toLocaleString('th-TH');
        });
    }

    function renderBcTable(data) {
        if (!Array.isArray(data)) data = [];

        let filtered = data.filter(item => {
            if (activeBcFilter.type === 'all') return true;
            if (activeBcFilter.type === 'date') return item.DATE_FLAG !== '';
            const hasAnyResult = ITEM_KEYS.some(k => item[k] && !['-', 'null'].includes(item[k]));
            let isSent = hasAnyResult || (item.RESULT_DATE && item.RESULT_DATE !== '-');

            if (activeBcFilter.type === 'sent') return isSent;
            if (activeBcFilter.type === 'pending') return !isSent;

            if (activeBcFilter.type === 'lab') {
                const labVal = item[activeBcFilter.lab];
                let cat = getBcResultCategory(activeBcFilter.lab, labVal);
                return cat === activeBcFilter.status;
            }
            return true;
        });

        let rows = filtered.map(item => `<tr>
            <td>${hnHtml(item.HN === '-' ? '' : item.HN)}</td>
            <td>${escapeHtml(item.LAB_REQUEST_ID)}${approvalBadge(item)}</td>
            ${ITEM_KEYS.map(key => `<td>${renderBcResultBadge(key, item[key])}</td>`).join('')}
            <td>${escapeHtml(item.REQUEST_DATE)}</td>
            <td>${escapeHtml(item.RESULT_DATE)}${dateFlagBadge(item.DATE_FLAG, item.REQUEST_DATE, item.RESULT_DATE)}</td>
            <td>${bcDetectedBadge(item.notDetected)}</td>
            <td>${escapeHtml([...item.remarks].join(', ') || '-')}</td>
            <td>${escapeHtml(item.PATIENT_RIGHT || '-')}</td>
        </tr>`).join('');

        document.querySelector('#labTable tbody').innerHTML = rows || tableMessage('#labTable tbody');
        paginateRows('#labTable tbody');
    }

    renderBcTable([]);

    // ตัวกรองตาราง: ปุ่มสถานะด้านบนและช่องในตารางสรุป อยู่ในกลุ่ม radio เดียวกัน (Tabler form-selectgroup)
    document.addEventListener('change', function (e) {
        const input = e.target;
        if (!input.matches('input[name="tableFilter"]')) return;
        activeBcFilter = input.dataset.lab
            ? { type: 'lab', lab: input.dataset.lab, status: input.dataset.status }
            : { type: input.dataset.filterType, lab: null, status: null };
        renderBcTable(currentBcResultData);
    });

    const resetSearch = watchSearch(() => {
        currentBcResultData = [];
        updateBcKpiSummary([]);
        renderBcTable([]);
    });

    document.getElementById('searchBtn').addEventListener('click', function () {
        const isCurrent = resetSearch();
        let startDate = document.getElementById('start_date').value;
        let endDate = document.getElementById('end_date').value;

        if (!startDate || !endDate) {
            uiAlert('แจ้งเตือน', 'กรุณาเลือกวันที่ระบุช่วงการค้นหา', 'warning');
            return;
        }

        showSearchProgress('กำลังค้นหาผลตรวจ Blood Chemistry...');

        postJson('api/results.php', { start_date: startDate, end_date: endDate, lab_type: '204' }).then(function (data) {
            if (!isCurrent()) return;
                if (data.RESULT === "1" && Array.isArray(data.LAB_RESULT) && data.LAB_RESULT.length > 0) {
                    const groupedData = Object.create(null);

                    data.LAB_RESULT.forEach(function(labItem) {
                        let id = labItem.LAB_REQUEST_ID || 'unknown';
                        if (!groupedData[id]) {
                            groupedData[id] = {
                                LAB_REQUEST_ID: id,
                                HN: labItem.HN || '-',
                                REQUEST_DATE: formatThaiDate(napToIso(labItem.REQUEST_DATE)),
                                RESULT_DATE: formatThaiDate(napToIso(labItem.RESULT_DATE)),
                                DATE_FLAG: labItem.DATE_FLAG || '',
                                PATIENT_RIGHT: labItem.PATIENT_RIGHT ?? '',
                                REQUEST_APPROVED_STATUS: labItem.REQUEST_APPROVED_STATUS ?? '',
                                REQUEST_APPROVED_REMARK: labItem.REQUEST_APPROVED_REMARK ?? '',
                                ...Object.fromEntries(ITEM_KEYS.map(k => [k, '-'])),
                                notDetected: 0, remarks: new Set()
                            };
                        }
                        // ช่องอื่นของ API มาทีละรายการ รวมเป็นของใบ
                        const g = groupedData[id];
                        if (labItem.IS_DETECTED && labItem.IS_DETECTED !== 'ตรวจได้') g.notDetected++;
                        if (labItem.REMARK_NODETECTED && labItem.REMARK_NODETECTED !== '-') g.remarks.add(labItem.REMARK_NODETECTED);

                        let val = '-';
                        if (labItem.TEST_RESULT) {
                            val = labItem.TEST_RESULT.result2 || labItem.TEST_RESULT.result1 || '-';
                        }

                        if (ITEM_KEYS.includes(labItem.BC_KEY)) g[labItem.BC_KEY] = val;
                    });

                    currentBcResultData = Object.values(groupedData);
                    activeBcFilter = { type: 'all', lab: null, status: null };
                    document.querySelector('input[data-filter-type="all"]').checked = true;

                    updateBcKpiSummary(currentBcResultData);
                    renderBcTable(currentBcResultData);
                    hideSearchProgress();
                } else {
                    currentBcResultData = [];
                    updateBcKpiSummary([]);
                    renderBcTable([]);
                    // uiAlert เปลี่ยนเนื้อหาหน้าต่าง "กำลังค้นหา" ที่เปิดอยู่เป็นข้อความแจ้ง
                    let msg = (data.RESULT_MESSAGE || data.MESSAGE || 'ไม่มีรายการผล Lab ในช่วงที่เลือก');
                    uiAlert('ไม่พบข้อมูล', escapeHtml(msg), 'info');
                }
            }).catch(function () {
                if (!isCurrent()) return;
                uiAlert('Error', 'เกิดข้อผิดพลาดในการดึงข้อมูลจาก Server', 'error');
            });
    });
});
