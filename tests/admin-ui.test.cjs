const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { existsSync } = require('node:fs');
const vm = require('node:vm');

const xampp = 'C:\\xampp\\php\\php.exe';
const php = process.env.PHP_BINARY || (existsSync(xampp) ? xampp : 'php');

function render(template, role = 'admin', uri) {
    const path = uri || ({
        parties: '/admin/parties',
        'parties-import': '/admin/parties/import',
        products: '/admin/products',
        'products-import': '/admin/products/import',
        users: '/admin/users',
        'busy-integration': '/admin/busy-integration',
    })[template];
    const html = execFileSync(php, ['-n', '-r', `
        require $argv[4];
        $user = ['role' => $argv[2], 'id' => 9, 'email' => 'fixture@example.test', 'name' => 'Fixture'];
        $csrf_token = 'test-only';
        $is_admin = $user['role'] === 'admin';
        $can_delete_parties = $user['role'] === 'admin';
        $can_open_crm = in_array($user['role'], ['entry', 'admin', 'crm', 'sales', 'marketing', 'technical'], true);
        $active_company = ['id' => 7, 'name' => 'A & B'];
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

test('administration pages share local tabs and keep import screens on the parent destination', () => {
    const products = render('products', 'entry');
    assert.match(products, /aria-label="Administration pages"/);
    assert.match(products, /href="\/admin\/products" aria-current="page"/);
    assert.doesNotMatch(products, /href="\/admin\/users"/);
    assert.match(products, /id="productsTable"/);

    const importProducts = render('products-import');
    assert.match(importProducts, /href="\/admin\/products" aria-current="page"/);

    const users = render('users');
    assert.match(users, /href="\/admin\/users" aria-current="page"/);
    assert.match(users, /id="success-container" class="success-message"/);
    assert.match(users, /id="usersTable"/);

    const busy = render('busy-integration');
    assert.match(busy, /href="\/admin\/busy-integration" aria-current="page"/);
    assert.match(busy, /href="\/data-feeds"/);
    assert.match(busy, /id="webhookUrl"/);
    assert.match(busy, /Upload the Busy CSV or PDF/);
    assert.doesNotMatch(busy, /id="syncForm"/);
    assert.doesNotMatch(busy, /POST \/api\/busy\/webhook/);
});

test('accounts keep the accounts tabs on parties, and sales still reach the party list', () => {
    const accounts = render('parties', 'accounts');
    assert.match(accounts, /aria-label="Accounts pages"/);
    assert.doesNotMatch(accounts, /aria-label="Administration pages"/);

    const sales = render('parties', 'sales');
    assert.match(sales, /id="partiesTable"/);
    assert.doesNotMatch(sales, /aria-label="Accounts pages"/);
});
