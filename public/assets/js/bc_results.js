// ผล BC ใน NAPPLUS (api/results.php) รวมรายการเป็นแถวละใบ
document.addEventListener('DOMContentLoaded', function () {
    initDateRange();

    let currentBcResultData = [];
    let activeBcFilter = { type: 'all', lab: null, status: null };

    function updateBcKpiSummary(data) {
        let total = Array.isArray(data) ? data.length : 0;
        let sent = 0, pending = 0;
        let stats = {
            wbc:  { normal: 0, abnormal: 0, none: 0 },
            hb:   { normal: 0, abnormal: 0, none: 0 },
            cr:   { normal: 0, abnormal: 0, none: 0 },
            chol: { normal: 0, abnormal: 0, none: 0 },
            fbs:  { normal: 0, abnormal: 0, none: 0 },
            tg:   { normal: 0, abnormal: 0, none: 0 },
            sgtp: { normal: 0, abnormal: 0, none: 0 }
        };

        if (Array.isArray(data)) {
            data.forEach(item => {
                let hasAnyResult = (item.WBC && item.WBC !== '-' && item.WBC !== 'null') ||
                                   (item.Hb && item.Hb !== '-' && item.Hb !== 'null') ||
                                   (item.Cr && item.Cr !== '-' && item.Cr !== 'null') ||
                                   (item.Chol && item.Chol !== '-' && item.Chol !== 'null') ||
                                   (item.FBS && item.FBS !== '-' && item.FBS !== 'null') ||
                                   (item.TG && item.TG !== '-' && item.TG !== 'null') ||
                                   (item.SGTP_ALT && item.SGTP_ALT !== '-' && item.SGTP_ALT !== 'null');
                if (hasAnyResult || (item.RESULT_DATE && item.RESULT_DATE !== '-')) {
                    sent++;
                } else {
                    pending++;
                }

                stats.wbc[getBcResultCategory('wbc', item.WBC)]++;
                stats.hb[getBcResultCategory('hb', item.Hb)]++;
                stats.cr[getBcResultCategory('cr', item.Cr)]++;
                stats.chol[getBcResultCategory('chol', item.Chol)]++;
                stats.fbs[getBcResultCategory('fbs', item.FBS)]++;
                stats.tg[getBcResultCategory('tg', item.TG)]++;
                stats.sgtp[getBcResultCategory('sgtp', item.SGTP_ALT)]++;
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
            let hasAnyResult = (item.WBC && item.WBC !== '-' && item.WBC !== 'null') ||
                               (item.Hb && item.Hb !== '-' && item.Hb !== 'null') ||
                               (item.Cr && item.Cr !== '-' && item.Cr !== 'null') ||
                               (item.Chol && item.Chol !== '-' && item.Chol !== 'null') ||
                               (item.FBS && item.FBS !== '-' && item.FBS !== 'null') ||
                               (item.TG && item.TG !== '-' && item.TG !== 'null') ||
                               (item.SGTP_ALT && item.SGTP_ALT !== '-' && item.SGTP_ALT !== 'null');
            let isSent = hasAnyResult || (item.RESULT_DATE && item.RESULT_DATE !== '-');

            if (activeBcFilter.type === 'sent') return isSent;
            if (activeBcFilter.type === 'pending') return !isSent;

            if (activeBcFilter.type === 'lab') {
                let labVal = '-';
                if (activeBcFilter.lab === 'wbc') labVal = item.WBC;
                else if (activeBcFilter.lab === 'hb') labVal = item.Hb;
                else if (activeBcFilter.lab === 'cr') labVal = item.Cr;
                else if (activeBcFilter.lab === 'chol') labVal = item.Chol;
                else if (activeBcFilter.lab === 'fbs') labVal = item.FBS;
                else if (activeBcFilter.lab === 'tg') labVal = item.TG;
                else if (activeBcFilter.lab === 'sgtp') labVal = item.SGTP_ALT;

                let cat = getBcResultCategory(activeBcFilter.lab, labVal);
                return cat === activeBcFilter.status;
            }
            return true;
        });

        let rows = filtered.map(item => `<tr>
            <td>${hnHtml(item.HN === '-' ? '' : item.HN)}</td>
            <td>${escapeHtml(item.LAB_REQUEST_ID)}</td>
            <td>${escapeHtml(item.REQUEST_DATE)}</td>
            <td>${escapeHtml(item.RESULT_DATE)}${dateFlagBadge(item.DATE_FLAG)}</td>
            <td>${escapeHtml([...item.labCodes].join(', ') || '-')}</td>
            <td>${escapeHtml([...item.labNames].join(', ') || '-')}</td>
            <td>${item.notDetected ? `<span class="badge bg-danger-lt">ตรวจไม่ได้ ${item.notDetected} รายการ</span>` : '<span class="badge bg-success-lt">ตรวจได้</span>'}</td>
            <td>${renderBcResultBadge('wbc', item.WBC)}</td>
            <td>${renderBcResultBadge('hb', item.Hb)}</td>
            <td>${renderBcResultBadge('cr', item.Cr)}</td>
            <td>${renderBcResultBadge('chol', item.Chol)}</td>
            <td>${renderBcResultBadge('fbs', item.FBS)}</td>
            <td>${renderBcResultBadge('tg', item.TG)}</td>
            <td>${renderBcResultBadge('sgtp', item.SGTP_ALT)}</td>
            <td>${item.count < 7 ? `<span class="text-orange">${item.count}/7</span>` : '7/7'}</td>
            <td>${escapeHtml([...item.remarks].join(', ') || '-')}</td>
            <td>${escapeHtml([...item.errors].join(', ') || '-')}</td>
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

    document.getElementById('searchBtn').addEventListener('click', function () {
        let startDate = document.getElementById('start_date').value;
        let endDate = document.getElementById('end_date').value;

        if (!startDate || !endDate) {
            uiAlert('แจ้งเตือน', 'กรุณาเลือกวันที่ระบุช่วงการค้นหา', 'warning');
            return;
        }

        showSearchProgress('กำลังค้นหาผลตรวจ Blood Chemistry...');

        postJson('api/results.php', { start_date: startDate, end_date: endDate, lab_type: '204' }).then(function (data) {
                if (data.RESULT === "1" && Array.isArray(data.LAB_RESULT) && data.LAB_RESULT.length > 0) {
                    let groupedData = {};

                    data.LAB_RESULT.forEach(function(labItem) {
                        let id = labItem.LAB_REQUEST_ID || 'unknown';
                        if (!groupedData[id]) {
                            groupedData[id] = {
                                LAB_REQUEST_ID: id,
                                HN: labItem.HN || '-',
                                REQUEST_DATE: formatThaiDate(napToIso(labItem.REQUEST_DATE)),
                                RESULT_DATE: formatThaiDate(napToIso(labItem.RESULT_DATE)),
                                DATE_FLAG: labItem.DATE_FLAG || '',
                                WBC: '-', Hb: '-', Cr: '-', Chol: '-', FBS: '-', TG: '-', SGTP_ALT: '-',
                                labCodes: new Set(), labNames: new Set(), notDetected: 0, remarks: new Set(), errors: new Set(), count: 0
                            };
                        }
                        // ช่องอื่นของ API มาทีละรายการ รวมเป็นของใบ
                        const g = groupedData[id];
                        g.count++;
                        if (labItem.HCODE_LAB) g.labCodes.add(labItem.HCODE_LAB);
                        if (labItem.HCODE_LAB_OTHER) g.labNames.add(labItem.HCODE_LAB_OTHER);
                        if (labItem.IS_DETECTED && labItem.IS_DETECTED !== 'ตรวจได้') g.notDetected++;
                        if (labItem.REMARK_NODETECTED && labItem.REMARK_NODETECTED !== '-') g.remarks.add(labItem.REMARK_NODETECTED);
                        if (labItem.ERROR_MESSAGE) g.errors.add(labItem.ERROR_MESSAGE);

                        let val = '-';
                        if (labItem.TEST_RESULT) {
                            val = labItem.TEST_RESULT.result2 || labItem.TEST_RESULT.result1 || '-';
                        }

                        // NAP ส่งชื่อรายการแบบมีจุดท้าย เช่น 'Cr.', 'Chol.' จึงตัดจุดออกก่อนเทียบ
                        let itemName = (labItem.LAB_ITEM || '').trim().toUpperCase().replace(/\.$/, '');
                        if (itemName.includes('WBC') || itemName.includes('WHITE BLOOD')) {
                            groupedData[id].WBC = val;
                        } else if (itemName.includes('HB') || itemName.includes('HEMOGLOBIN') || itemName.includes('HGB')) {
                            groupedData[id].Hb = val;
                        } else if (itemName.includes('CREATININE') || itemName === 'CR' || itemName.startsWith('CR ') || itemName.endsWith(' CR')) {
                            groupedData[id].Cr = val;
                        } else if (itemName.includes('CHOLESTEROL') || itemName.includes('CHOL')) {
                            groupedData[id].Chol = val;
                        } else if (itemName.includes('FBS') || itemName.includes('FASTING BLOOD SUGAR') || itemName.includes('GLUCOSE')) {
                            groupedData[id].FBS = val;
                        } else if (itemName.includes('TRIGLYCERIDE') || itemName === 'TG' || itemName.startsWith('TG ') || itemName.endsWith(' TG')) {
                            groupedData[id].TG = val;
                        } else if (itemName.includes('ALT') || itemName.includes('SGPT') || itemName.includes('ALANINE')) {
                            groupedData[id].SGTP_ALT = val;
                        }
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
                uiAlert('Error', 'เกิดข้อผิดพลาดในการดึงข้อมูลจาก Server', 'error');
            });
    });
});
