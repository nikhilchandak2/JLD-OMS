const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const { existsSync, readFileSync } = require('node:fs');
const { execFileSync } = require('node:child_process');

const script = readFileSync(require.resolve('../public/js/workspace.js'), 'utf8');

function sidebar(storage) {
    const menu = { clientHeight: 400 };
    const active = { offsetTop: 640, offsetHeight: 40 };
    const media = { matches: true, addEventListener(_, handler) { this.change = handler; } };
    const toggle = {
        setAttribute(key, value) { this[key] = value; },
        addEventListener(_, fn) { this.click = fn; }
    };
    const panel = {
        querySelector: selector => selector === '.oms-menu' ? menu : active,
        addEventListener(_, fn) { this.shown = fn; }
    };
    const document = {
        getElementById: id => id === 'omsToggle' ? toggle : panel,
        body: { classList: { toggle(_, state) { panel.collapsed = state; } } },
        addEventListener() {}, querySelector() { return null; }
    };
    const window = {
        matchMedia: () => media, dispatchEvent() {},
        bootstrap: { Offcanvas: { getInstance: () => ({ hide() { panel.closed = true; } }) } }
    };
    vm.runInNewContext(script, { window, document, localStorage: storage, Event });
    return { toggle, panel, media, menu };
}

test('sidebar restores its preference, reveals the current menu item and closes the mobile drawer on resize', () => {
    const storage = { getItem() { return this.value; }, setItem(key, value) { this.value = value; } };
    const first = sidebar(storage);
    assert.equal(first.toggle['aria-expanded'], 'true');
    first.toggle.click();
    const next = sidebar(storage);
    assert.equal(next.panel.collapsed, true);
    assert.equal(next.toggle['aria-expanded'], 'false');
    next.toggle.click();
    assert.equal(next.panel.collapsed, false);
    assert.ok(next.menu.scrollTop > 0);
    next.media.matches = false;
    next.media.change();
    assert.equal(next.panel.closed, undefined);
    next.media.matches = true;
    next.media.change();
    assert.equal(next.panel.closed, true);
});

test('blocked browser storage does not disable navigation', () => {
    const fail = () => { throw new Error('unavailable'); };
    const ui = sidebar({ getItem: fail, setItem: fail });
    ui.toggle.click();
    assert.equal(ui.panel.collapsed, true);
    ui.toggle.click();
    assert.equal(ui.panel.collapsed, false);
});

test('shared layout marks only the current destination and leaves standalone fuel and login screens alone', () => {
    const xampp = 'C:\\xampp\\php\\php.exe';
    const php = process.env.PHP_BINARY || (existsSync(xampp) ? xampp : 'php');
    function render(mode) {
        const html = execFileSync(php, ['-n', '-r', `
            require $argv[1];
            if ($argv[3] !== 'login') $user = ['role' => 'admin', 'name' => 'A & B'];
            $_SERVER['HTTP_USER_AGENT'] = $argv[3] === 'fuel' ? 'JLDFuelApp' : 'Web';
            $_SERVER['REQUEST_URI'] = '/orders/new?return=/orders';
            $content = '<p>Example</p>';
            require $argv[2];
        `, require.resolve('../src/Services/DataFeedPolicy.php'), require.resolve('../templates/layout.php'), mode],
        { encoding: 'utf8' });
        assert.doesNotMatch(html, /^(Fatal error|Warning|Notice):/m);
        for (const [, code] of html.matchAll(/<script>([\s\S]*?)<\/script>/g)) new vm.Script(code);
        return html;
    }
    const web = render('web');
    assert.equal(web.match(/aria-current="page"/g).length, 1);
    assert.match(web, /href="\/orders\/new" aria-current="page"/);
    assert.match(web, /A &amp; B/);
    const fuel = render('fuel');
    assert.doesNotMatch(fuel, /id="appMainNav"|workspace\.js/);
    assert.match(fuel, /id="headerUserMenu"/);
    assert.doesNotMatch(render('login'), /id="appMainNav"|workspace\.(css|js)|id="headerUserMenu"/);
});
