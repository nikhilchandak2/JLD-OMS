const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');

function page(respond) {
    const nodes = {};
    const calls = [];
    const element = id => nodes[id] ??= {
        style: {}, addEventListener(type, fn) { this[type] = fn; }
    };
    element('filterStartDate').value = '2026-01-01';
    element('filterEndDate').value = '2026-01-31';
    Object.assign(element('filterActivity'), { value: 'active', selectedOptions: [{ text: 'Active' }] });
    const document = { getElementById: element, addEventListener(type, fn) { this[type] = fn; } };
    const template = readFileSync(require.resolve('../templates/analytics-parties.php'), 'utf8');
    vm.runInNewContext(template.split('<script>')[1].split('</script>')[0], {
        document, URLSearchParams,
        apiCall(path) {
            const url = new URL(path, 'https://example.test');
            calls.push(url);
            return respond(url.searchParams);
        },
        formatDate: date => date ?? '—',
        escapeHtml: text => text.replaceAll('<', '&lt;').replaceAll('>', '&gt;'),
        showError(message) { element('error-container').textContent = message; }
    });
    const submit = () => element('partyFilters').submit({ preventDefault() {} });
    return { element, calls, load: document.DOMContentLoaded, submit };
}

function result(total, offset = 0, active = true) {
    const row = {
        name: 'Party <A>', total_orders: active ? 2 : 0, total_trucks: active ? 6 : 0,
        pending_orders: active ? 1 : 0, last_order_date: active ? '2026-01-15' : null
    };
    return { success: true, data: {
        parties: Array(Math.min(total - offset, 50)).fill(row),
        pagination: { total, offset, limit: 50, has_more: offset + 50 < total },
        summary: {
            total_parties: total, active_parties: active ? total : 0, inactive_parties: active ? 0 : total,
            total_orders: total * row.total_orders, total_trucks: total * row.total_trucks,
            pending_orders: total * row.pending_orders, avg_orders_per_party: row.total_orders
        },
        top_parties: active && total ? [row] : [],
        activity_distribution: { one_to_four: active ? total : 0, high: 0, inactive: active ? 0 : total }
    }};
}

test('only analytics is requested, pages retain applied filters and a new selection resets the offset', async () => {
    const { element, calls, load, submit } = page(params => params.get('activity') === 'inactive'
        ? result(1, 0, false) : result(51, Number(params.get('offset'))));
    await load();
    assert.equal(calls.length, 1);
    assert.match(element('partyRows').innerHTML, /Party &lt;A&gt;/);
    assert.match(element('topPartiesChart').innerHTML, /Party &lt;A&gt;/);
    assert.match(element('activityChart').innerHTML, /<strong>51<\/strong>/);
    element('filterStartDate').value = '2026-01-20';
    Object.assign(element('filterActivity'), { value: 'inactive', selectedOptions: [{ text: 'Inactive' }] });
    await element('nextPage').onclick();
    assert.equal(calls[1].searchParams.get('activity'), 'active');
    assert.equal(calls[1].searchParams.get('start_date'), '2026-01-01');
    assert.match(element('appliedPeriod').textContent, /2026-01-01.*Active/);
    assert.match(element('partiesSummary').innerHTML, />102</);
    assert.equal(element('pageNumber').textContent, 'Page 2 of 2');
    assert.equal(element('nextPage').disabled, true);
    await submit();
    assert.deepEqual(calls.map(url => url.pathname), Array(3).fill('/api/analytics/parties'));
    assert.deepEqual(calls.map(url => url.searchParams.get('offset')), ['0', '50', '0']);
    assert.equal(calls[2].searchParams.get('activity'), 'inactive');
    assert.equal(calls[2].searchParams.get('start_date'), '2026-01-20');
    assert.match(element('partyRows').innerHTML, /—.*\s+.*Inactive/s);
    assert.match(element('topPartiesChart').innerHTML, /No orders/);
    assert.equal(element('pagination').hidden, true);
});

test('an obsolete response cannot replace empty results, and failures hide earlier data', async () => {
    let resolve;
    const { load, submit, element, calls } = page(params => {
        if (params.get('activity') === 'active') return new Promise(done => { resolve = done; });
        if (params.get('activity') === 'high') return result(0);
        throw new Error('Unavailable');
    });
    const initial = load();
    element('filterActivity').value = 'high';
    await submit();
    resolve(result(51));
    await initial;
    assert.equal(element('noParties').hidden, false);
    assert.equal(element('partyCharts').hidden, true);
    assert.equal(element('partyResults').hidden, false);
    element('filterActivity').value = '';
    await submit();
    assert.equal(element('error-container').textContent, 'Unavailable');
    assert.equal(element('partyResults').hidden, true);
    assert.equal(element('loading').style.display, 'none');
    element('filterStartDate').value = '2026-02-01';
    await submit();
    assert.match(element('error-container').textContent, /start date/);
    assert.equal(calls.length, 3);
});
