// helper ร่วมทุกหน้า โหลดก่อน JS ของหน้า; โค้ดที่ใช้ tabler.* ต้องอยู่ใน DOMContentLoaded (tabler.min.js โหลดแบบ defer)

// AJAX: ใส่ CSRF ให้ ผิดพลาด (ไม่ใช่ 2xx หรือไม่ใช่ JSON) โยน Error ที่มี .status และ .data
function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

async function requestJson(url, options = {}) {
    const response = await fetch(url, { ...options, headers: { 'X-CSRF-TOKEN': csrfToken(), ...options.headers } });
    let data = null;
    try { data = await response.json(); } catch { /* ไม่ใช่ JSON */ }
    if (!response.ok || data === null) {
        const error = new Error(data?.error || data?.message || 'HTTP ' + response.status);
        error.status = response.status;
        error.data = data;
        throw error;
    }
    return data;
}

// object ส่งเป็น key[sub] ให้ PHP อ่านเป็น array
function formBody(data) {
    const body = new URLSearchParams();
    for (const [key, value] of Object.entries(data)) {
        if (value !== null && typeof value === 'object') {
            for (const [sub, v] of Object.entries(value)) body.append(`${key}[${sub}]`, v ?? '');
        } else {
            body.append(key, value ?? '');
        }
    }
    return body;
}

function postJson(url, data = {}) {
    return requestJson(url, { method: 'POST', body: formBody(data) });
}

function getJson(url, params = {}) {
    const query = new URLSearchParams(params).toString();
    return requestJson(query ? url + '?' + query : url);
}

function toEl(target) {
    return typeof target === 'string' ? document.querySelector(target) : target;
}

// Modal แบบ modal-status: uiAlert / uiConfirm / uiLoading / uiClose; html ที่ส่งเข้าต้อง escape เอง
// [ไอคอน, สีของแถบ modal-status และไอคอน]
const UI_ICONS = {
    success:  ['ti-circle-check', 'success'],
    error:    ['ti-circle-x', 'danger'],
    warning:  ['ti-alert-triangle', 'warning'],
    info:     ['ti-info-circle', 'info'],
    question: ['ti-help-circle', 'primary'],
};

const uiModal = (function () {
    let el = null;
    let modal = null;
    let resolveCurrent = null;

    function element() {
        if (el) return el;
        document.body.insertAdjacentHTML('beforeend', `
<div class="modal fade" id="appDialog" tabindex="-1" aria-hidden="true" aria-labelledby="appDialogTitle" data-bs-backdrop="static" data-bs-keyboard="false">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content">
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
      <div class="modal-status"></div>
      <div class="modal-body text-center py-4">
        <div data-app-icon></div>
        <h3 id="appDialogTitle"></h3>
        <div class="text-secondary" data-app-body></div>
      </div>
      <div class="modal-footer">
        <div class="w-100">
          <div class="row">
            <div class="col"><button type="button" class="btn w-100" data-bs-dismiss="modal"></button></div>
            <div class="col"><button type="button" class="btn btn-primary w-100" data-app-confirm></button></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>`);
        el = document.getElementById('appDialog');
        modal = new tabler.Modal(el);
        el.querySelector('[data-app-confirm]').addEventListener('click', function () {
            finish(true);
            close();
        });

        // Bootstrap ไม่รับคำสั่งเปิด/ปิดระหว่างที่กำลังเลื่อนเข้า-ออก จึงจำสถานะไว้แล้วทำต่อเมื่อเลื่อนเสร็จ
        el.addEventListener('show.bs.modal', () => { state = 'showing'; });
        el.addEventListener('shown.bs.modal', () => {
            state = 'shown';
            if (!wantOpen) modal.hide();
        });
        el.addEventListener('hide.bs.modal', () => {
            state = 'hiding';
            wantOpen = false; // ปุ่มปิด/ยกเลิกของ Bootstrap ก็มาทางนี้
        });
        el.addEventListener('hidden.bs.modal', () => {
            state = 'hidden';
            if (wantOpen) {
                modal.show(); // มีหน้าต่างใหม่ขอเปิดระหว่างที่กำลังปิด
            } else {
                finish(false); // ปิดด้วยปุ่มยกเลิก/กากบาท
            }
        });
        return el;
    }

    let state = 'hidden';   // hidden | showing | shown | hiding
    let wantOpen = false;

    function show() {
        wantOpen = true;
        if (state === 'hidden') modal.show();
    }

    function close() {
        wantOpen = false;
        if (state === 'shown') modal.hide();
    }

    function finish(value) {
        const resolve = resolveCurrent;
        resolveCurrent = null;
        if (resolve) resolve(value);
    }

    function open({ title = '', html = '', icon = '', confirmText = 'ตกลง', cancelText = '', closable = true, danger = false } = {}) {
        const box = element();
        finish(false); // หน้าต่างก่อนหน้าที่ยังรอผล ถือว่ายกเลิก

        const [iconName, color] = UI_ICONS[icon] || ['', danger ? 'danger' : ''];
        const tone = danger ? 'danger' : color;
        box.querySelector('.modal-status').className = 'modal-status' + (tone ? ' bg-' + tone : ' d-none');
        box.querySelector('[data-app-icon]').innerHTML = iconName
            ? `<i class="ti ${iconName} text-${tone} display-5 mb-2" aria-hidden="true"></i>` : '';
        box.querySelector('#appDialogTitle').textContent = title;
        const body = box.querySelector('[data-app-body]');
        body.innerHTML = html;
        // ข้อความสั้นใช้ modal-sm ฟอร์มหรือความคืบหน้าใช้ขนาดปกติ
        const rich = /<(div|table|ul|ol|form|input|select)\b/i.test(html);
        box.querySelector('.modal-dialog').classList.toggle('modal-sm', !rich);
        body.classList.toggle('text-start', rich);
        body.classList.toggle('mt-3', rich);
        box.querySelector('.btn-close').classList.toggle('d-none', !closable);

        const footer = box.querySelector('.modal-footer');
        const cancelBtn = footer.querySelector('[data-bs-dismiss]');
        const confirmBtn = footer.querySelector('[data-app-confirm]');
        cancelBtn.textContent = cancelText;
        cancelBtn.parentElement.classList.toggle('d-none', !cancelText);
        confirmBtn.textContent = confirmText;
        confirmBtn.parentElement.classList.toggle('d-none', !confirmText);
        confirmBtn.classList.toggle('btn-danger', danger);
        confirmBtn.classList.toggle('btn-primary', !danger);
        footer.classList.toggle('d-none', !cancelText && !confirmText);

        const promise = new Promise(resolve => { resolveCurrent = resolve; });
        show();
        return promise;
    }

    return {
        open,
        close: () => { if (el) close(); },
        body: () => element().querySelector('[data-app-body]'),
    };
})();

function uiAlert(title, html = '', icon = 'info') {
    return uiModal.open({ title, html, icon });
}

/** danger: true = ปุ่มยืนยันสีแดง (ใช้กับการลบ) */
function uiConfirm(title, html = '', { confirmText = 'ยืนยัน', cancelText = 'ยกเลิก', icon = 'question', danger = false } = {}) {
    return uiModal.open({ title, html, icon, confirmText, cancelText, danger });
}

// form[data-confirm] ถามก่อนส่ง (form.submit() ไม่ยิง submit ซ้ำ จึงไม่วน)
document.addEventListener('submit', e => {
    const form = e.target.closest('form[data-confirm]');
    if (!form) return;
    e.preventDefault();
    uiConfirm(form.dataset.confirm, escapeHtml(form.dataset.confirmText || ''), {
        confirmText: form.dataset.confirmButton || 'ยืนยัน', icon: 'warning', danger: true,
    }).then(ok => { if (ok) form.submit(); });
});

// flash หลัง redirect (nav.php) แสดงอันแรก ข้อผิดพลาดก่อน
document.addEventListener('DOMContentLoaded', () => {
    const flash = document.querySelector('[data-app-flash]');
    if (!flash) return;
    const ok = flash.dataset.appFlash === 'success';
    uiAlert(ok ? 'สำเร็จ' : 'ทำรายการไม่สำเร็จ', escapeHtml(flash.textContent), ok ? 'success' : 'error');
});

function uiLoading(title = 'กำลังโหลดข้อมูล...', html = '') {
    uiModal.open({
        title,
        html: html || '<div class="d-flex justify-content-center py-3"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>',
        confirmText: '',
        closable: false,
    });
}

function uiClose() {
    uiModal.close();
}

function uiDialogBody() {
    return uiModal.body();
}

// Toast มุมขวาบน: uiToast(msg, 'success' | 'danger' | 'warning' | 'info' | 'primary')
function uiToast(message, type = 'success') {
    let holder = document.getElementById('appToasts');
    if (!holder) {
        document.body.insertAdjacentHTML('beforeend', '<div id="appToasts" class="toast-container position-fixed top-0 end-0 p-3"></div>');
        holder = document.getElementById('appToasts');
    }
    holder.insertAdjacentHTML('beforeend', `
<div class="toast fade" role="alert" aria-live="assertive" aria-atomic="true">
  <div class="toast-header">
    <i class="ti ti-bell text-${type} me-2" aria-hidden="true"></i>
    <div class="me-auto fw-medium">แจ้งเตือน</div>
    <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="ปิด"></button>
  </div>
  <div class="toast-body">${escapeHtml(message)}</div>
</div>`);
    const toastEl = holder.lastElementChild;
    toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
    new tabler.Toast(toastEl, { delay: 3000 }).show();
}

// ทุก select.form-select เป็น Tom Select ตั้งค่าจากโค้ดใช้ el.tomselect.setValue(v, true)
function initSelects(root = document) {
    for (const el of root.querySelectorAll('select.form-select:not(.tomselected):not([data-lab-select])')) {
        // dropdownParent: body กันรายการถูกตัดใน table-responsive
        new TomSelect(el, { copyClassesToDropdown: false, controlInput: null, dropdownParent: 'body' });
    }
}
document.addEventListener('DOMContentLoaded', () => initSelects());

// แถว Empty state ในตาราง นับ colspan จากหัวตารางให้ icon 'loading' = spinner
function tableMessage(tbody, title = 'ไม่มีข้อมูล', icon = 'database-off', tone = 'secondary') {
    // รวม colSpan เพราะตาราง BC มีหัวสองชั้น (ผลตรวจ = 7 ช่อง)
    const cols = [...(toEl(tbody).closest('table').querySelector('thead tr')?.children ?? [])].reduce((n, th) => n + th.colSpan, 0) || 1;
    const iconHtml = icon === 'loading'
        ? '<div class="spinner-border text-primary" role="status"></div>'
        : `<i class="ti ti-${icon} text-${tone}" aria-hidden="true"></i>`;
    return `<tr><td colspan="${cols}"><div class="empty">
  <div class="empty-icon">${iconHtml}</div>
  <p class="empty-title">${escapeHtml(title)}</p>
</div></td></tr>`;
}

function showSearchProgress(titleText) {
    uiLoading(titleText || 'กำลังค้นหาข้อมูล...');
}

function hideSearchProgress(callback) {
    uiClose();
    if (typeof callback === 'function') callback();
}

// renderPager วาดแค่ปุ่มหน้า (ใช้เมื่อวาดแถวเองทีละหน้า), paginateRows ซ่อนแถวนอกหน้าและกรองตาม #tableSearch
const PAGE_SIZE = 50;

function renderPager(tbody, total, page, onChange, pageSize = PAGE_SIZE) {
    const body = toEl(tbody);
    const wrap = body.closest('.table-responsive') || body.closest('table');
    let nav = wrap.nextElementSibling;
    const pages = Math.ceil(total / pageSize);
    if (pages <= 1) {
        if (nav?.matches('[data-pager]')) nav.remove();
        return;
    }
    if (!nav?.matches('[data-pager]')) {
        wrap.insertAdjacentHTML('afterend', '<div data-pager class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2"></div>');
        nav = wrap.nextElementSibling;
    }

    page = Math.min(Math.max(1, page), pages);
    const from = (page - 1) * pageSize + 1;
    const to = Math.min(page * pageSize, total);

    const first = Math.max(1, Math.min(page - 2, pages - 4));
    const last = Math.min(pages, first + 4);
    const item = (target, content, name, disabled = false, current = false) =>
        `<li class="page-item${current ? ' active' : ''}${disabled ? ' disabled' : ''}"><button type="button" class="page-link" data-page="${target}" aria-label="${name}"${current ? ' aria-current="page"' : ''}${disabled ? ' disabled aria-disabled="true"' : ''}>${content}</button></li>`;

    let html = item(1, '<i class="ti ti-chevrons-left" aria-hidden="true"></i>', 'หน้าแรก', page === 1)
             + item(page - 1, '<i class="ti ti-chevron-left" aria-hidden="true"></i>', 'หน้าก่อน', page === 1);
    for (let p = first; p <= last; p++) {
        html += item(p, p, 'หน้า ' + p, false, p === page);
    }
    html += item(page + 1, '<i class="ti ti-chevron-right" aria-hidden="true"></i>', 'หน้าถัดไป', page === pages)
          + item(pages, '<i class="ti ti-chevrons-right" aria-hidden="true"></i>', 'หน้าสุดท้าย', page === pages);

    nav.innerHTML = `<small class="text-secondary">แสดง ${from.toLocaleString()}–${to.toLocaleString()} จาก ${total.toLocaleString()} รายการ</small>
<nav aria-label="เลือกหน้าตาราง"><ul class="pagination pagination-sm mb-0">${html}</ul></nav>`;
    nav.querySelectorAll('[data-page]').forEach(button => {
        button.addEventListener('click', () => onChange(Number(button.dataset.page)));
    });
}

let lastPaginated = null;

function paginateRows(tbody, pageSize = PAGE_SIZE) {
    const body = toEl(tbody);
    lastPaginated = [body, pageSize];
    body.querySelector('tr[data-search-empty]')?.remove();
    const all = Array.from(body.rows);
    const q = (document.getElementById('tableSearch')?.value || '').trim().toLowerCase();
    // แถวข้อความ "ไม่มีข้อมูล" ไม่ต้องกรอง
    const searchable = q && !all.every(tr => tr.querySelector('.empty'));
    // ค้นจากค่าเต็มของข้อมูลผู้ป่วยด้วย เพื่อให้ค้นได้แม้กดซ่อนอยู่
    const text = tr => tr.textContent + ' ' + Array.from(tr.querySelectorAll('.patient-id'), el => el.dataset.id).join(' ');
    const rows = searchable ? all.filter(tr => text(tr).toLowerCase().includes(q)) : all;
    if (searchable) all.forEach(tr => tr.classList.add('d-none'));
    if (searchable && rows.length === 0) {
        body.insertAdjacentHTML('beforeend', tableMessage(body, 'ไม่พบรายการที่ตรงกับคำค้น', 'search'));
        body.lastElementChild.dataset.searchEmpty = '1';
    }
    const show = page => {
        rows.forEach((tr, i) => tr.classList.toggle('d-none', Math.floor(i / pageSize) !== page - 1));
        renderPager(body, rows.length, page, show, pageSize);
    };
    show(1);
}

// เปิดหน้าใหม่หรือย้อนกลับบนเครื่องที่ใช้ร่วมกันต้องซ่อนข้อมูลเสมอ
let idsHidden = true;

const NAME_PREFIXES = ['นางสาว', 'เด็กชาย', 'เด็กหญิง', 'ด.ช.', 'ด.ญ.', 'น.ส.', 'นาย', 'นาง'];

// เลขบัตร 11020019xxxxx, HN 540xxxx, ชื่อ นายส***** ใ*** (คงคำนำหน้าและอักษรแรกของแต่ละคำ)
function maskPatient(kind, value) {
    const s = String(value);
    if (kind === 'hn') return s.length <= 3 ? 'x'.repeat(s.length) : s.slice(0, 3) + 'x'.repeat(s.length - 3);
    if (kind === 'name') {
        const prefix = NAME_PREFIXES.find(p => s.startsWith(p)) || '';
        const hide = w => { const c = Array.from(w); return c.length ? c[0] + '*'.repeat(c.length - 1) : w; };
        return prefix + s.slice(prefix.length).split(' ').map(hide).join(' ');
    }
    return s.length <= 8 ? 'x'.repeat(s.length) : s.slice(0, 8) + 'x'.repeat(Math.min(5, s.length - 8));
}

function patientHtml(kind, value) {
    if (!value) return '-';
    return `<span class="patient-id" data-kind="${kind}" data-id="${escapeHtml(value)}">${escapeHtml(idsHidden ? maskPatient(kind, value) : value)}</span>`;
}
const patientIdHtml = id => patientHtml('id', id);
const hnHtml = hn => patientHtml('hn', hn);
const nameHtml = name => patientHtml('name', name);

function applyIdsHidden() {
    for (const el of document.querySelectorAll('.patient-id')) el.textContent = idsHidden ? maskPatient(el.dataset.kind, el.dataset.id) : el.dataset.id;
    for (const btn of document.querySelectorAll('[data-toggle-ids]')) {
        btn.setAttribute('aria-pressed', String(idsHidden));
        btn.setAttribute('aria-label', idsHidden ? 'แสดงข้อมูลผู้ป่วย' : 'ซ่อนข้อมูลผู้ป่วย');
        btn.title = btn.getAttribute('aria-label');
        btn.querySelector('i').className = 'ti ' + (idsHidden ? 'ti-eye' : 'ti-eye-off');
    }
}

document.addEventListener('click', e => {
    if (!e.target.closest('[data-toggle-ids]')) return;
    idsHidden = !idsHidden;
    applyIdsHidden();
});
document.addEventListener('DOMContentLoaded', applyIdsHidden);
window.addEventListener('pagehide', () => {
    idsHidden = true;
    applyIdsHidden();
});

// พิมพ์ในช่องค้นหา: กรองตารางที่แบ่งหน้าล่าสุดใหม่ (ไม่ดึงข้อมูลซ้ำ)
document.addEventListener('input', e => {
    if (e.target.id === 'tableSearch' && lastPaginated) paginateRows(...lastPaginated);
});

function orderResultLines(row) {
    return row.items.map(item => `[${item.code}] ${item.name} — ${item.value || '-'}`);
}

async function exportRows(button, rows, report, query) {
    if (button.id !== 'btnExportFull') {
        return rows.map(row => ({ ...row, cid: '', hn: '', ptname: '', lab_order_number: '' }));
    }
    if (!rows.length || !await uiConfirm('ส่งออกข้อมูลผู้ป่วยเต็ม', `ยืนยันส่งออก ${rows.length} ใบพร้อมข้อมูลระบุตัวบุคคลและบันทึกประวัติ`)) return [];
    try {
        const res = await postJson(`api/${report}.php`, {
            ...query, export_orders: JSON.stringify(rows.map(r => String(r.lab_order_number)))
        });
        if (res.success && res.data.length === rows.length && rows.every((row, i) =>
            ['lab_order_number', 'hn', 'cid', 'ptname'].every(key => row[key] === res.data[i][key]))) return rows;
    } catch { /* ระงับการดาวน์โหลดเมื่อยืนยันสิทธิ์หรือบันทึกประวัติไม่ได้ */ }
    uiAlert('ส่งออกไม่ได้', 'ตรวจสอบสิทธิ์และค้นหาข้อมูลใหม่', 'warning');
    return [];
}

// CSV ใส่ BOM ให้ Excel อ่านภาษาไทยถูก
function downloadCsv(filename, rows) {
    const cell = v => {
        let s = String(v ?? '');
        // เลขยาว (เช่น เลขบัตร 13 หลัก) ให้ Excel เก็บเป็นข้อความ ไม่กลายเป็น 1.23E+12
        if (/^\d{12,}$/.test(s)) s = '="' + s + '"';
        else if (/^[\s\u0000-\u001f]*[=+@\-＝＋＠－]|^[\t\r\n]/u.test(s)) s = "'" + s;
        return /[",\r\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
    };
    const csv = rows.map(r => r.map(cell).join(',')).join('\r\n');
    const blob = new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    a.click();
    URL.revokeObjectURL(a.href);
}

// ช่วงวันที่ (date_range.php): ช่องซ่อน #start_date / #end_date เป็น ค.ศ. ช่องที่เห็นเป็น พ.ศ.
function watchSearch(clear) {
    let sequence = 0;
    function reset() {
        const current = ++sequence;
        clear();
        return () => current === sequence;
    }
    for (const input of document.querySelectorAll('#start_date, #end_date, #lab_type, #selectLabType')) {
        input.addEventListener('change', reset);
    }
    return reset;
}

function initDateRange(defaultPreset = 'today') {
    const start = document.getElementById('start_date');
    const end = document.getElementById('end_date');
    const preset = document.getElementById('rangePreset');
    const iso = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    // setSelectedDates เขียนทั้งช่องซ่อน (ISO) และช่องที่เห็น (พ.ศ.)
    const setDate = (input, value) => tabler.Datepicker.getOrCreateInstance(document.getElementById(input.id + '_text')).setSelectedDates([value]);

    // เลือกวันที่เอง: ล้างช่องช่วงเวลา และไม่ให้วันเริ่มเลยวันสิ้นสุด
    for (const input of [start, end]) {
        document.getElementById(input.id + '_text').addEventListener('change.bs.datepicker', function () {
            if (start.value && end.value && start.value > end.value) {
                setDate(input === start ? end : start, input.value);
            }
            preset.tomselect.clear(true);
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }

    function applyPeriod() {
        if (!preset.value) return;
        const now = new Date();
        const y = now.getFullYear(), m = now.getMonth();
        let first = new Date(y, m, now.getDate()), last = new Date(first);
        switch (preset.value) {
            case 'week': first.setDate(first.getDate() - 6); break;
            case 'last30': first.setDate(first.getDate() - 29); break;
            case 'thisMonth':
            case 'previousMonth': {
                const mm = preset.value === 'previousMonth' ? m - 1 : m;
                first = new Date(y, mm, 1);
                last = new Date(y, mm + 1, 0);
                break;
            }
            case 'fiscal': {
                const fiscalStart = m < 9 ? y - 1 : y;
                first = new Date(fiscalStart, 9, 1);
                last = new Date(fiscalStart + 1, 8, 30);
                break;
            }
        }
        setDate(start, iso(first));
        setDate(end, iso(last));
        end.dispatchEvent(new Event('change', { bubbles: true }));
    }

    preset.tomselect.setValue(defaultPreset, true);
    applyPeriod();
    preset.addEventListener('change', applyPeriod);
}

// ใกล้หมดเวลาล็อกอิน: เตือนก่อน 1 นาทีพร้อมปุ่มใช้งานต่อ หมดแล้วพาไปหน้าล็อกอิน (วินาทีที่เหลือมาจาก nav.php)
(function () {
    const nav = document.getElementById('layout-navbar');
    if (!nav) return;
    const total = Number(nav.dataset.sessionRemaining);
    const warnAt = Math.min(60, total / 2); // ตั้งเวลาว่างไว้แค่ 1 นาทีก็ยังไม่เตือนทันทีที่เปิดหน้า
    let timer;
    let warned = false;
    function schedule(seconds) {
        clearTimeout(timer);
        const wait = warned ? seconds : seconds - warnAt;
        timer = setTimeout(check, Math.min(wait, 86400) * 1000);
    }
    async function warn() {
        warned = true;
        const stay = await uiConfirm('ใกล้หมดเวลาใช้งาน', 'ระบบจะออกจากระบบเองภายใน 1 นาที ข้อมูลที่ยังไม่บันทึกจะหาย', {
            confirmText: 'ใช้งานต่อ', cancelText: 'ปิด', icon: 'warning',
        });
        if (!stay) return;
        try {
            const { remaining } = await postJson('api/session_status.php');
            warned = remaining <= warnAt; // ชนเวลาสูงสุดของเซสชัน ต่อไม่ได้แล้ว
            schedule(remaining);
            if (warned) uiAlert('ต่อเวลาไม่ได้แล้ว', 'ครบเวลาใช้งานสูงสุดของการล็อกอินครั้งนี้ กรุณาบันทึกงานแล้วเข้าสู่ระบบใหม่', 'warning');
        } catch {
            check();
        }
    }
    async function check() {
        try {
            // ตรวจโดยไม่ต่ออายุ รวมถึงกรณีที่ใช้งานต่อในแท็บอื่น
            const response = await fetch('api/session_status.php', { cache: 'no-store' });
            if (response.status === 401) {
                window.location.replace('login.php?expired=1');
                return;
            }
            if (!response.ok) throw new Error();
            const { remaining } = await response.json();
            if (remaining > warnAt + 1) warned = false; // +1 เผื่อเศษวินาที
            else if (!warned) warn();
            schedule(remaining);
        } catch {
            window.location.replace('login.php');
        }
    }
    schedule(total);
    window.addEventListener('pageshow', event => { if (event.persisted) check(); });
})();

/** วันที่ NAP (พ.ศ. YYYYMMDD) => ค.ศ. Y-m-d: napToIso('25691015') => '2026-10-15' (ผิดรูปแบบ คืน null) */
function napToIso(napDate) {
    const s = String(napDate || '').trim();
    if (!/^\d{8}$/.test(s)) return null;
    const iso = String(Number(s.slice(0, 4)) - 543).padStart(4, '0') + '-' + s.slice(4, 6) + '-' + s.slice(6, 8);
    return isoToNap(iso) === s ? iso : null;
}

function isoToNap(isoDate) {
    const s = String(isoDate || '').trim();
    if (/^\d{8}$/.test(s)) return napToIso(s) ? s : '';
    if (!/^\d{4}-\d{2}-\d{2}$/.test(s)) return '';
    const date = new Date(s + 'T00:00:00Z');
    const year = Number(s.slice(0, 4));
    if (!year || year > 9456 || !Number.isFinite(date.getTime()) || date.toISOString().slice(0, 10) !== s) return '';
    return String(year + 543).padStart(4, '0') + s.slice(5, 7) + s.slice(8);
}

// '9 มิ.ย. 2569' จาก YYYY-MM-DD หรือ YYYYMMDD (พ.ศ. หรือ ค.ศ.) withTime = แสดงเวลาด้วย
function formatThaiDate(dateStr, withTime = false) {
    if (!dateStr || String(dateStr).trim() === '' || dateStr === '-' || dateStr === '0000-00-00') {
        return '-';
    }
    dateStr = String(dateStr).trim();
    const months = ["", "ม.ค.", "ก.พ.", "มี.ค.", "เม.ย.", "พ.ค.", "มิ.ย.", "ก.ค.", "ส.ค.", "ก.ย.", "ต.ค.", "พ.ย.", "ธ.ค."];
    
    if (/^\d{8}$/.test(dateStr)) {
        let y = parseInt(dateStr.substring(0, 4), 10);
        if (y < 2400) y += 543;
        let m = parseInt(dateStr.substring(4, 6), 10);
        let d = parseInt(dateStr.substring(6, 8), 10);
        if (!isoToNap(`${y - 543}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`)) return '-';
        let monthName = months[m];
        return `${d} ${monthName} ${y}`;
    }

    let parts = dateStr.split(/[\sT]+/);
    let dParts = parts[0].split(/[-/]/);
    if (dParts.length === 3) {
        let y = parseInt(dParts[0], 10);
        if (y < 2400) y += 543;
        let m = parseInt(dParts[1], 10);
        let d = parseInt(dParts[2], 10);
        if (!isoToNap(`${y - 543}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`)) return '-';
        let monthName = months[m];
        let timeStr = '';
        if (withTime && parts[1]) {
            let tParts = parts[1].split(':');
            if (tParts.length >= 2 && /^\d{1,2}:\d{2}(?::\d{2})?$/.test(parts[1])) {
                timeStr = ` ${tParts[0].padStart(2, '0')}:${tParts[1].padStart(2, '0')} น.`;
            }
        }
        return `${d} ${monthName} ${y}${timeStr}`;
    }

    return dateStr;
}

function statusBadge(status) {
    switch (status) {
        case 'sent':
            return '<span class="badge bg-success-lt"><i class="ti ti-circle-check fs-5" aria-hidden="true"></i>ส่งแล้ว</span>';
        case 'error':
            return '<span class="badge bg-danger-lt"><i class="ti ti-circle-x fs-5" aria-hidden="true"></i>มีปัญหา</span>';
        case 'cancelled':
            return '<span class="badge bg-secondary-lt"><i class="ti ti-ban fs-5" aria-hidden="true"></i>ยกเลิก</span>';
        case 'conflict':
            return '<span class="badge bg-warning-lt"><i class="ti ti-alert-triangle fs-5" aria-hidden="true"></i>มีผลเดิม</span>';
        default: // pending
            return '<span class="badge bg-warning-lt"><i class="ti ti-clock fs-5" aria-hidden="true"></i>ยังไม่ส่ง</span>';
    }
}

// REQUEST_APPROVED_STATUS: 1 รอ, 2 อนุมัติ, 3 ไม่อนุมัติ (คู่มือเขียน Y/N แต่ API ตอบตัวเลข)
function isNotApproved(item) {
    const s = String(item?.REQUEST_APPROVED_STATUS ?? '').trim().toUpperCase();
    return s === '3' || s === 'N' || s === 'ไม่อนุมัติ';
}

function isApproved(item) {
    return String(item?.REQUEST_APPROVED_STATUS ?? '').trim() === '2';
}
function isWaitingApproval(item) {
    return String(item?.REQUEST_APPROVED_STATUS ?? '').trim() === '1';
}

/** คำขอที่ถูกยกเลิก (LAB_STATUS = "ไม่ตรวจ") ไม่ต้องส่งผล */
function isCancelled(labStatus) {
    return String(labStatus ?? '').trim() === 'ไม่ตรวจ';
}

function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/** เครื่องหมายเตือนวันที่ตรวจในหน้าดูผล (DATE_FLAG จาก api/results.php) ชี้แล้วบอกว่าวัน เดือน หรือปีไม่ตรง วันที่รับแบบที่ formatThaiDate คืน ('7 ก.ค. 2569') */
function dateFlagBadge(flag, requestDate, resultDate) {
    if (!flag) return '';
    const request = requestDate.split(' '), result = resultDate.split(' ');
    const diff = ['วัน', 'เดือน', 'ปี'].filter((_, i) => request[i] !== result[i]).join('/');
    // ไม่รู้วันที่ส่งตรวจ ป้ายขึ้นเพราะวันที่ตรวจเป็นอนาคต (NapDate::resultFlag)
    const text = request.length < 3 ? 'วันที่ตรวจเป็นวันในอนาคต' : `${diff}ที่ตรวจไม่ตรงกับ${diff}ที่ส่งตรวจ`;
    return ` <span class="badge bg-${flag === 'year' ? 'danger' : 'warning'}-lt" role="img" aria-label="${text}" tabindex="0" data-bs-toggle="tooltip" data-bs-title="${text}"><i class="ti ti-alert-triangle fs-5" aria-hidden="true"></i></span>`;
}
// Tabler เปิด tooltip ให้เฉพาะที่มีตอนโหลดหน้า แถวตารางวาดทีหลังจึงผูกที่ body
document.addEventListener('DOMContentLoaded', () => new tabler.Tooltip(document.body, { selector: '[data-bs-toggle="tooltip"]' }));

// ผลการพิจารณาของใบ BC: notDetected = จำนวนรายการที่ตรวจไม่ได้
function bcDetectedBadge(notDetected) {
    return notDetected
        ? `<span class="badge bg-danger-lt">ตรวจไม่ได้ ${notDetected} รายการ</span>`
        : '<span class="badge bg-success-lt">ตรวจได้</span>';
}

/** badge "ไม่อนุมัติ" พร้อมเหตุผลใน tooltip (คืนค่าว่างถ้าอนุมัติ/ไม่ระบุ) */
function approvalBadge(item) {
    if (isWaitingApproval(item)) {
        return ' <span class="badge bg-warning-lt"><i class="ti ti-clock fs-5" aria-hidden="true"></i>รอการอนุมัติ</span>';
    }
    if (!isNotApproved(item)) return '';
    const remark = escapeHtml(item.REQUEST_APPROVED_REMARK || 'ดูเหตุผลในเว็บ NAPPLUS');
    return ` <span class="badge bg-danger-lt" title="${remark}"><i class="ti ti-ban fs-5" aria-hidden="true"></i>ไม่อนุมัติ</span>`;
}

// สีผล HIV: Negative/ตัวเลข < 0.90 เขียว, Inconclusive/0.90–0.99 เหลือง, Positive/>= 1.0 แดง
function renderHivResultBadge(val) {
    if (val === null || val === undefined || String(val).trim() === '' || val === '-' || String(val).trim().toUpperCase() === 'N/A') {
        return '<span class="badge bg-secondary-lt">-</span>';
    }
    const rawStr = String(val).trim();
    const lower = rawStr.toLowerCase();

    if (lower.includes('inconclusive') || lower.includes('borderline') || 
        lower.includes('equivocal') || lower.includes('ก้ำกึ่ง') || 
        lower.includes('รอตรวจซ้ำ') || lower.includes('re-test') || lower.includes('retest')) {
        return `<span class="badge bg-warning-lt"><i class="ti ti-circle" aria-hidden="true"></i>${escapeHtml(rawStr)}</span>`;
    }

    // ต้องตรวจ non-reactive ก่อน reactive
    if (lower.includes('non-reactive') || lower.includes('nonreactive') || 
        lower.includes('non reactive') || lower.includes('negative') || 
        lower.includes('nagative') || lower.includes('not detected') || 
        lower.includes('not-detected') || lower === 'neg' || lower === 'normal' || 
        lower.includes('ปกติ') || lower.includes('ผลลบ') || lower.includes('ไม่พบ')) {
        return `<span class="badge bg-success-lt"><i class="ti ti-circle" aria-hidden="true"></i>${escapeHtml(rawStr)}</span>`;
    }

    if (lower.includes('positive') || lower.includes('reactive') || 
        (lower.includes('detected') && !lower.includes('not')) || 
        lower === 'pos' || lower.includes('ผิดปกติ') || lower.includes('ผลบวก') || lower.includes('พบเชื้อ')) {
        return `<span class="badge bg-danger-lt"><i class="ti ti-circle" aria-hidden="true"></i>${escapeHtml(rawStr)}</span>`;
    }

    let cleanNumStr = rawStr.replace(/,/g, '').trim();
    let isLessThan = cleanNumStr.startsWith('<');
    let isGreaterThan = cleanNumStr.startsWith('>') || cleanNumStr.startsWith('>=');
    let numMatch = cleanNumStr.match(/([0-9]+(?:\.[0-9]+)?)/);

    if (numMatch) {
        let num = parseFloat(numMatch[1]);
        if (!isNaN(num)) {
            if (isLessThan && num <= 1.0) {
                return `<span class="badge bg-success-lt"><i class="ti ti-circle" aria-hidden="true"></i>${escapeHtml(rawStr)}</span>`;
            }
            if (isGreaterThan && num >= 1.0) {
                return `<span class="badge bg-danger-lt"><i class="ti ti-circle" aria-hidden="true"></i>${escapeHtml(rawStr)}</span>`;
            }
            if (num >= 0.90 && num < 1.00) {
                return `<span class="badge bg-warning-lt"><i class="ti ti-circle" aria-hidden="true"></i>${escapeHtml(rawStr)}</span>`;
            }
            if (num < 1.00) {
                return `<span class="badge bg-success-lt"><i class="ti ti-circle" aria-hidden="true"></i>${escapeHtml(rawStr)}</span>`;
            }
            if (num >= 1.00) {
                return `<span class="badge bg-danger-lt"><i class="ti ti-circle" aria-hidden="true"></i>${escapeHtml(rawStr)}</span>`;
            }
        }
    }

    return `<span class="badge bg-secondary-lt">${escapeHtml(rawStr)}</span>`;
}

// 'negative' | 'positive' | 'inconclusive' | 'none'
function getHivResultCategory(val) {
    if (val === null || val === undefined || String(val).trim() === '' || val === '-' || String(val).trim().toUpperCase() === 'N/A') {
        return 'none';
    }
    const rawStr = String(val).trim();
    const lower = rawStr.toLowerCase();

    if (lower.includes('inconclusive') || lower.includes('borderline') || 
        lower.includes('equivocal') || lower.includes('ก้ำกึ่ง') || 
        lower.includes('รอตรวจซ้ำ') || lower.includes('re-test') || lower.includes('retest')) {
        return 'inconclusive';
    }

    if (lower.includes('non-reactive') || lower.includes('nonreactive') || 
        lower.includes('non reactive') || lower.includes('negative') || 
        lower.includes('nagative') || lower.includes('not detected') || 
        lower.includes('not-detected') || lower === 'neg' || lower === 'normal' || 
        lower.includes('ปกติ') || lower.includes('ผลลบ') || lower.includes('ไม่พบ')) {
        return 'negative';
    }

    if (lower.includes('positive') || lower.includes('reactive') || 
        (lower.includes('detected') && !lower.includes('not')) || 
        lower === 'pos' || lower.includes('ผิดปกติ') || lower.includes('ผลบวก') || lower.includes('พบเชื้อ')) {
        return 'positive';
    }

    let cleanNumStr = rawStr.replace(/,/g, '').trim();
    let isLessThan = cleanNumStr.startsWith('<');
    let isGreaterThan = cleanNumStr.startsWith('>') || cleanNumStr.startsWith('>=');
    let numMatch = cleanNumStr.match(/([0-9]+(?:\.[0-9]+)?)/);

    if (numMatch) {
        let num = parseFloat(numMatch[1]);
        if (!isNaN(num)) {
            if (isLessThan && num <= 1.0) return 'negative';
            if (isGreaterThan && num >= 1.0) return 'positive';
            if (num >= 0.90 && num < 1.00) return 'inconclusive';
            if (num < 1.00) return 'negative';
            if (num >= 1.00) return 'positive';
        }
    }

    return 'none';
}

// เกณฑ์ปกติ BC: WBC 4,000–11,000/µL, Hb 12–16, Cr 0.6–1.2, Chol < 200, FBS 70–99, TG < 150, ALT 0–40
function getBcResultCategory(type, val) {
    if (val === null || val === undefined || String(val).trim() === '' || 
        String(val).trim() === '-' || String(val).trim().toUpperCase() === 'N/A' ||
        String(val).trim().toLowerCase() === 'null') {
        return 'none';
    }

    let cleanStr = String(val).replace(/,/g, '').trim();
    let numMatch = cleanStr.match(/([0-9]+(?:\.[0-9]+)?)/);
    if (!numMatch) return 'none';

    let num = parseFloat(numMatch[1]);
    if (isNaN(num)) return 'none';

    let t = String(type || '').toLowerCase().trim();
    switch (t) {
        case 'wbc':
        case 'item_5': {
            const k = num < 100 ? num * 1000 : num; // บาง รพ. เก็บเป็น ×10³ (6.87) บางที่เก็บเต็ม (6870)
            return (k >= 4000 && k <= 11000) ? 'normal' : 'abnormal';
        }
        case 'hb':
        case 'item_3':
            return (num >= 12.0 && num <= 16.0) ? 'normal' : 'abnormal';
        case 'cr':
        case 'creatinine':
        case 'item_78':
            return (num >= 0.6 && num <= 1.2) ? 'normal' : 'abnormal';
        case 'chol':
        case 'cholesterol':
        case 'item_102':
            return (num < 200) ? 'normal' : 'abnormal';
        case 'fbs':
        case 'item_600':
            return (num >= 70 && num <= 99) ? 'normal' : 'abnormal';
        case 'tg':
        case 'triglycerides':
        case 'item_103':
            return (num < 150) ? 'normal' : 'abnormal';
        case 'sgtp':
        case 'alt':
        case 'item_100':
            return (num >= 0 && num <= 40) ? 'normal' : 'abnormal';
        default:
            return 'normal';
    }
}

// เขียวปกติ แดงผิดปกติ เหลืองไม่มีค่า
function renderBcResultBadge(type, val) {
    let cat = getBcResultCategory(type, val);
    let rawStr = (val === null || val === undefined || String(val).trim() === '' || String(val).trim().toUpperCase() === 'N/A' || String(val).trim() === '-') ? 'N/A' : String(val).trim();

    if (cat === 'normal') {
        return `<span class="badge bg-success-lt" title="ปกติ"><i class="ti ti-circle" aria-hidden="true"></i>${escapeHtml(rawStr)}</span>`;
    } else if (cat === 'abnormal') {
        return `<span class="badge bg-danger-lt" title="ผิดปกติ"><i class="ti ti-circle" aria-hidden="true"></i>${escapeHtml(rawStr)}</span>`;
    } else {
        return `<span class="badge bg-warning-lt" title="ไม่มีค่า"><i class="ti ti-circle" aria-hidden="true"></i>N/A</span>`;
    }
}

// state ดู ACTION_BTN_STATES, attrs = data-* ของปุ่ม
function actionBtn(state, attrs) {
    const dataStr = Object.entries(attrs || {})
        .map(([k, v]) => `data-${k}="${String(v).replace(/"/g, '&quot;')}"`)
        .join(' ');

    const c = ACTION_BTN_STATES[state] || ACTION_BTN_STATES.send;
    return `<button class="btn btn-sm gap-1 text-nowrap ${c.cls} ${c.btn}" ${c.disabled ? 'disabled' : ''} ${dataStr}>
        <i class="ti ${c.icon} fs-4" aria-hidden="true"></i>${c.label}
    </button>`;
}

/** สถานะปุ่ม: cls = hook class (หน้าเพจใช้ .btn-action-send/.btn-action-retry จับ click), btn = สีปุ่มของธีม */
const ACTION_BTN_STATES = {
    send:  { cls: 'btn-action-send',  btn: 'btn-primary',         icon: 'ti-send',         label: 'ส่งผล',    disabled: false },
    done:  { cls: 'btn-action-done',  btn: 'btn-outline-success', icon: 'ti-circle-check', label: 'ส่งแล้ว',  disabled: true  },
    error: { cls: 'btn-action-error', btn: 'btn-danger',          icon: 'ti-circle-x',     label: 'ส่งไม่ได้', disabled: true  },
    retry: { cls: 'btn-action-retry', btn: 'btn-warning',         icon: 'ti-refresh',      label: 'ส่งผลอีกครั้ง',  disabled: false },
    more:  { cls: 'btn-action-send',  btn: 'btn-outline-primary', icon: 'ti-plus',         label: 'ส่งเพิ่ม',  disabled: false },
    remark: { cls: 'btn-action-send', btn: 'btn-outline-primary', icon: 'ti-device-floppy', label: 'บันทึก', disabled: false },
    edit:  { cls: 'btn-action-send',  btn: 'btn-warning',         icon: 'ti-edit',         label: 'แก้ไข',  disabled: false },
};

// ช่องกรอกสาเหตุที่ตรวจไม่ได้ในตารางหน้าส่งผล (หน้าฟัง input แล้วหาใบจาก data-remark)
function remarkInput(requestId, value) {
    return `<input type="text" class="form-control form-control-sm" maxlength="300" placeholder="กรอกสาเหตุ" aria-label="สาเหตุที่ตรวจไม่ได้ ของใบ ${escapeHtml(requestId)}" data-remark="${escapeHtml(requestId)}" value="${escapeHtml(value)}">`;
}

// เปลี่ยนสถานะปุ่มเดิมในแถว
function setActionBtnState(btn, state) {
    btn = toEl(btn);
    const c = ACTION_BTN_STATES[state] || ACTION_BTN_STATES.send;
    btn.className = 'btn btn-sm gap-1 text-nowrap ' + c.cls + ' ' + c.btn;
    btn.disabled = c.disabled;
    btn.innerHTML = `<i class="ti ${c.icon} fs-4" aria-hidden="true"></i>${c.label}`;
}
