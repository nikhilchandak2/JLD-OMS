const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const source = readFileSync(require.resolve('../public/js/data-as-of-banner.js'), 'utf8');

function banner(feedKey, companyId) {
    return {
        dataset: { feedKey, mode: companyId ? 'company' : 'group', companyId },
        status: {}, message: {}, open: false,
        querySelector(selector) { return selector === 'summary span' ? this.status : this.message; },
        setAttribute(name, value) { this[name] = value; },
        getAttribute(name) { return this.dataset[name.slice(5).replace(/-(.)/g, (_, c) => c.toUpperCase())]; },
    };
}

function setup(pathname, banners, reply) {
    const window = { location: { pathname } };
    const document = { readyState: 'loading', addEventListener() {}, querySelectorAll: () => banners };
    const calls = [];
    async function apiCall(path) {
        calls.push(path);
        return { data: reply(path) };
    }
    vm.runInNewContext(source, { document, window, apiCall, URLSearchParams });
    return { refresh: window.DataAsOfBanner.hydrateAll, calls };
}

test('dispatch requests one group snapshot and shows a compact warning without losing detail', async () => {
    const ledger = banner('ledger');
    const dispatch = banner('dispatch_day_file');
    const { calls, refresh } = setup('/dispatch', [ledger, dispatch], () => ({
        ledger: { state: 'missing', tone: 'stale', message: 'Ledger has not been uploaded yet.' },
        dispatch_day_file: { state: 'missing_entity', tone: 'stale', message: 'Missing West', as_of: '2026-12-18 12:00:00', stamp: '18 Dec 2026, 12:00' }
    }));
    await refresh();
    assert.deepEqual(calls, ['/api/data-feeds/as-of?group=1&both=1']);
    assert.equal(ledger.status.textContent, 'Ledger: No upload · Not live');
    assert.equal(ledger.open, false);
    assert.match(dispatch.status.textContent, /Incomplete.*18 Dec 2026, 12:00 IST.*Not live/);
    assert.equal(dispatch.message.textContent, 'Missing West');
});

test('duplicate ledger indicators share one request; a failed refresh is not shown as a missing file', async () => {
    const ledger = banner('ledger');
    let fail = false;
    const { calls, refresh } = setup('/admin/credit-approvals/5', [ledger, banner('ledger')], () => {
        if (fail) throw Error('Network error');
        return { state: 'fresh', tone: 'fresh', as_of: '2026-12-18 09:00:00', stamp: '18 Dec 2026, 09:00', message: 'Fresh. Not live.' };
    });
    await refresh();
    assert.equal(calls.length, 1);
    assert.match(ledger.status.textContent, /09:00 IST/);
    assert.equal(ledger.open, false);
    fail = true;
    await refresh();
    assert.equal(calls.length, 2);
    assert.equal(ledger.open, true);
    assert.equal(ledger['data-state'], 'unavailable');
    assert.equal(ledger.status.textContent, 'Ledger: Update time unavailable · Not live');
});

test('a company-only request keeps its scope and late credit data expands on order entry', async () => {
    const ledger = banner('ledger', '17');
    const { calls, refresh } = setup('/orders/new', [ledger], () => ({
        state: 'late', tone: 'late', message: 'Past deadline. Not live.'
    }));
    await refresh();
    assert.deepEqual(calls, ['/api/data-feeds/as-of?feed_key=ledger&group=0&company_id=17']);
    assert.equal(ledger.open, true);
    assert.equal(ledger.message.textContent, 'Past deadline. Not live.');
});
