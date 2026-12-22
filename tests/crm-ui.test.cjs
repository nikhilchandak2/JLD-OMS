const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { existsSync, readFileSync } = require('node:fs');
const vm = require('node:vm');

const xampp = 'C:\\xampp\\php\\php.exe';
const php = process.env.PHP_BINARY || (existsSync(xampp) ? xampp : 'php');

function render(template, role = 'crm', uri) {
    const path = uri || ({
        'crm/index': '/crm',
        'crm/deals': '/crm/deals',
        'crm/deal-new': '/crm/deals/new',
        'crm/deal-detail': '/crm/deals/4',
        'crm/pipeline': '/crm/pipeline',
        'crm/visit-log': '/crm/visits/new',
        'crm/visits-overdue': '/crm/visits/overdue',
        'crm/dormancy': '/crm/dormancy',
        'crm/forecast': '/crm/forecasts',
        'crm/forecast-actuals': '/crm/forecasts/actuals',
        'crm/intake-index': '/crm/intake',
        'crm/intake': '/crm/parties/2/intake',
        'crm/technical-queue': '/crm/technical-queue',
        'crm/escalations': '/crm/escalations',
        'crm/party-detail': '/crm/parties/2',
        'crm/party-new': '/crm/parties/new',
        'crm/briefing': '/crm/parties/2/briefing',
        'crm/import-receivables': '/crm/import-receivables',
        'visit-requests': '/visit-requests',
    })[template];
    const html = execFileSync(php, ['-n', '-r', `
        require $argv[4];
        $user = ['role' => $argv[2], 'id' => 9];
        $csrf_token = 'test-only';
        $party_id = 2;
        $deal_id = 4;
        $intake_id = 0;
        $can_write_handover = true;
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

test('CRM pages share local tabs aligned with the current destination', () => {
    const deals = render('crm/deals');
    assert.match(deals, /aria-label="CRM pages"/);
    assert.match(deals, /href="\/crm\/deals" aria-current="page"/);
    assert.match(deals, /id="filterParty"/);
    assert.match(deals, /href="\/crm\/parties\/' \+ d\.party_id/);

    const enquiry = render('crm/deal-new');
    assert.match(enquiry, /href="\/crm\/deals\/new" aria-current="page"/);
    assert.doesNotMatch(enquiry, /href="\/crm\/deals" aria-current="page"/);

    const forecast = render('crm/forecast-actuals');
    assert.match(forecast, /href="\/crm\/forecasts" aria-current="page"/);
    assert.match(forecast, /not a rep scorecard/);
});

test('technical CRM screens point home to intake and keep visit hooks', () => {
    const queue = render('crm/technical-queue', 'technical');
    assert.match(queue, /href="\/crm\/intake"/);
    assert.doesNotMatch(queue, /href="\/crm"[^/]/);
    assert.match(queue, /href="\/crm\/technical-queue" aria-current="page"/);
    assert.doesNotMatch(queue, /href="\/crm\/deals"/);

    const visit = render('crm/visit-log');
    assert.match(visit, /Tap count/);
    assert.match(visit, /visitNoFollowup/);
    assert.match(visit, /btnInlineContact/);

    const party = render('crm/party-detail', 'technical');
    assert.match(party, /href="\/crm\/intake"/);
    assert.match(party, /Plant file/);
    assert.doesNotMatch(party, /\/briefing/);
    assert.doesNotMatch(party, /id="visitsList"/);
    assert.doesNotMatch(party, /id="btnAddSample"/);
    assert.doesNotMatch(party, /id="btnAddReceivable"/);
    assert.doesNotMatch(party, /id="btnAddActivity"/);
});

test('escalations and party pages collect notes without prompt()', () => {
    const inbox = render('crm/escalations');
    assert.match(inbox, /acknowledge/);
    assert.match(inbox, /context_snapshot/);
    assert.match(inbox, /escalationNote/);
    assert.doesNotMatch(inbox, /prompt\(/);

    const party = readFileSync(require.resolve('../templates/crm/party-detail.php'), 'utf8');
    assert.match(party, /id="seniorAttentionNote"/);
    assert.match(party, /contactEditor/);
    assert.match(party, /data-as-of-banner/);
    assert.doesNotMatch(party, /prompt\(/);
    assert.doesNotMatch(party, /toISOString/);
    assert.match(party, /omsToday|Asia\/Kolkata/);
    assert.doesNotMatch(party, /breadcrumb-item"><a href="\/crm\/deals">Deals<\/a>/);

    const addCompany = render('crm/party-new');
    assert.match(addCompany, /Company name is required/);
    assert.doesNotMatch(addCompany, /id="profileGstNumber" required/);
});
