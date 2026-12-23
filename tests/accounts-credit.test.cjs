const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { existsSync, readFileSync } = require('node:fs');
const vm = require('node:vm');

const xampp = 'C:\\xampp\\php\\php.exe';
const php = process.env.PHP_BINARY || (existsSync(xampp) ? xampp : 'php');

function render(template, role = 'accounts', uri) {
    const path = uri || ({
        'admin/outstanding': '/admin/outstanding',
        'admin/import-bills': '/admin/bills/import',
        'admin/reminders': '/admin/reminders',
        'admin/reminder-reports': '/admin/reminders/reports',
        'admin/tds': '/admin/tds',
        parties: '/admin/parties',
        'data-feeds/upload': '/data-feeds/upload',
        'data-feeds/unmatched': '/data-feeds/unmatched',
        'data-feeds/dashboard': '/data-feeds',
        'export/index': '/export',
    })[template];
    const html = execFileSync(php, ['-n', '-r', `
        require $argv[4];
        $user = ['role' => $argv[2]];
        $csrf_token = 'test-only';
        $can_delete_parties = $user['role'] === 'admin';
        $can_open_crm = in_array($user['role'], ['entry', 'admin', 'crm', 'sales', 'marketing', 'technical'], true);
        $can_delete_tds = $user['role'] === 'admin';
        $reminder_default_company = 'jld_minerals';
        $reminder_reports = [];
        $companies_list = [['id' => 7, 'name' => 'JLD Minerals Private Limited']];
        $active_company = ['id' => 7, 'name' => 'JLD Minerals Private Limited'];
        $run_id = 3;
        $_SERVER['REQUEST_URI'] = $argv[3];
        include $argv[1];
    `, require.resolve('../templates/' + template + '.php'), role, path,
    require.resolve('../src/Services/DataFeedPolicy.php')], { encoding: 'utf8' });
    assert.equal(html.match(/^(?:Fatal error|Warning|Notice):.*$/m)?.[0], undefined);
    for (const [, script] of html.matchAll(/<script>([\s\S]*?)<\/script>/g)) {
        new vm.Script(script, { filename: template });
    }
    return html;
}

test('accounts pages share local tabs and keep daily ledger upload obvious', () => {
    const outstanding = render('admin/outstanding');
    assert.match(outstanding, /Outstanding/);
    assert.match(outstanding, /href="\/admin\/outstanding" aria-current="page"/);
    assert.match(outstanding, /\/api\/crm\/receivables\/aging/);
    assert.match(outstanding, /latest ledger/);
    assert.match(outstanding, /data-as-of-banner/);
    assert.doesNotMatch(outstanding, /href="\/admin\/credit-approvals"/);

    const adminOutstanding = render('admin/outstanding', 'admin');
    assert.match(adminOutstanding, /href="\/admin\/credit-approvals"/);

    const bills = render('admin/import-bills');
    assert.match(bills, /href="\/admin\/bills\/import" aria-current="page"/);
    assert.match(bills, /data-feeds\/upload\?feed_key=ledger/);
    assert.match(bills, /data-as-of-banner/);
    assert.doesNotMatch(bills, /Administration/);
    assert.match(bills, /\/api\/crm\/receivables\/import/);

    const reminders = render('admin/reminders');
    assert.match(reminders, /Upload CSV and run reminders/);
    assert.doesNotMatch(reminders, /REMINDERS_SCRIPT|\.env|PYTHON_PATH/);
    assert.match(reminders, /id="btnRunWithCsv"/);
    assert.match(reminders, /\/api\/reminders\/jobs/);
    assert.match(reminders, /the same company as the header switcher/);
    assert.doesNotMatch(reminders, /Choose the company this CSV belongs to/);
    assert.doesNotMatch(reminders, /id="reminderCompany"[^>]*class="form-select"/);
    assert.match(reminders, /href="\/admin\/reminders\/reports"/);

    const reports = render('admin/reminder-reports');
    assert.match(reports, /Reminder delivery reports/);
    assert.match(reports, /href="\/admin\/reminders\/reports" aria-current="page"/);
    assert.match(reports, /Showing delivery reports for/);

    const tds = render('admin/tds');
    assert.match(tds, /href="\/admin\/tds" aria-current="page"/);
    assert.match(tds, /group-wide/);
    assert.doesNotMatch(tds, /Administration/);
    assert.match(render('export/index'), /href="\/export" aria-current="page"/);
});

test('parties show outstanding and keep accounts off the CRM party page', () => {
    const accounts = render('parties');
    assert.match(accounts, /id="partySearch"/);
    assert.match(accounts, /Outstanding/);
    assert.match(accounts, /data-as-of-banner/);
    assert.match(accounts, /\/api\/crm\/receivables\/aging/);
    assert.match(accounts, /viewReceivables/);
    assert.match(accounts, /canOpenCrm = false/);

    const crm = render('parties', 'crm');
    assert.match(crm, /canOpenCrm = true/);
    assert.match(crm, /href="\/crm\/parties\/\$\{id\}"/);
    assert.doesNotMatch(crm, /accounts-tabs/);
});

test('data-feed upload uses the India business date and unmatched names pick a party', () => {
    const upload = render('data-feeds/upload');
    assert.match(upload, /Asia\/Kolkata|omsToday/);
    assert.doesNotMatch(upload, /toISOString/);
    assert.match(upload, /accounts-tabs|dispatch-tabs/);

    const unmatched = render('data-feeds/unmatched');
    assert.match(unmatched, /Choose a party/);
    assert.match(unmatched, /\/api\/parties/);
    assert.doesNotMatch(unmatched, /Party id/);
    assert.match(unmatched, /party_id/);

    const sales = render('data-feeds/unmatched', 'sales');
    assert.match(sales, /Accounts or CRM must match this party/);
    assert.match(sales, /canResolveAlias = false/);
    assert.match(unmatched, /canResolveAlias = true/);

    const dashboard = render('data-feeds/dashboard');
    assert.match(dashboard, /Up to date/);
    assert.match(dashboard, /Not uploaded/);
});

test('credit approvals copy stays plain', () => {
    const template = readFileSync(require.resolve('../templates/admin/credit-approvals.php'), 'utf8');
    assert.match(template, /accounts-nav/);
    assert.match(template, /Credit approvals/);
    assert.match(template, /openOrderForRequest/);
    assert.match(template, /\/api\/companies\/active/);
    assert.doesNotMatch(template, /Credit gate/);
});
