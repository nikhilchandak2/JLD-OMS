const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { existsSync } = require('node:fs');
const vm = require('node:vm');

const xampp = 'C:\\xampp\\php\\php.exe';
const php = process.env.PHP_BINARY || (existsSync(xampp) ? xampp : 'php');

function render(template, role = 'admin', uri) {
    const path = uri || ({
        vehicles: '/vehicles',
        tracking: '/tracking',
        trips: '/trips',
        'dumper-assignment': '/dumper-assignment',
        geofences: '/geofences',
        fuel: '/fuel',
        'tracking-wheelseye-data': '/tracking/wheelseye-data',
    })[template];
    const html = execFileSync(php, ['-n', '-r', `
        $user = ['role' => $argv[2], 'id' => 9];
        $csrf_token = 'test-only';
        $mapbox_token = '';
        $can_delete_fuel_uploads = $user['role'] === 'admin';
        $_SERVER['REQUEST_URI'] = $argv[3];
        include $argv[1];
    `, require.resolve('../templates/' + template + '.php'), role, path], { encoding: 'utf8' });
    assert.equal(html.match(/^(?:Fatal error|Warning|Notice):.*$/m)?.[0], undefined);
    for (const [, script] of html.matchAll(/<script>([\s\S]*?)<\/script>/g)) {
        new vm.Script(script, { filename: template });
    }
    return html;
}

test('fleet pages share local tabs aligned with the current destination', () => {
    const vehicles = render('vehicles');
    assert.match(vehicles, /aria-label="Fleet pages"/);
    assert.match(vehicles, /href="\/vehicles" aria-current="page"/);
    assert.match(vehicles, /id="filterStatus"/);

    const tracking = render('tracking-wheelseye-data', 'operator', '/tracking/wheelseye-data');
    assert.match(tracking, /href="\/tracking" aria-current="page"/);
    assert.match(tracking, /href="\/tracking"/);

    const trips = render('trips');
    assert.match(trips, /href="\/trips" aria-current="page"/);
    assert.match(trips, /id="filterStartDate"/);
    assert.match(trips, /id="filterEndDate"/);

    const fuel = render('fuel');
    assert.match(fuel, /href="\/fuel" aria-current="page"/);
    assert.match(fuel, /id="success-container" class="success-message"/);
    assert.match(fuel, /data-category="kobelco"/);
});

test('roles without fleet access do not get fleet tabs', () => {
    const html = render('vehicles', 'entry');
    assert.doesNotMatch(html, /aria-label="Fleet pages"/);
});
