const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');

function page(name, apiCall) {
    const nodes = {};
    let exportUrl;
    const element = id => nodes[id] ??= { style: {}, value: '', getContext() {} };
    const document = {
        getElementById: element, querySelector: element, addEventListener() {},
        body: { appendChild() {}, removeChild() {} },
        createElement: () => ({ click() { exportUrl = this.href; } })
    };
    const source = readFileSync(require.resolve(`../templates/${name}.php`), 'utf8');
    const context = {
        document, URLSearchParams, Chart: class { destroy() {} }, formatDate: String, formatPriority: String,
        showError(message) { if (message) assert.fail(message); }, showSuccess() {},
        apiCall: url => apiCall(new URL(url, 'https://example.test'))
    };
    vm.runInNewContext(source.split('<script>').at(-1).split('</script>')[0], context);
    return { context, element, exported: () => new URL(exportUrl, 'https://example.test').searchParams };
}

test('party report shows all 51 trucks on both pages and exports the displayed filters', async () => {
    const requests = [];
    const { context, element, exported } = page('reports', ({ searchParams: params }) => {
        requests.push(params);
        const offset = Number(params.get('offset'));
        return {
            data: Array(offset ? 1 : 50).fill({
                company_name: 'Fixture', ordered_trucks: 1, dispatched_trucks: 0, pending_trucks: 1
            }),
            pagination: { total: 51, limit: 50, offset }, filters: { company_id: 7 },
            totals: { ordered_trucks: 51, dispatched_trucks: 0, pending_trucks: 51 }
        };
    });
    element('reportStartDate').value = element('reportEndDate').value = '2026-10-01';
    element('reportParty').value = '12';
    await context.loadReport();
    assert.equal(element('grandTotalOrdered').textContent, 51);
    element('reportParty').value = '13';
    await context.loadReport(1);
    assert.equal(element('grandTotalOrdered').textContent, 51);
    assert.match(element('companyTables').innerHTML, /1 order on this page/);
    assert.equal(requests[1].get('offset'), '50');
    assert.equal(requests[1].get('party_id'), '12');
    await context.exportReport('xlsx');
    assert.equal(exported().get('party_id'), '12');
    assert.equal(exported().get('company_id'), '7');
    assert.equal(exported().has('offset'), false);
});

test('pending rows and cards keep the same applied filters across pages', async () => {
    const calls = [];
    const { context, element } = page('analytics-pending', ({ pathname, searchParams }) => {
        calls.push(searchParams);
        if (pathname === '/api/orders') {
            return { data: [], pagination: { total: 51, limit: 50, offset: Number(searchParams.get('offset')) } };
        }
        return { data: { summary: { total_pending: 51 }, priority_breakdown: [], company_breakdown: [], urgent_orders: [] } };
    });
    element('filterPriority').value = 'urgent';
    element('filterAge').value = 'week';
    context.loadAnalytics();
    element('filterAge').value = 'old';
    await context.changePage(2);
    assert.equal(calls.length, 4);
    for (const params of calls) {
        assert.equal(params.get('priority'), 'urgent');
        assert.equal(params.get('age'), 'week');
    }
    assert.equal(calls[2].get('status'), 'pending,partial');
    assert.equal(calls[2].get('offset'), '50');
    assert.match(element('pagination').innerHTML, /Page 2 of 2/);
    assert.match(element('pendingSummary').innerHTML, />51</);
});
