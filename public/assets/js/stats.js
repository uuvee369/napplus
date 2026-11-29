document.addEventListener('DOMContentLoaded', function () {
    let rawDataList = [];
    let rawLabItemsSummary = [];
    let activeFilter = 'all-total'; // <all|hiv|pcr|bc>-<total|sent|pending> หรือ item-<รหัสแล็บ>

    let chartTimelineInstance = null;
    let chartCategoryBarInstance = null;

    function chartPalette() {
        const style = getComputedStyle(document.body);
        const rgb = name => 'rgb(' + style.getPropertyValue('--tblr-' + name + '-rgb').trim() + ')';
        return {
            primary: rgb('primary'), info: rgb('info'), success: rgb('success'),
            warning: rgb('warning'), danger: rgb('danger'), white: rgb('white'),
            headingColor: rgb('body-color'), textMuted: rgb('secondary'), borderColor: rgb('secondary-bg'),
            mode: document.documentElement.dataset.bsTheme === 'dark' ? 'dark' : 'light',
            font: style.fontFamily
        };
    }

    initDateRange();

    function loadStatData() {
        const startDate = document.getElementById('start_date').value;
        const endDate = document.getElementById('end_date').value;
        const labType = document.getElementById('selectLabType').value || 'all';

        if (!startDate || !endDate) {
            uiAlert('กรุณาเลือกวันที่', 'โปรดระบุทั้งวันที่เริ่มต้นและวันที่สิ้นสุด', 'warning');
            return;
        }

        showSearchProgress('กำลังประมวลผลข้อมูลสถิติและกราฟวิเคราะห์...');

        document.getElementById('statLabTableBody').innerHTML = tableMessage('#statLabTableBody', 'กำลังประมวลผลข้อมูลสถิติและกราฟ...', 'loading');

        document.getElementById('labItemSummaryTbody').innerHTML = tableMessage('#labItemSummaryTbody', 'กำลังประมวลผลสรุปยอดตามรายการ LAB แต่ละอัน...', 'loading');

        postJson('api/stats.php', { start_date: startDate, end_date: endDate, lab_type: labType }).then(function (res) {
                if (res.success) {
                    hideSearchProgress();
                    rawDataList = res.data || [];
                    rawLabItemsSummary = res.lab_items_summary || [];
                    updateSummaryCards(res.summary);
                    renderLabItemsSummaryTable(rawLabItemsSummary);
                    renderCharts(res.chart_data);

                    // รีเซ็ตตัวกรองเป็น 'all-total' เพื่อให้ตารางรายละเอียดด้านล่างซิงค์กับข้อมูลชุดใหม่ทันที
                    activeFilter = 'all-total';

                    filterAndRenderTable('all-total');
                } else {
                    // uiAlert เปลี่ยนหน้าต่าง "กำลังโหลด" ที่เปิดอยู่เป็นข้อความแจ้งเตือนเลย ไม่ต้องปิดก่อน
                    uiAlert('เกิดข้อผิดพลาด', escapeHtml(res.error || 'ไม่สามารถดึงข้อมูลได้'), 'error');
                    document.getElementById('statLabTableBody').innerHTML = tableMessage('#statLabTableBody', res.error || 'เกิดข้อผิดพลาดในการดึงข้อมูล', 'alert-triangle', 'danger');
                    document.getElementById('labItemSummaryTbody').innerHTML = tableMessage('#labItemSummaryTbody', res.error || 'เกิดข้อผิดพลาดในการดึงข้อมูล', 'alert-triangle', 'danger');
                }
            }).catch(function (err) {
                uiAlert('การเชื่อมต่อผิดพลาด', 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้: ' + escapeHtml(err.data?.error || err.message), 'error');
                document.getElementById('statLabTableBody').innerHTML = tableMessage('#statLabTableBody', 'การเชื่อมต่อผิดพลาด', 'circle-x', 'danger');
                document.getElementById('labItemSummaryTbody').innerHTML = tableMessage('#labItemSummaryTbody', 'การเชื่อมต่อผิดพลาด', 'circle-x', 'danger');
            });
    }

    // ตัวเลขวิ่งจากค่าเดิมไปค่าใหม่
    function countTo(id, value, options = {}) {
        tabler.CountUp.getOrCreateInstance(document.getElementById(id), { autoAnimate: false, duration: 1, ...options }).update(Number(value || 0));
    }
    function updateSummaryCards(s) {
        if (!s) return;
        for (const key of ['all', 'hiv', 'pcr', 'bc']) {
            for (const status of ['total', 'sent', 'pending']) countTo(`stat-${key}-${status}`, s[key][status]);
            countTo(`stat-${key}-rate`, s[key].rate, { decimalPlaces: 1, suffix: '%' });
            const bar = document.getElementById(`stat-${key}-bar`);
            bar.style.width = s[key].rate + '%';
            bar.setAttribute('aria-valuenow', s[key].rate);
        }
    }

    // ตัวกรองจากตารางสรุป: <กลุ่ม>-<total|sent|pending> หรือ item-<รหัสแล็บ>
    const GROUP_LABELS = { all: 'Anti-HIV, PCR และ BC', hiv: 'Anti-HIV', pcr: 'PCR', bc: 'Blood Chemistry' };
    const STATUS_LABELS = { total: 'ทั้งหมด', sent: 'ส่งแล้ว', pending: 'ยังไม่ส่ง' };
    function filterRows(filterKey) {
        if (filterKey.startsWith('item-')) {
            const itemCode = filterKey.slice(5);
            const item = rawLabItemsSummary.find(i => String(i.code) === itemCode);
            return {
                rows: rawDataList.filter(r => (r.matched_lab_codes || '').split(',').map(s => s.trim()).includes(itemCode)),
                label: `รายการ [${itemCode}] ${item ? item.name : 'รหัส ' + itemCode}`
            };
        }
        const [group, status] = filterKey.split('-');
        const inGroup = r => group === 'all' || (r.lab_category || '').includes(GROUP_LABELS[group]);
        const inStatus = r => status === 'total' || r.is_api_sent === (status === 'sent' ? 1 : 0);
        return {
            rows: rawDataList.filter(r => inGroup(r) && inStatus(r)),
            label: `${GROUP_LABELS[group] || 'ทั้งหมด'} (${STATUS_LABELS[status] || 'ทั้งหมด'})`
        };
    }

    let lastChartData = null;

    // เปลี่ยนสีกราฟจากผลชุดเดิมเมื่อเครื่องสลับโหมดสว่าง/มืด (tabler-theme.js ตั้ง data-bs-theme)
    new MutationObserver(() => {
        if (lastChartData) renderCharts(lastChartData);
    }).observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-bs-theme']
    });

    function drawChart(previous, selector, options) {
        if (previous) previous.destroy();
        const chart = new ApexCharts(document.querySelector(selector), options);
        chart.render();
        return chart;
    }

    const countLabel = val => (val && val > 0) ? Number(val).toLocaleString() : '';
    const itemsLabel = val => Number(val).toLocaleString() + ' รายการ';

    function renderCharts(cd) {
        if (!cd) return;
        lastChartData = cd;
        const C = chartPalette();
        const dayNumbers = cd.timeline.day_numbers || [];
        const thaiLabels = cd.timeline.thai_labels || [];
        const sentSeries = data => [
            { name: 'ส่ง API แล้ว', data: data.sent || [] },
            { name: 'ยังไม่ส่ง API', data: data.pending || [] }
        ];

        document.getElementById('timelineChartTitle').textContent = cd.month_label ? `การส่งผลรายวัน ประจำเดือน ${cd.month_label}` : 'การส่งผลรายวัน';
        document.getElementById('timelineChartSubtitle').textContent = thaiLabels.length ? `Anti-HIV, PCR และ Blood Chemistry (${thaiLabels[0]} ถึง ${thaiLabels[thaiLabels.length - 1]})` : '';

        chartTimelineInstance = drawChart(chartTimelineInstance, '#chartTimeline', {
            series: sentSeries(cd.timeline),
            chart: { foreColor: C.headingColor, fontFamily: C.font, type: 'bar', height: 360, stacked: true, toolbar: { show: false } },
            colors: [C.success, C.danger],
            plotOptions: {
                bar: {
                    columnWidth: dayNumbers.length > 25 ? '65%' : (dayNumbers.length > 15 ? '50%' : '32%'),
                    borderRadius: 5,
                    borderRadiusApplication: 'end',
                    borderRadiusWhenStacked: 'last',
                    dataLabels: { total: { enabled: true, offsetY: -6, style: { fontSize: '11px', fontWeight: 800, color: C.headingColor }, formatter: countLabel } }
                }
            },
            dataLabels: { enabled: true, style: { fontSize: '10px', fontWeight: 700, colors: [C.white] }, formatter: countLabel },
            xaxis: {
                categories: dayNumbers,
                labels: { rotate: 0, style: { fontSize: '11px', colors: C.textMuted } },
                axisBorder: { color: C.borderColor },
                axisTicks: { color: C.borderColor }
            },
            yaxis: { title: { text: 'จำนวนรายการ' }, min: 0, forceNiceScale: true, labels: { formatter: val => Number(val).toLocaleString() } },
            tooltip: {
                theme: C.mode,
                shared: true,
                intersect: false,
                x: { formatter: (val, opts) => 'วันที่ ' + (thaiLabels[opts.dataPointIndex] || val) },
                y: { formatter: itemsLabel }
            },
            legend: { position: 'top' }
        });

        chartCategoryBarInstance = drawChart(chartCategoryBarInstance, '#chartCategoryBar', {
            series: sentSeries(cd.categories_bar),
            chart: { foreColor: C.headingColor, fontFamily: C.font, type: 'bar', height: 220, stacked: true, toolbar: { show: false } },
            colors: [C.success, C.danger],
            plotOptions: { bar: { horizontal: true, barHeight: '50%', borderRadius: 5, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
            dataLabels: { enabled: true, style: { fontSize: '11px', fontWeight: 700, colors: [C.white] }, formatter: countLabel },
            xaxis: { categories: cd.categories_bar.categories || [], labels: { formatter: val => Number(val).toLocaleString() } },
            tooltip: { theme: C.mode, shared: true, intersect: false, y: { formatter: itemsLabel } },
            legend: { position: 'top' }
        });
    }

    function renderLabItemsSummaryTable(items) {
        if (!items || items.length === 0) {
            document.getElementById('labItemCountVal').textContent = '0';
            document.getElementById('labItemSummaryTbody').innerHTML = tableMessage('#labItemSummaryTbody', 'ไม่พบข้อมูลรายการตรวจ LAB ในช่วงเวลาที่เลือก');
            document.getElementById('labItemSummaryTfoot').innerHTML = '';
            return;
        }

        document.getElementById('labItemCountVal').textContent = items.length.toLocaleString();

        let rowsHtml = '';
        let grandTotal = 0;
        let grandSent = 0;
        let grandPending = 0;
        let grandOpd = 0;
        let grandIpd = 0;

        items.forEach((item, idx) => {
            const tot = Number(item.total || 0);
            const snt = Number(item.sent || 0);
            const pnd = Number(item.pending || 0);
            const opd = Number(item.opd || 0);
            const ipd = Number(item.ipd || 0);

            grandTotal += tot;
            grandSent += snt;
            grandPending += pnd;
            grandOpd += opd;
            grandIpd += ipd;

            let catBadge = '';
            if (item.category_code === 'hiv') catBadge = '<span class="badge bg-danger-lt"><i class="ti ti-medical-cross fs-5" aria-hidden="true"></i> Anti-HIV</span>';
            else if (item.category_code === 'pcr') catBadge = '<span class="badge bg-purple-lt"><i class="ti ti-dna fs-5" aria-hidden="true"></i> PCR</span>';
            else if (item.category_code === 'bc') catBadge = '<span class="badge bg-warning-lt"><i class="ti ti-droplet fs-5" aria-hidden="true"></i> Blood Chem</span>';
            else catBadge = '<span class="badge bg-secondary-lt"><i class="ti ti-file fs-5" aria-hidden="true"></i> อื่นๆ</span>';

            const rate = parseFloat(item.success_rate || 0);
            let rateBarColor = 'bg-success';
            let rateClass = 'bg-success-lt';
            if (rate < 50) { rateBarColor = 'bg-danger'; rateClass = 'bg-danger-lt'; }
            else if (rate < 80) { rateBarColor = 'bg-warning'; rateClass = 'bg-warning-lt'; }
            else if (rate < 100) { rateBarColor = 'bg-primary'; rateClass = 'bg-primary-lt'; }

            const unitText = item.unit ? `<span class="text-secondary ms-1 fw-normal small">(${escapeHtml(item.unit)})</span>` : '';

            rowsHtml += `<tr class="align-middle">
                <td class="text-center fw-bold text-secondary">${idx + 1}</td>
                <td class="text-center">${catBadge}</td>
                <td class="text-center"><span class="badge bg-secondary-lt font-monospace">${escapeHtml(item.code)}</span></td>
                <td class="text-start">
                    <div class="fw-semibold text-body-emphasis">
                        ${escapeHtml(item.name)} ${unitText}
                    </div>
                </td>
                <td class="text-center">
                    <span class="badge bg-primary-lt">${tot.toLocaleString()}</span>
                </td>
                <td class="text-center">
                    <span class="badge bg-success-lt"><i class="ti ti-circle-check fs-5" aria-hidden="true"></i> ${snt.toLocaleString()}</span>
                </td>
                <td class="text-center">
                    <span class="badge bg-danger-lt"><i class="ti ti-circle-x fs-5" aria-hidden="true"></i> ${pnd.toLocaleString()}</span>
                </td>
                <td class="text-center">
                    <span class="badge bg-info-lt">${opd.toLocaleString()}</span>
                </td>
                <td class="text-center">
                    <span class="badge bg-primary-lt">${ipd.toLocaleString()}</span>
                </td>
                <td>
                    <div class="d-flex align-items-center gap-2 ">
                        <div class="progress flex-grow-1">
                            <div class="progress-bar ${rateBarColor}" style="width: ${rate}%;"></div>
                        </div>
                        <span class="badge ${rateClass}">${rate.toFixed(1)}%</span>
                    </div>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-primary btn-filter-lab-item text-nowrap" data-code="${escapeHtml(item.code)}" data-name="${escapeHtml(item.name)}" title="คลิกเพื่อกรองตารางคำสั่งตรวจด้านล่าง">
                        <i class="ti ti-filter me-1" aria-hidden="true"></i> กรองรายการ
                    </button>
                </td>
            </tr>`;
        });

        document.getElementById('labItemSummaryTbody').innerHTML = rowsHtml;

        const grandRate = grandTotal > 0 ? ((grandSent / grandTotal) * 100).toFixed(1) : '0.0';
        let grandBarColor = 'bg-success';
        let grandRateClass = 'bg-success-lt';
        const numGrandRate = parseFloat(grandRate);
        if (numGrandRate < 50) { grandBarColor = 'bg-danger'; grandRateClass = 'bg-danger-lt'; }
        else if (numGrandRate < 80) { grandBarColor = 'bg-warning'; grandRateClass = 'bg-warning-lt'; }
        else if (numGrandRate < 100) { grandBarColor = 'bg-primary'; grandRateClass = 'bg-primary-lt'; }

        const tfootHtml = `<tr class="align-middle text-center">
            <td colspan="4" class="text-end fw-bold pe-3 text-body-emphasis">
                <i class="ti ti-calculator me-1" aria-hidden="true"></i>ยอดรวมทั้งหมด (Grand Total):
            </td>
            <td class="text-center">
                <span class="badge bg-primary-lt fs-6">${grandTotal.toLocaleString()}</span>
            </td>
            <td class="text-center">
                <span class="badge bg-success-lt fs-6"><i class="ti ti-circle-check fs-5" aria-hidden="true"></i> ${grandSent.toLocaleString()}</span>
            </td>
            <td class="text-center">
                <span class="badge bg-danger-lt fs-6"><i class="ti ti-circle-x fs-5" aria-hidden="true"></i> ${grandPending.toLocaleString()}</span>
            </td>
            <td class="text-center">
                <span class="badge bg-info-lt fs-6">${grandOpd.toLocaleString()}</span>
            </td>
            <td class="text-center">
                <span class="badge bg-primary-lt fs-6">${grandIpd.toLocaleString()}</span>
            </td>
            <td>
                <div class="d-flex align-items-center gap-2 ">
                    <div class="progress flex-grow-1">
                        <div class="progress-bar ${grandBarColor}" style="width: ${numGrandRate}%;"></div>
                    </div>
                    <span class="badge ${grandRateClass}">${grandRate}%</span>
                </div>
            </td>
            <td></td>
        </tr>`;

        document.getElementById('labItemSummaryTfoot').innerHTML = tfootHtml;
    }

    function filterAndRenderTable(filterKey) {
        for (const input of document.querySelectorAll('input[data-stat-filter]')) {
            input.checked = input.dataset.statFilter === filterKey;
        }
        const { rows: filtered, label } = filterRows(filterKey);
        document.getElementById('activeFilterBadge').textContent = 'ตัวกรอง: ' + label;

        for (const button of document.querySelectorAll('.btn-filter-lab-item')) {
            const on = filterKey === 'item-' + button.dataset.code;
            button.classList.toggle('btn-outline-primary', !on);
            button.classList.toggle('btn-primary', on);
            button.classList.toggle('active', on);
            button.classList.toggle('text-white', on);
            button.innerHTML = on
                ? '<i class="ti ti-check me-1" aria-hidden="true"></i> กำลังกรอง'
                : '<i class="ti ti-filter me-1" aria-hidden="true"></i> กรองรายการ';
        }

        document.getElementById('rowCountBadge').textContent = filtered.length.toLocaleString() + ' รายการ';

        let rowsHtml = '';
        if (filtered.length === 0) {
            rowsHtml = tableMessage('#statLabTableBody', 'ไม่พบข้อมูลตามเงื่อนไขที่เลือก');
            document.getElementById('statLabTableBody').innerHTML = rowsHtml;
            renderPager('#statLabTableBody', 0, 1, () => {});
            return;
        }
        drawStatPage(filtered, 1);
    }

    // ทั้งปีมีหลายหมื่นแถว จึงวาดเฉพาะแถวของหน้าที่เลือก (วาดหมดเบราว์เซอร์ค้าง)
    function drawStatPage(filtered, page) {
        const start = (page - 1) * PAGE_SIZE;
        let rowsHtml = '';
        filtered.slice(start, start + PAGE_SIZE).forEach((row, idx) => {
            const i = start + idx;
            const apiSentBadge = row.is_api_sent === 1
                ? '<span class="badge bg-success-lt"><i class="ti ti-check fs-5" aria-hidden="true"></i> ส่งแล้ว</span>'
                : '<span class="badge bg-danger-lt"><i class="ti ti-x fs-5" aria-hidden="true"></i> ยังไม่ส่ง</span>';

            const dateDisplay = row.order_date?.split('-').length === 3 ? formatThaiDate(row.order_date) : escapeHtml(row.order_date || '-');
            const timeDisplay = row.order_time ? escapeHtml(String(row.order_time).substring(0, 5)) + ' น.' : '-';

            const isOpd = (row.type_opd_ipd || 'OPD').toUpperCase() === 'OPD';
            const typeBadge = isOpd
                ? '<span class="badge bg-info-lt">OPD</span>'
                : '<span class="badge bg-primary-lt">IPD</span>';

            const sexText = row.sex == '1' || row.sex == 'ชาย' 
                ? '<span class="text-info fw-bold"><i class="ti ti-gender-male fs-5 me-1" aria-hidden="true"></i>ชาย</span>'
                : (row.sex == '2' || row.sex == 'หญิง' ? '<span class="text-danger fw-bold"><i class="ti ti-gender-female fs-5 me-1" aria-hidden="true"></i>หญิง</span>' : '<span class="text-secondary">-</span>');

            let catBadge = `<span class="badge bg-secondary-lt">${escapeHtml(row.lab_category || '-')}</span>`;
            if ((row.lab_category || '').includes('Anti-HIV')) catBadge = `<span class="badge bg-danger-lt"><i class="ti ti-medical-cross fs-5" aria-hidden="true"></i> Anti-HIV</span>`;
            else if ((row.lab_category || '').includes('PCR')) catBadge = `<span class="badge bg-purple-lt"><i class="ti ti-dna fs-5" aria-hidden="true"></i> PCR</span>`;
            else if ((row.lab_category || '').includes('Blood Chem')) catBadge = `<span class="badge bg-warning-lt"><i class="ti ti-droplet fs-5" aria-hidden="true"></i> Blood Chem</span>`;

            let resTextBadge = '<span class="text-secondary">-</span>';
            if (row.lab_result_text) {
                const uRes = row.lab_result_text.toUpperCase();
                if (uRes.includes('NEG') || uRes.includes('NON')) {
                    resTextBadge = `<span class="badge bg-success-lt"><i class="ti ti-check fs-5" aria-hidden="true"></i> ${escapeHtml(row.lab_result_text)}</span>`;
                } else if (uRes.includes('POS') || uRes.includes('REACTIVE')) {
                    resTextBadge = `<span class="badge bg-danger-lt"><i class="ti ti-alert-triangle fs-5" aria-hidden="true"></i> ${escapeHtml(row.lab_result_text)}</span>`;
                } else {
                    resTextBadge = `<span class="badge bg-secondary-lt font-monospace">${escapeHtml(row.lab_result_text)}</span>`;
                }
            }

            const numResult = row.lab_result_numeric ? `<span class="badge bg-secondary-lt font-monospace">${escapeHtml(row.lab_result_numeric)}</span>` : '<span class="text-secondary">-</span>';

            let repBadge = `<span class="badge bg-secondary-lt"><i class="ti ti-clock fs-5" aria-hidden="true"></i> ${escapeHtml(row.report_status || 'รอรายงานผล')}</span>`;
            if ((row.report_status || '').includes('รายงาน') && !(row.report_status || '').includes('รอ')) {
                repBadge = `<span class="badge bg-success-lt"><i class="ti ti-circle-check fs-5" aria-hidden="true"></i> ${escapeHtml(row.report_status)}</span>`;
            }

            rowsHtml += `<tr>
                <td class="text-center fw-bold text-secondary">${i + 1}</td>
                <td class="text-center">${apiSentBadge}</td>
                <td class="text-center">${dateDisplay}</td>
                <td class="text-center">${timeDisplay}</td>
                <td class="text-center"><span class="text-primary fw-bold font-monospace">${hnHtml(row.hn)}</span></td>
                <td class="text-center"><span class="font-monospace text-body-emphasis fw-bold">${patientIdHtml(row.cid)}</span></td>
                <td class="text-start"><div class="fw-semibold text-body-emphasis">${nameHtml(row.ptname)}</div></td>
                <td class="text-center"><span class="fw-semibold text-body-emphasis">${row.age ? row.age + ' ปี' : '-'}</span></td>
                <td class="text-center">${sexText}</td>
                <td class="text-center">${typeBadge}</td>
                <td class="text-center">${catBadge}</td>
                <td class="text-start"><div class="fw-semibold text-body-emphasis text-truncate " title="${escapeHtml(row.lab_name || '')}">${escapeHtml(row.lab_name || '-')}</div></td>
                <td class="text-center">${resTextBadge}</td>
                <td class="text-center">${numResult}</td>
                <td class="text-center">${repBadge}</td>
            </tr>`;
        });

        document.getElementById('statLabTableBody').innerHTML = rowsHtml;
        renderPager('#statLabTableBody', filtered.length, page, p => drawStatPage(filtered, p));
    }

    for (const input of document.querySelectorAll('input[name="statFilter"]')) {
        input.addEventListener('change', function () {
            activeFilter = this.dataset.statFilter;
            filterAndRenderTable(activeFilter);
        });
    }

    document.addEventListener('click', function (e) {
        const button = e.target.closest('.btn-filter-lab-item');
        if (!button) return;
        const code = String(button.dataset.code);
        const targetFilter = 'item-' + code;

        if (activeFilter === targetFilter) {
            activeFilter = 'all-total';
        } else {
            activeFilter = targetFilter;
        }

        filterAndRenderTable(activeFilter);

        document.getElementById('statLabTable').scrollIntoView({ behavior: 'smooth' });
    });

    document.getElementById('btnExportLabItemSummary').addEventListener('click', function () {
        if (!rawLabItemsSummary || rawLabItemsSummary.length === 0) {
            uiAlert('ไม่มีข้อมูล', 'ไม่พบข้อมูลสรุปรายการ LAB สำหรับส่งออกไฟล์', 'warning');
            return;
        }

        const csvRows = [[
            'ลำดับ', 'หมวดหมู่ LAB', 'รหัส LAB', 'ชื่อรายการตรวจ LAB', 'หน่วยนับ', 'สั่งตรวจทั้งหมด',
            'ส่ง API แล้ว', 'ยังไม่ส่ง API', 'ผู้ป่วยนอก (OPD)', 'ผู้ป่วยใน (IPD)', 'อัตราการส่งสำเร็จ (%)'
        ]];
        rawLabItemsSummary.forEach((r, idx) => csvRows.push([
            idx + 1,
            r.category || '',
            r.code || '',
            r.name + (r.unit ? ` (${r.unit})` : ''),
            r.unit || '',
            r.total || 0,
            r.sent || 0,
            r.pending || 0,
            r.opd || 0,
            r.ipd || 0,
            (r.success_rate || 0) + '%'
        ]));

        const startDate = document.getElementById('start_date').value || '';
        const endDate = document.getElementById('end_date').value || '';
        downloadCsv(`สรุปยอดแยกตามรายการ_LAB_${startDate}_ถึง_${endDate}.csv`, csvRows);
    });

    document.getElementById('btnSearch').addEventListener('click', function () {
        loadStatData();
    });

    document.getElementById('btnExportExcel').addEventListener('click', function () {
        if (!rawDataList || rawDataList.length === 0) {
            uiAlert('ไม่มีข้อมูล', 'ไม่พบข้อมูลสำหรับส่งออกไฟล์', 'warning');
            return;
        }

        const filtered = filterRows(activeFilter).rows;

        const csvRows = [[
            'ลำดับ', 'สถานะส่ง API', 'วันที่สั่งตรวจ', 'เวลาสั่งตรวจ', 'HN', 'เลขบัตรประชาชน', 'ชื่อ-สกุล ผู้ป่วย',
            'อายุ (ปี)', 'เพศ', 'ประเภท (OPD/IPD)', 'กลุ่มประเภท LAB', 'รายการตรวจ', 'ผลตรวจ (TEXT)', 'ผลตรวจ (COI)',
            'สถานะรายงานผล'
        ]];
        filtered.forEach((r, idx) => csvRows.push([
            idx + 1,
            r.is_api_sent === 1 ? 'ส่งแล้ว' : 'ยังไม่ส่ง',
            r.order_date || '',
            r.order_time || '',
            r.hn || '',
            r.cid || '',
            r.ptname || '',
            r.age || '',
            r.sex == '1' || r.sex == 'ชาย' ? 'ชาย' : (r.sex == '2' || r.sex == 'หญิง' ? 'หญิง' : ''),
            r.type_opd_ipd || '',
            r.lab_category || '',
            r.lab_name || '',
            r.lab_result_text || '',
            r.lab_result_numeric || '',
            r.report_status || ''
        ]));

        const startDate = document.getElementById('start_date').value || '';
        const endDate = document.getElementById('end_date').value || '';
        downloadCsv(`สถิติการส่ง_LAB_API_${startDate}_ถึง_${endDate}.csv`, csvRows);
    });
});
