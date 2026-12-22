const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { existsSync, readFileSync } = require('node:fs');
const vm = require('node:vm');

const xampp = 'C:\\xampp\\php\\php.exe';
const php = process.env.PHP_BINARY || (existsSync(xampp) ? xampp : 'php');

function render(template, role = 'admin') {
    const html = execFileSync(php, ['-n', '-r', `
        require $argv[3];
        $user = ['role' => $argv[2]];
        $csrf_token = 'test-only';
        $active_company = ['id' => 7, 'name' => 'A & B'];
        $can_ack_accounts = in_array($user['role'], ['admin', 'accounts'], true);
        $can_create_accounts = in_array($user['role'], ['admin', 'dispatch', 'order_processing', 'accounts'], true);
        $review_page = 1;
        $review_limit = 20;
        $invoice_review = ['total' => 0, 'rows' => []];
        include $argv[1];
    `, require.resolve('../templates/' + template + '.php'), role,
    require.resolve('../src/Services/DataFeedPolicy.php')], { encoding: 'utf8' });
    assert.equal(html.match(/^(?:Fatal error|Warning|Notice):.*$/m)?.[0], undefined);
    for (const [, script] of html.matchAll(/<script>([\s\S]*?)<\/script>/g)) {
        new vm.Script(script, { filename: template });
    }
    return html;
}

test('dispatch queue is scannable, hides outstanding, and leaves dispatch to Busy invoices', () => {
    const html = render('dispatch-dashboard');
    assert.match(html, /Overdue and urgent orders come first/);
    assert.match(html, /id="queueSearch"/);
    assert.match(html, /Upload the Busy invoice to record dispatch/);
    assert.doesNotMatch(html, /Record dispatch/);
    assert.doesNotMatch(html, /Party Outstanding/);
    assert.doesNotMatch(html, /Over credit limit/);
    assert.match(html, /data-as-of-banner|data-feed-key|ledger/);
    assert.match(html, /id="busyUploadModal"/);
    const script = html.match(/<script>([\s\S]*?)<\/script>/)[1];
    const nodes = {
        queueSearch: { value: '', addEventListener() {} },
        queueTable: {},
        emptyState: { style: {}, textContent: '' },
        loading: { style: {} },
        summaryCards: { hidden: true },
        cardPending: {}, cardPartial: {}, cardTrucksRemaining: {}, cardDispatchedToday: {},
        busyUploadForm: { addEventListener() {} },
    };
    const tbody = { innerHTML: '' };
    const context = {
        document: {
            getElementById: id => nodes[id],
            querySelector: sel => sel === '#queueTable tbody' ? tbody : null,
            addEventListener() {},
            querySelectorAll: () => [],
        },
        formatDate: day => day.split('-').reverse().join('/'),
        escapeHtml: text => String(text).replaceAll('<', '&lt;').replaceAll('>', '&gt;'),
        omsToday: () => '2026-12-19',
        apiCall: async () => ({ data: { summary: {}, orders: [] } }),
        window: { location: { hash: '' } },
        bootstrap: { Modal: function () { this.show = () => {}; } },
    };
    vm.runInNewContext(script + `
        queueOrders = ${JSON.stringify([
            { id: 3, order_no: 'N-3', party_name: 'Later', product_name: 'Clay', remaining_trucks: 1, order_qty_trucks: 2,
              total_dispatched: 1, scheduled_dispatch_date: '2026-12-22', priority: 'normal', status: 'partial',
              credit_gate_status: 'cleared', age_days: 4, company_name: 'A & B', order_date: '2026-12-01' },
            { id: 1, order_no: 'O-1', party_name: '<Party>', product_name: 'Clay', remaining_trucks: 2, order_qty_trucks: 2,
              total_dispatched: 0, scheduled_dispatch_date: '2026-12-17', priority: 'normal', status: 'pending',
              credit_gate_status: 'cleared', age_days: 8, company_name: 'A & B', order_date: '2026-12-02' },
            { id: 2, order_no: 'U-2', party_name: 'Today', product_name: 'Clay', remaining_trucks: 1, order_qty_trucks: 1,
              total_dispatched: 0, scheduled_dispatch_date: '2026-12-19', priority: 'urgent', status: 'pending',
              credit_gate_status: 'cleared', age_days: 1, company_name: 'A & B', order_date: '2026-12-18' },
        ])};
        renderDispatchQueue();
    `, context);
    const rows = tbody.innerHTML;
    assert.match(rows, /O-1[\s\S]*U-2[\s\S]*N-3/);
    assert.match(rows, /Overdue · 17\/12\/2026/);
    assert.match(rows, /Due today/);
    assert.match(rows, /Due 22\/12\/2026/);
    assert.match(rows, /&lt;Party&gt;/);
    assert.match(rows, /View/);
    assert.doesNotMatch(rows, /Record dispatch/);
    context.document.getElementById('queueSearch').value = 'today';
    context.renderDispatchQueue();
    assert.match(tbody.innerHTML, /U-2/);
    assert.doesNotMatch(tbody.innerHTML, /O-1/);
});

test('Busy invoice pages offer a manual map besides remap', () => {
    const daily = render('dispatch-daily');
    assert.match(daily, /id="remapUnmappedBtn"/);
    assert.match(daily, /id="manualMapModal"/);
    assert.match(daily, /\/js\/busy-invoice-map\.js/);
    assert.match(daily, /openManualMap/);
    const invoices = render('dispatch-invoices');
    assert.match(invoices, /id="manualMapModal"/);
    assert.match(invoices, /openManualMap/);
});

test('invoice review stays read-only and no longer asks for a handover packet', () => {
    const html = render('dispatch-handoffs', 'accounts');
    assert.match(html, /Invoice review/);
    assert.match(html, /No invoices need review/);
    assert.doesNotMatch(html, /accOrderNo|Sales → Dispatch|Create packet/);
});

test('history shows the order-number filter and keeps entry away from the queue', () => {
    const html = render('dispatch-history', 'entry');
    assert.match(html, /id="filterOrderNo"/);
    assert.match(html, /Order number/);
    const content = html.slice(html.indexOf('<h1'));
    assert.doesNotMatch(content, /href="\/dispatch(?:["?#]|\/handoffs)/);
});
