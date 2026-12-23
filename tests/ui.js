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
console.log('UI checks passed');

const demo = { hn: 'demo', cid: 'demo', ptname: 'demo', lab_order_number: 'demo' };
context.exportRows({}, [demo]).then(([row]) => {
    assert.equal(Object.values(row).join(''), '');
    assert.equal(demo.cid, 'demo');
});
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
