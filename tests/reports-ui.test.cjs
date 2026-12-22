const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { existsSync } = require('node:fs');
const vm = require('node:vm');

const xampp = 'C:\\xampp\\php\\php.exe';
const php = process.env.PHP_BINARY || (existsSync(xampp) ? xampp : 'php');

function render(template, role = 'admin', uri) {
    const path = uri || ({
        reports: '/reports',
        'reports-daily-dispatch': '/reports/daily-dispatch',
        'orders-analytics': '/orders/analytics',
        'analytics-pending': '/analytics/pending',
        'analytics-parties': '/analytics/parties',
        'analytics-orders': '/analytics/orders',
        'analytics-dispatches': '/analytics/dispatches',
    })[template];
    const html = execFileSync(php, ['-n', '-r', `
        $user = ['role' => $argv[2], 'id' => 9];
        $csrf_token = 'test-only';
        $active_company = ['id' => 7, 'name' => 'A & B'];
        $can_view_all_companies = $user['role'] === 'admin';
        $_SERVER['REQUEST_URI'] = $argv[3];
        include $argv[1];
    `, require.resolve('../templates/' + template + '.php'), role, path], { encoding: 'utf8' });
    assert.equal(html.match(/^(?:Fatal error|Warning|Notice):.*$/m)?.[0], undefined);
    for (const [, script] of html.matchAll(/<script>([\s\S]*?)<\/script>/g)) {
        new vm.Script(script, { filename: template });
    }
    return html;
}

test('report pages share local tabs aligned with the current destination', () => {
    const party = render('reports');
    assert.match(party, /aria-label="Report pages"/);
    assert.match(party, /href="\/reports" aria-current="page"/);
    assert.match(party, /id="reportStartDate"/);
    assert.match(party, /Generate Report/);
    assert.match(party, /A &amp; B/);

    const daily = render('reports-daily-dispatch');
    assert.match(daily, /href="\/reports\/daily-dispatch" aria-current="page"/);
    assert.match(daily, /id="filterDate"/);

    const pending = render('analytics-pending');
    assert.match(pending, /href="\/analytics\/pending" aria-current="page"/);
    assert.match(pending, /id="filterPriority"/);

    const legacy = render('analytics-orders');
    assert.match(legacy, /href="\/orders\/analytics" aria-current="page"/);

    const dispatches = render('analytics-dispatches');
    assert.match(dispatches, /href="\/orders\/analytics" aria-current="page"/);
    assert.match(dispatches, /Dispatched by/);
    assert.doesNotMatch(dispatches, /dispatch\.company_name/);
    assert.doesNotMatch(dispatches, /dispatch\.product_name/);
});

test('entry reports omit the party-wise screen and daily dispatch stays available to dispatch', () => {
    const entry = render('orders-analytics', 'entry', '/orders/analytics');
    assert.match(entry, /href="\/orders\/analytics" aria-current="page"/);
    assert.doesNotMatch(entry, /href="\/reports"/);

    const dispatch = render('reports-daily-dispatch', 'dispatch');
    assert.doesNotMatch(dispatch, /aria-label="Report pages"/);
    assert.match(dispatch, /Daily dispatch report/);
});
