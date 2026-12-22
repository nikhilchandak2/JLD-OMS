const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { existsSync } = require('node:fs');
const vm = require('node:vm');

const xampp = 'C:\\xampp\\php\\php.exe';
const php = process.env.PHP_BINARY || (existsSync(xampp) ? xampp : 'php');

// Render just the template, without the application bootstrap, session or database.
function render(template, role = 'admin', company = 7) {
    const html = execFileSync(php, ['-n', '-r', `
        require $argv[4];
        $user = ['role' => $argv[2]];
        $csrf_token = 'test-only';
        $active_company = $argv[3] ? ['id' => (int)$argv[3], 'name' => 'A & B'] : null;
        $can_ack_accounts = in_array($user['role'], ['admin', 'accounts'], true);
        $review_page = 2;
        $review_limit = 20;
        $invoice_review = ['total' => 41, 'rows' => [['invoice_no' => 'INV<21>']]];
        include $argv[1];
    `, require.resolve('../templates/' + template + '.php'), role, String(company),
    require.resolve('../src/Services/DataFeedPolicy.php')], { encoding: 'utf8' });
    assert.equal(html.match(/^(?:Fatal error|Warning|Notice):.*$/m)?.[0], undefined);
    for (const [, script] of html.matchAll(/<script>([\s\S]*?)<\/script>/g)) {
        new vm.Script(script, { filename: template });
    }
    return html;
}

test('dashboard metrics are native links to the matching order and fleet lists', () => {
    const html = render('dashboard');
    assert.match(html, /A &amp; B/);
    const links = [...html.matchAll(/<a [^>]*href="([^"]+)"[^>]*>([\s\S]*?)<\/a>/g)];
    for (const [label, path] of Object.entries({
        'Total Orders': '/orders',
        'Pending Orders': '/orders?status=pending,partial',
        'Active Vehicles': '/vehicles',
        "Today's Trips": '/trips',
        'Live Vehicle Tracking': '/tracking',
        'Dispatch Queue': '/dispatch',
        'Invoice review': '/dispatch/handoffs#invoice-review',
        'Credit approvals': '/admin/credit-approvals',
    })) {
        assert.equal(links.find(([, , body]) => body.includes(label))?.[1], path, label);
    }
});

function dashboard() {
    const html = render('dashboard');
    const nodes = Object.fromEntries([...html.matchAll(/\bid="([^"]+)"/g)].map(([, id]) =>
        [id, { setAttribute(name, value) { this[name] = value; } }]));
    const work = {
        company_id: 7, date: '2026-12-18', updated: '18 Dec 2026 · 9:00 AM IST', orders_today: 3,
        invoice_review: 0, credit_approvals_all_companies: 6, dispatch: { total: 0, orders: [] }
    };
    const context = {
        document: { getElementById: id => nodes[id], addEventListener() {} },
        formatDate: day => day.split('-').reverse().join('/'),
        escapeHtml: text => text.replaceAll('<', '&lt;').replaceAll('>', '&gt;'),
        apiCall: async url => {
            assert.equal(url, '/api/dashboard/summary');
            if (context.fail) throw new Error('Unavailable');
            return { data: { totals: { orders: 8 }, pending: { orders: 0 }, work } };
        }
    };
    vm.runInNewContext(html.match(/<script>([\s\S]*?)<\/script>/)[1], context);
    return { nodes, context, work };
}

test('dashboard failure clears stale counts, then retry restores real zeroes', async () => {
    const { context, nodes } = dashboard();
    await context.loadDashboard();
    assert.equal(nodes.totalOrders.textContent, 8);
    assert.match(nodes.priorityOrders.innerHTML, /No orders in the dispatch queue/);
    assert.equal(nodes.activeVehicles.textContent, '—');
    assert.equal(nodes.dashboardUnavailable.hidden, false);
    context.fail = true;
    await context.loadDashboard();
    assert.equal(nodes.dashboardError.hidden, false);
    assert.equal(nodes.dashboardRefreshLabel.textContent, 'Retry');
    assert.equal(nodes.totalOrders.textContent, '—');
    assert.equal(nodes.priorityOrders.innerHTML, '');
    assert.equal(nodes.dashboardUpdated.textContent, '');
    assert.equal(nodes.creditApprovals.textContent, '—');
    context.fail = false;
    const retry = context.loadDashboard();
    assert.equal(nodes.summaryCards['aria-busy'], 'true');
    assert.equal(nodes.dashboardRefresh.disabled, true);
    await retry;
    assert.equal(nodes.dashboardError.hidden, true);
    assert.equal(nodes.dashboardRefresh.disabled, false);
    assert.equal(nodes.loading.hidden, true);
    assert.equal(nodes.summaryCards['aria-busy'], 'false');
    assert.equal(nodes.pendingOrders.textContent, 0);
    assert.equal(nodes.invoiceReview.textContent, 0);
});

test('dispatch preview links to orders and uses the OMS date for schedules and the today filter', async () => {
    const { context, nodes, work } = dashboard();
    work.dispatch.total = 9;
    work.dispatch.orders = ['2026-12-17', '2026-12-18', null, '2026-12-22', null].map((date, i) => ({
        id: i + 1, order_no: `O-${i}`, priority: i === 2 ? 'urgent' : 'normal', party_name: '<Party>',
        product_name: 'Clay', remaining_trucks: i + 1, order_date: '2026-12-01', scheduled_dispatch_date: date
    }));
    await context.loadDashboard();
    assert.equal(nodes.queueTotal.textContent, 9);
    assert.equal(nodes.creditApprovals.textContent, 6);
    const rows = nodes.priorityOrders.innerHTML;
    assert.match(rows, /href="\/orders\/1\?return=%2Fdashboard"/);
    assert.match(rows, /&lt;Party&gt;/);
    assert.match(rows, /Overdue · 17\/12\/2026/);
    assert.match(rows, /Due today/);
    assert.match(rows, /Due 22\/12\/2026/);
    assert.match(rows, /Not scheduled/);
    assert.match(rows, /Urgent/);
    assert.match(rows, /1 truck left/);
    assert.match(rows, /View all 9/);
    assert.equal(nodes.todayLink.href, '/orders?start_date=2026-12-18&end_date=2026-12-18');
    work.date = '2026-12-19';
    await context.loadDashboard();
    assert.doesNotMatch(nodes.priorityOrders.innerHTML, /Due today/);
    assert.equal(nodes.todayLink.href, '/orders?start_date=2026-12-19&end_date=2026-12-19');
});

test('missing or changed company never displays another company’s queue', async () => {
    const html = render('dashboard', 'admin', 0);
    assert.match(html, /Select an active company/);
    assert.doesNotMatch(html, /api\/dashboard/);
    const { context, nodes, work } = dashboard();
    await context.loadDashboard();
    work.company_id = 8;
    await context.loadDashboard();
    assert.equal(nodes.summaryCards.hidden, true);
    assert.equal(nodes.totalOrders.textContent, '—');
    assert.match(nodes.dashboardError.textContent, /company changed/);
});

test('following a dashboard invoice link expands the handoff review', () => {
    const html = render('dispatch-handoffs');
    const script = [...html.matchAll(/<script>([\s\S]*?)<\/script>/g)].find(([, code]) => code.includes('#invoice-review'))[1];
    const review = { tagName: 'DETAILS', open: false };
    const context = { window: { location: { hash: '#invoice-review' } }, document: { getElementById: () => review } };
    vm.runInNewContext(script, context);
    assert.equal(review.open, true);
});

test('entry page actions and empty states never point to the restricted queue', () => {
    for (const name of ['daily', 'invoices', 'uploads', 'history', 'reject-transfers']) {
        const html = render('dispatch-' + name, 'entry');
        const content = html.slice(html.indexOf('<h1'));
        assert.match(content, /A &amp; B/);
        assert.doesNotMatch(content, /href="\/dispatch(?:["?#]|\/handoffs)/);
    }
    const queue = render('dispatch-dashboard');
    assert.match(queue, /Dispatch Queue/);
    assert.match(queue, /data-feeds\/upload\?feed_key=ledger/);
    const restricted = render('dispatch-dashboard', 'dispatch');
    assert.match(restricted, /update time unavailable/);
    assert.doesNotMatch(restricted, /data-feed-key=|data-feeds\/upload/);
    assert.match(queue, /id="busyUploadModal"/);
    assert.match(render('dispatch-uploads', 'dispatch'), /href="\/dispatch#busyUploadModal"/);
});

test('company maintenance is collapsed and admin-only; routine remapping stays available', () => {
    for (const role of ['entry', 'dispatch', 'order_processing']) {
        const html = render('dispatch-daily', role);
        assert.match(html, /id="remapUnmappedBtn"/);
        assert.doesNotMatch(html, /fixMisfiledBtn|fix-misfiled-orders/);
    }
    const html = render('dispatch-daily');
    const maintenance = html.match(/<details[^>]*>[\s\S]*?id="fixMisfiledBtn"[\s\S]*?<\/details>/)[0];
    assert.doesNotMatch(maintenance, /<details[^>]*\bopen\b|remapUnmappedBtn/);
    assert.match(maintenance, /cannot be undone automatically/);
    assert.match(html, /\/api\/busy\/daily-invoices\/fix-misfiled-orders/);
});

test('Accounts retains the read-only, paginated Handoffs invoice review', () => {
    const html = render('dispatch-handoffs', 'accounts');
    assert.match(html, /id="invoice-review" open/);
    assert.match(html, /INV&lt;21&gt;/);
    assert.match(html, /review_page=1#invoice-review/);
    assert.match(html, /review_page=3#invoice-review/);
    assert.doesNotMatch(render('dispatch-handoffs', 'sales'), /id="invoice-review"/);
});
