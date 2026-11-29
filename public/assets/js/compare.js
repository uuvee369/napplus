// หน้าเทียบผลอ่านข้อมูลใหม่ทุกครั้งที่กดตรวจ สถานะมาจากค่าของใบสั่งใน HOSxP
document.addEventListener('DOMContentLoaded', function () {
  const search = document.getElementById('searchBtn');
  const cd4 = search.dataset.lab === '201';
  const table = '#labTable';
  const statusButtons = [...document.querySelectorAll('#comparisonSummary input')];
  const clinicalButtons = document.querySelectorAll('input[data-clin-type], input[data-clin-status]');
  const colors = { matched: 'success', pending: 'warning', partial: 'info', different: 'danger', review: 'secondary' };
  let rows = [];
  let filter = () => true;
  initDateRange();

  function clinicalGroup(row, group) {
    if (group === 'abs') return getCd4AbsCategory(row.expected['Abs.CD4']);
    if (group === 'pct') return getCd4PercentCategory(row.expected['%CD4']);
    return getVlCategory(row.vlNumeric, row.expected.VL);
  }

  function render(emptyText = 'ไม่พบรายการ') {
    const body = [];
    for (const row of rows.filter(filter)) {
      const cmp = row.comparison;
      const cells = cd4
        ? [row.LAB_ITEM, row.LAB_REQUEST_ID, row.PATIENT_ID, row.HN, formatThaiDate(row.RESULT_DATE),
          row.expected['%CD4'], row.expected['Abs.CD4'], row.HCODE_LAB, row.HCODE_LAB_OTHER]
        : [row.PATIENT_ID, row.HN, row.LAB_REQUEST_ID, formatThaiDate(row.RESULT_DATE), row.expected.VL,
          row.vlNumeric, row.expected['VL log10'], row.IS_DETECTED, row.HCODE_LAB_OTHER];
      const his = Object.entries(cmp.his).map(([name, value]) =>
        escapeHtml(name) + ' ' + escapeHtml(value || '—')).join(', ');
      const label = statusButtons.find(b => b.dataset.status === cmp.status)?.getAttribute('aria-label');
      let status = '<span class="badge bg-' + colors[cmp.status] + '-lt">' + escapeHtml(label) + '</span>';
      if (cmp.detail) status += ' <span class="small text-secondary">' + escapeHtml(cmp.detail) + '</span>';
      const order = cmp.order ? ' <small class="text-secondary">ใบสั่ง ' + escapeHtml(cmp.order) + ' · ' + escapeHtml(formatThaiDate(row.orderDate)) + '</small>' : '';
      const [idCol, hnCol] = cd4 ? [2, 3] : [0, 1];
      body.push('<tr>' + cells.map((v, i) => '<td>' + (i === idCol && v ? patientIdHtml(v) : i === hnCol && v ? hnHtml(v) : escapeHtml(v === '' || v == null ? '—' : v)) + '</td>').join('')
        + '<td>' + (his || '—') + order + '</td><td>' + status + '</td></tr>');
    }
    document.querySelector(table + ' tbody').innerHTML = body.join('') || tableMessage(table + ' tbody', emptyText);
    paginateRows(table + ' tbody');
  }

  function updateCounts() {
    for (const button of statusButtons) {
      const hits = button.dataset.status === 'all' ? rows : rows.filter(r => r.comparison.status === button.dataset.status);
      button.nextElementSibling.querySelector('.badge').textContent = hits.length.toLocaleString('th-TH');
    }
    for (const button of clinicalButtons) {
      const group = button.dataset.clinType || 'vl';
      const status = button.dataset.status || button.dataset.clinStatus;
      document.getElementById('kpi_' + group + '_' + status).textContent = rows.filter(r => clinicalGroup(r, group) === status).length.toLocaleString('th-TH');
    }
  }

  // ตัวกรองทั้งหมดอยู่ในกลุ่ม radio เดียวกัน (Tabler form-selectgroup)
  function applyFilter(input) {
    const d = input.dataset;
    filter = d.clinType || d.clinStatus
      ? r => clinicalGroup(r, d.clinType || 'vl') === (d.status || d.clinStatus)
      : r => d.status === 'all' || r.comparison.status === d.status;
    render();
  }
  for (const input of document.querySelectorAll('input[name="tableFilter"]')) input.addEventListener('change', () => applyFilter(input));
  function showAll() {
    statusButtons[0].checked = true;
    applyFilter(statusButtons[0]);
  }
  search.addEventListener('click', async function () {
    const start = document.getElementById('start_date').value, end = document.getElementById('end_date').value;
    if (!start || !end || start > end) return uiAlert('กรุณาตรวจสอบช่วงวันที่', '', 'warning');
    search.disabled = true;
    rows = [];
    updateCounts();
    render('กำลังอ่านผลจาก NAPPLUS และ HOSxP XE');
    showSearchProgress('กำลังอ่านผลจาก NAPPLUS และ HOSxP XE...');
    try {
      const res = await postJson('api/compare.php', { lab_type: search.dataset.lab, start_date: start, end_date: end });
      if (!Array.isArray(res.rows)) throw new Error('ข้อมูลไม่ครบ');
      rows = res.rows;
      updateCounts();
      showAll();
      search.querySelector('span').textContent = 'ตรวจอีกครั้ง';
      hideSearchProgress();
    } catch (err) {
      render('อ่านข้อมูลไม่ได้ กรุณาตรวจอีกครั้ง');
      uiAlert('ยังยืนยันผลไม่ได้', escapeHtml(err.data?.error || 'กรุณาตรวจสอบการเชื่อมต่อ แล้วลองอีกครั้ง'), 'warning');
    } finally {
      search.disabled = false;
    }
  });
  render('เลือกช่วงวันที่แล้วกดตรวจสอบผล');
});
