// Run with node --test tests/payroll-run.test.cjs. No browser or live payroll endpoint required.
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const script = readFileSync(require.resolve('../public/js/payroll.js'), 'utf8');

async function openRun(status, stale = false) {
    const events = {};
    const on = (name, fn) => { events[name] = fn; };
    const window = { PAYROLL_PAGE: 'run-detail', PAYROLL_RUN_ID: 3, addEventListener: on };
    const calls = [], errors = [];
    const controls = { runLinesTable: { addEventListener: on }, btnProcess: {}, btnLock: {}, runUnsaved: { hidden: true }, runTotals: { innerHTML: '' } };
    const page = { window, calls, errors, controls, events };
    const tbody = { innerHTML: '' };
    const document = {
        addEventListener: on,
        getElementById: id => controls[id],
        querySelector: selector => selector.endsWith('tbody') ? tbody : null,
        querySelectorAll: () => [],
    };
    const worker = { employee_id: 7, overtime_hours: 0, lop_days: 0 };
    const run = { status, attendance_stale: stale, period_year: 2026, period_month: 10, lines: status === 'draft' ? [] : [worker] };
    async function apiCall(url, opts = {}) {
        const body = opts.body && JSON.parse(opts.body);
        calls.push([opts.method || 'GET', url, body]);
        if (page.offline) throw Error('Offline');
        if (url.endsWith('/process')) Object.assign(run, { status: 'processed', attendance_stale: false, lines: [worker] });
        if (url.endsWith('/lock')) run.status = 'locked';
        return { data: run };
    }
    vm.runInNewContext(script, {
        window, document, apiCall, confirm: () => true, escapeHtml: String,
        showSuccess() {}, showError(message) { if (message) errors.push(message); },
    });
    await events.DOMContentLoaded();
    assert.deepEqual(errors, []);
    return page;
}

test('an empty draft opens without a write; only explicit processing creates lines', async () => {
    const page = await openRun('draft');
    await page.window.payrollLockRun();
    assert.deepEqual(page.calls, [['GET', '/api/payroll/runs/3', undefined]]);
    assert.equal(page.controls.btnLock.disabled, true);
    await page.window.payrollProcessRun();
    assert.deepEqual(page.calls[1], ['POST', '/api/payroll/runs/3/process', { lines: [] }]);
    assert.equal(page.controls.btnLock.disabled, false);
});

test('stale attendance prevents locking until the run is recalculated', async () => {
    const page = await openRun('processed', true);
    assert.equal(page.controls.btnLock.disabled, true);
    assert.equal(page.controls.runUnsaved.hidden, false);
    await page.window.payrollLockRun();
    assert.equal(page.calls.length, 1);
    page.offline = true;
    await page.window.payrollProcessRun();
    assert.deepEqual(page.errors, ['Offline']);
    assert.equal(page.controls.btnLock.disabled, true);
    page.offline = false;
    await page.window.payrollProcessRun();
    assert.equal(page.calls[2][1], '/api/payroll/runs/3/process');
    assert.equal(page.controls.runUnsaved.hidden, true);
    assert.equal(page.controls.btnLock.disabled, false);
    await page.window.payrollLockRun();
    assert.equal(page.calls[3][1], '/api/payroll/runs/3/lock');
    assert.equal(page.controls.btnProcess.disabled, true);
    assert.equal(page.controls.btnLock.disabled, true);
});

test('run totals render as four separate columns', async () => {
    const page = await openRun('processed');
    const html = page.controls.runTotals.innerHTML;
    assert.equal((html.match(/class="col-md-3"/g) || []).length, 4);
    assert.equal((html.match(/<div/g) || []).length, (html.match(/<\/div>/g) || []).length);
});
