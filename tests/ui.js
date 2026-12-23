'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const events = {};
const context = vm.createContext({
    document: { getElementById: () => null, querySelector: () => null, addEventListener() {}, querySelectorAll: () => [] },
    window: { addEventListener(name, fn) { events[name] = fn; } },
    localStorage: { getItem: () => '1' }
});
const run = script => vm.runInContext(script, context);
run(fs.readFileSync(__dirname + '/../public/assets/js/app.js', 'utf8'));
assert.equal(run('idsHidden'), true);
assert.equal(context.maskPatient('hn', 'AA'), 'xx');
assert.equal(context.maskPatient('id', 'demo'), 'xxxx');
run('idsHidden = false');
events.pagehide();
assert.equal(run('idsHidden'), true);

const demo = { hn: 'demo', cid: 'demo', ptname: 'demo', lab_order_number: 'demo' };
let csv;
context.Blob = class { constructor(parts) { csv = parts[0]; } };
context.document.createElement = () => ({ click() {} });
context.URL = { createObjectURL() {}, revokeObjectURL() {} };
context.downloadCsv('test', [['=demo', ' +demo', '@demo', 'a"b']]);
assert.equal(csv.slice(1), "'=demo,' +demo,'@demo,\"a\"\"b\"");

let cleared = 0;
const reset = context.watchSearch(() => cleared++);
const first = reset();
const latest = reset();
assert.equal(cleared, 2);
assert.equal(first(), false);
assert.equal(latest(), true);

// ใช้ฟังก์ชันของหน้าจริงก่อนส่วนผูกตาราง โดยไม่เรียกเครือข่าย
context.window.PAGE = { notReported: 'รอผล', bcItems: { wbc: 'WBC' } };
context.document.addEventListener = (name, fn) => { if (name === 'DOMContentLoaded') fn(); };
context.initDateRange = () => {};
const bc = fs.readFileSync(__dirname + '/../public/assets/js/bc_send.js', 'utf8');
run(bc.slice(0, bc.indexOf('    function updateBcKpiSummary')) + 'globalThis.batch = canSendAll; globalThis.bcActions = actionsHtml; globalThis.bcDate = dateHtml; });');
const pending = { SEND_VERSION: 'demo', raw_status: 'รอตรวจ', remark: '' };
assert.equal(context.batch(pending), false);
assert.equal(context.batch({ ...pending, wbc: 'รอผล' }), false);
assert.equal(context.batch({ ...pending, wbc: '2' }), true);
assert.equal(context.batch({ ...pending, wbc: '2', matchError: 'หยุด' }), false);

assert.equal(context.isoToNap('2099-02-30'), '');
assert.equal(context.napToIso('26420230'), null);
assert.equal(context.isoToNap('26390229'), '26390229');
assert.equal(context.formatThaiDate('26420230'), '-');

for (const [value, category] of [['ผิดปกติ', 'positive'], ['ไม่พบเชื้อ', 'negative'], ['Negative / Positive', 'unknown'], ['test 1', 'unknown'], ['0.90', 'inconclusive'], ['Non-reactive', 'negative']]) {
    assert.equal(context.getHivResultCategory(value), category);
}
assert.match(context.renderHivResultBadge('ผิดปกติ'), /bg-danger-lt/);
assert.match(context.renderHivResultBadge('Positive / Negative'), /ตรวจสอบผล/);

// ช่องวันที่ตรวจ: มีวันเดียวเป็นข้อความ หลายวันเป็นตัวเลือก วันเดิมที่ผิดยังแสดงแต่ไม่ใช่วันที่เซิร์ฟเวอร์ให้ส่ง
assert.doesNotMatch(context.testDateHtml('demo', { 25690705: 'ส่งตรวจ' }, '25690705'), /<select/);
assert.equal((context.testDateHtml('demo', { 25690705: 'ส่งตรวจ', 25690707: 'สั่งแล็บ' }, '25690707').match(/<option/g)).length, 2);
assert.match(context.testDateHtml('demo', { 25690705: 'ส่งตรวจ' }, '27840705'), /value="27840705" selected/);
assert.doesNotMatch(context.testDateHtml('"><b>', { 25690705: '<b>', 25690707: 'x' }, '25690705'), /<b>/);
context.window.PAGE.canEdit = true;
const sentBc = { SEND_VERSION: 'demo', raw_status: 'ตรวจ', remark: '', napRemarks: '', napDate: '25690707', napValues: { WBC: '1' }, wbc: '2', REQUEST_DATE: '25690705', DATES: { 25690705: 'ส่งตรวจ', 25690707: 'สั่งแล็บ' } };
assert.match(context.bcActions(sentBc), /data-edit/);
const moved = context.bcActions({ ...sentBc, testDate: '25690705' });
assert.match(moved, /บันทึก/);
assert.doesNotMatch(moved, /data-edit/); // แก้ผลใช้วันเดิม ต้องบันทึกวันที่ก่อน
assert.match(context.bcDate(sentBc), /<select/);
assert.doesNotMatch(context.bcDate({ ...sentBc, SEND_VERSION: '' }), /<select/);
context.window.PAGE.canEdit = false;
assert.doesNotMatch(context.bcDate(sentBc), /<select/);

const stats = fs.readFileSync(__dirname + '/../public/assets/js/stats.js', 'utf8');
const loadFilters = stats.slice(0, stats.indexOf('    let lastChartData'));
run(loadFilters + `
    globalThis.statusFor = (rows, key) => {
        activeFilter = key;
        rawDataList = rows;
        rawLabItemsSummary = [{ code: 'demo', category_code: 'hiv' }];
        return filterRows(key).rows.map(rowStatus).join(',');
    };
});`);
const mixed = { matched_lab_codes: 'demo', states: { all: 'pending', hiv: 'sent', bc: 'pending' } };
const unknown = { states: { all: 'unknown', bc: 'unknown' } };
for (const [key, want] of [['hiv-sent','sent'], ['bc-pending','pending'], ['all-pending','pending'],
    ['bc-unknown','unknown'], ['item-demo','sent'], ['all-total','pending,unknown'], ['hiv-pending','']]) {
    assert.equal(context.statusFor([mixed, unknown], key), want);
}

async function checkExports() {
    const [row] = await context.exportRows({}, [demo]);
    assert.equal(Object.values(row).join(''), '');
    assert.equal(demo.cid, 'demo');

    const full = { id: 'btnExportFull' };
    let calls = 0;
    context.uiAlert = () => {};
    context.uiConfirm = async () => false;
    context.postJson = async () => { calls++; return { success: true, data: [demo] }; };
    assert.equal((await context.exportRows(full, [demo], 'stats', {})).length, 0);
    assert.equal(calls, 0);
    context.uiConfirm = async () => true;
    assert.equal((await context.exportRows(full, [demo], 'stats', {}))[0].hn, 'demo');
    assert.equal(calls, 1);
    context.postJson = async () => ({ success: true, data: [{ ...demo, hn: 'changed' }] });
    assert.equal((await context.exportRows(full, [demo], 'stats', {})).length, 0);
    context.postJson = async () => { throw new Error('denied'); };
    assert.equal((await context.exportRows(full, [demo], 'stats', {})).length, 0);
}
checkExports().then(() => console.log('UI checks passed')).catch(err => {
    console.error(err);
    process.exitCode = 1;
});
