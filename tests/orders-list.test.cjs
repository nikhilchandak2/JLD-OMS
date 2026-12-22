const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const { setImmediate: settle } = require('node:timers/promises');

const read = file => readFileSync(require.resolve(`../${file}`), 'utf8');
const template = read('templates/orders.php');
const source = read('public/js/orders-list.js');
const goBack = read('templates/order-detail.php').match(/function goBackToOrders\(\) \{[\s\S]*?\n\}/)[0];
const origin = 'https://example.test';

function backFrom(detail) {
    const window = { location: { search: new URL(detail, origin).search } };
    vm.runInNewContext(`${goBack}\ngoBackToOrders();`, { window, URLSearchParams });
    return window.location.href;
}

class Option {
    constructor(text, value) { Object.assign(this, { text, value }); }
}

// Model native selects: setting .value before a matching option exists loses the value.
function list(path = '/orders') {
    const nodes = {};
    for (const [, id] of template.matchAll(/id="([^"]+)"/g)) {
        nodes[id] = {
            id, value: '', handlers: {},
            scrollIntoView() { this.scrolled = true; },
            addEventListener(event, fn) { this.handlers[event] = fn; },
            emit(event, target = this) { this.handlers[event]?.({ target, preventDefault() {} }); },
            setCustomValidity(message) { this.message = message; },
            reportValidity() { this.reported = this.message; }
        };
    }
    for (const [, id, html] of template.matchAll(/<select [^>]*id="([^"]+)"[^>]*>([\s\S]*?)<\/select>/g)) {
        const options = Array.from(html.matchAll(/<option value="([^"]*)">([^<]*)/g), m => new Option(m[2], m[1]));
        let selected;
        Object.assign(nodes[id], { options, add: option => options.push(option) });
        Object.defineProperty(nodes[id], 'value', {
            get: () => selected?.value || '',
            set: value => { selected = options.find(option => option.value === value); }
        });
    }
    const location = new URL(path, origin);
    const history = { replaceState(state, title, url) { location.href = new URL(url, location).href; } };
    const orders = [], parties = [];
    vm.runInNewContext(source, {
        window: { location, history }, document: { getElementById: id => nodes[id] }, Option, URLSearchParams,
        formatDate: String, formatPriority: String, formatStatus: String,
        escapeHtml: value => String(value).replaceAll('&', '&amp;').replaceAll('<', '&lt;'),
        apiCall(path) {
            const url = new URL(path, origin);
            const requests = { '/api/orders': orders, '/api/reports/parties': parties }[url.pathname];
            return new Promise((resolve, reject) => requests.push({ params: url.searchParams, resolve, reject }));
        }
    });
    return {
        nodes, orders, parties, location,
        apply: () => nodes.orderFilters.emit('submit'),
        exact(value) { nodes.exactParty.checked = value; nodes.exactParty.emit('change'); },
        page(index) {
            assert.match(nodes.pagination.innerHTML, new RegExp(`data-page="${index}"`));
            nodes.pagination.emit('click', { closest: () => ({ dataset: { page: String(index) } }) });
            assert.equal(nodes.orderResults.scrolled, true);
        },
        detail() {
            const links = Array.from(nodes.ordersBody.innerHTML.matchAll(/href="([^"]+)"/g), m => m[1]);
            assert.equal(links.length, 2);
            assert.equal(links[0], links[1]);
            return links[0];
        }
    };
}

function result(total = 1, name = 'JLD') {
    return {
        data: [{ id: 7, order_no: name, party_name: 'Delivery', billing_party_name: 'A & B',
            product_name: 'Clay', order_qty_trucks: 4, total_dispatched: 1, is_recurring: true }],
        pagination: { total }
    };
}

test('all dates by default; explicit form submission applies each status, and Reset clears everything', async () => {
    const { nodes, orders, location, apply } = list();
    assert.match(template, /<button type="submit"[^>]*>Apply<\/button>/);
    assert.match(template, /value="pending,partial">Open orders/);
    assert.deepEqual(Object.fromEntries(orders[0].params), { limit: '20', offset: '0' });
    assert.equal(nodes.loading.hidden, false);
    orders[0].resolve({ data: [], pagination: { total: 0 } });
    await settle();
    assert.match(nodes.orderCount.textContent, /No orders yet/);
    nodes.filterStartDate.value = '2026-11-20';
    nodes.filterEndDate.value = '2026-11-01';
    apply();
    assert.match(nodes.filterEndDate.reported, /end date/);
    nodes.filterEndDate.value = '2026-11-30';
    nodes.filterPartySearch.value = '  A & B ';
    nodes.filterPartySearch.emit('input');
    nodes.filterStartDate.emit('change');
    for (const status of ['pending,partial', 'pending', 'partial', 'completed']) {
        const before = orders.length;
        nodes.filterStatus.value = status;
        nodes.filterStatus.emit('change');
        assert.equal(orders.length, before);
        apply();
        assert.deepEqual(Object.fromEntries(orders.at(-1).params), {
            start_date: '2026-11-20', end_date: '2026-11-30', party_search: 'A & B', status, offset: '0', limit: '20'
        });
    }
    assert.equal(orders.length, 5);
    assert.equal(nodes.allDates.hidden, true);
    nodes.resetOrders.emit('click');
    assert.equal(nodes.allDates.hidden, false);
    assert.equal(location.search, '');
    assert.deepEqual(Object.fromEntries(orders.at(-1).params), { limit: '20', offset: '0' });
    for (const id of ['filterStartDate', 'filterEndDate', 'filterPartySearch', 'filterStatus', 'filterCredit', 'filterParty']) {
        assert.equal(nodes[id].value, '');
    }
});

test('initial exact party, Open orders and page work before the party list resolves', async () => {
    const path = '/orders?status=pending,partial&party_id=23&page=2&start_date=2026-01-01';
    const ui = list(path);
    const { nodes, orders, parties } = ui;
    assert.equal(nodes.filterParty.value, '23');
    assert.equal(nodes.filterPartySearch.disabled, true);
    assert.deepEqual(Object.fromEntries(orders[0].params), {
        party_id: '23', status: 'pending,partial', start_date: '2026-01-01', offset: '40', limit: '20'
    });
    orders[0].resolve(result(41));
    await settle();
    assert.equal(backFrom(ui.detail()), path);
    assert.equal(nodes.orderCount.textContent, '41–41 of 41 orders');
    assert.match(nodes.ordersBody.innerHTML, /Bill to: A &amp; B/);
    assert.match(nodes.ordersBody.innerHTML, /Recurring/);
    assert.match(nodes.ordersBody.innerHTML, /25%/);
    assert.doesNotMatch(nodes.ordersBody.innerHTML, /On hold|Pending Director/);
    parties[0].resolve({ data: [{ id: 23, name: 'Delivery' }, { id: 31, name: 'Another' }] });
    await settle();
    assert.equal(nodes.filterParty.options.length, 3);
    assert.equal(nodes.filterParty.options[1].text, 'Delivery');
    assert.equal(orders.length, 1);
    nodes.filterParty.value = '31';
    nodes.filterParty.emit('change');
    assert.equal(orders.length, 1);
    ui.apply();
    assert.equal(orders[1].params.get('party_id'), '31');
    assert.equal(orders[1].params.get('offset'), '0');
    assert.equal(ui.location.searchParams.has('page'), false);
});

test('failed party lookup preserves the exact ID; a late retry cannot undo Reset or a name search', async () => {
    const ui = list('/orders?party_id=8&page=1');
    const { parties, nodes, orders } = ui;
    parties[0].reject(new Error('offline'));
    await settle();
    assert.equal(nodes.retryParties.hidden, false);
    ui.apply();
    assert.equal(orders[1].params.get('party_id'), '8');
    nodes.retryParties.emit('click');
    nodes.resetOrders.emit('click');
    nodes.filterPartySearch.value = 'Billing';
    ui.apply();
    parties[1].resolve({ data: [{ id: 8, name: 'Delivery' }] });
    await settle();
    assert.equal(nodes.filterParty.value, '');
    assert.equal(nodes.exactParty.checked, false);
    assert.equal(nodes.filterParty.disabled, true);
    assert.equal(nodes.filterPartySearch.value, 'Billing');
    assert.equal(ui.location.search, '?party_search=Billing');
    ui.exact(true);
    nodes.filterParty.value = '8';
    ui.apply();
    assert.equal(ui.location.search, '?party_id=8');
    ui.exact(false);
    ui.apply();
    assert.equal(ui.location.search, '?party_search=Billing');
});

test('pagination keeps applied filters, including nested URL escapes through detail and back', async () => {
    const ui = list('/orders?status=pending,partial');
    const { nodes, orders } = ui;
    const name = 'A+B & Co #1 / 50% %26 महाराष्ट्र';
    nodes.filterPartySearch.value = name;
    ui.apply();
    orders[1].resolve(result(22));
    await settle();
    nodes.filterPartySearch.value = 'draft';
    nodes.filterStatus.value = 'completed';
    ui.page(1);
    assert.equal(orders[2].params.get('party_search'), name);
    assert.equal(orders[2].params.get('status'), 'pending,partial');
    assert.equal(orders[2].params.get('offset'), '20');
    orders[2].resolve(result(22));
    await settle();
    const path = backFrom(ui.detail());
    assert.equal(path, '/orders' + ui.location.search);
    const restored = list(path);
    assert.equal(restored.nodes.filterPartySearch.value, name);
    assert.equal(String(restored.orders[0].params), String(orders[2].params));
    ui.apply();
    assert.equal(orders[3].params.get('party_search'), 'draft');
    assert.equal(orders[3].params.get('offset'), '0');
});

test('stale responses cannot render rows, errors or hide a newer spinner; retry uses the failed query', async () => {
    const { nodes, orders, apply } = list('/orders?party_search=ABC&party_id=15');
    assert.equal(orders[0].params.has('party_id'), false);
    nodes.filterStatus.value = 'partial';
    apply();
    nodes.filterStatus.value = 'completed';
    apply();
    orders[1].reject(new Error('late error'));
    await settle();
    assert.equal(nodes.loading.hidden, false);
    assert.equal(nodes.orderError.hidden, true);
    orders[2].resolve(result(1, 'Current'));
    await settle();
    orders[0].resolve(result(99, 'Obsolete'));
    await settle();
    assert.match(nodes.ordersBody.innerHTML, /Current/);
    assert.equal(nodes.orderCount.textContent, '1–1 of 1 order');
    apply();
    orders[3].reject(new Error('Not connected'));
    await settle();
    assert.equal(nodes.loading.hidden, true);
    assert.equal(nodes.orderRows.hidden, true);
    assert.equal(nodes.orderError.hidden, false);
    assert.equal(nodes.orderErrorText.textContent, 'Not connected');
    nodes.filterStatus.value = 'pending';
    nodes.retryOrders.emit('click');
    assert.equal(String(orders[4].params), String(orders[3].params));
    orders[4].resolve({ data: [], pagination: { total: 0 } });
    await settle();
    assert.match(nodes.orderCount.textContent, /No matching orders/);
    assert.equal(nodes.orderError.hidden, true);
});

test('an empty later page provides a route to page one with filters intact', async () => {
    const ui = list('/orders?status=partial&page=5');
    ui.orders[0].resolve({ data: [], pagination: { total: 4 } });
    await settle();
    assert.match(ui.nodes.pagination.innerHTML, /Back to first page/);
    ui.page(0);
    assert.equal(ui.location.search, '?status=partial');
    assert.equal(ui.orders[1].params.get('offset'), '0');
});

test('credit filter and hold badges survive Apply, detail and Back', async () => {
    const ui = list('/orders?credit=blocked');
    const { nodes, orders } = ui;
    assert.equal(nodes.filterCredit.value, 'blocked');
    assert.equal(orders[0].params.get('credit'), 'blocked');
    orders[0].resolve({
        data: [{
            id: 7, order_no: 'HOLD-1', party_name: 'Delivery', product_name: 'Clay',
            order_qty_trucks: 4, total_dispatched: 0, credit_gate_status: 'blocked'
        }, {
            id: 8, order_no: 'WAIT-1', party_name: 'Delivery', product_name: 'Clay',
            order_qty_trucks: 2, total_dispatched: 0, credit_gate_status: 'pending_director'
        }],
        pagination: { total: 2 }
    });
    await settle();
    assert.match(nodes.ordersBody.innerHTML, /On hold/);
    assert.match(nodes.ordersBody.innerHTML, /Pending Director/);
    assert.match(nodes.ordersBody.innerHTML, /Not dispatched/);
    const links = Array.from(nodes.ordersBody.innerHTML.matchAll(/href="([^"]+)"/g), m => m[1]);
    assert.equal(links[0], links[1]);
    assert.equal(backFrom(links[0]), '/orders?credit=blocked');
    nodes.filterCredit.value = 'pending_director';
    ui.apply();
    assert.equal(orders[1].params.get('credit'), 'pending_director');
    assert.equal(ui.location.search, '?credit=pending_director');
});

test('detail Back accepts the exact dashboard or local orders list, not siblings or nested paths', () => {
    assert.equal(backFrom('/orders/7?return=%2Fdashboard'), '/dashboard');
    for (const target of ['//example.test/orders', 'https://other.test/orders', '/orders/new',
        '/dashboard/other', '/dashboard?next=other', '/orders-other', '/orders/../admin', '/orders%3Fpage%3D1', '/orders\\new', '']) {
        assert.equal(backFrom('/orders/7?return=' + encodeURIComponent(target)), '/orders');
    }
});
