// node --test tests/direct-order-credit.test.cjs — controlled requests, no browser or server.
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const source = readFileSync(require.resolve('../public/js/direct-order-credit.js'), 'utf8');

function openForm() {
    const controls = {};
    const requests = [];
    const rows = [];
    let timer;
    function getElementById(id) {
        return controls[id] ??= {
            value: '', style: {}, validity: { valid: true }, options: [{}],
            addEventListener(name, handler) { this[name] = handler; },
            add(option) { this.options.push(option); },
            reportValidity() {},
        };
    }
    getElementById('companyId').value = '4';
    getElementById('tonsPerTruck').value = '40';
    getElementById('proposedOrderValue').max = '999999999999.99';
    getElementById('extraGrades').querySelectorAll = () => rows;
    const credit = vm.runInNewContext(source + '\ninitDirectOrderCredit()', {
        document: { getElementById },
        $(el) { return { on: (name, handler) => el.addEventListener(name, handler), trigger() {} }; },
        Option: class { constructor(text, value) { this.value = value; } },
        updateOrderSummary() {}, toggleQtyMode() {}, formatMoney: String, escapeHtml: String,
        URLSearchParams,
        setTimeout(fn) { timer = fn; }, clearTimeout() { timer = null; },
        apiCall(url) { return new Promise((resolve, reject) => requests.push({ url, resolve, reject })); }
    });
    function edit(id, value, event = 'input') {
        const el = controls[id];
        if (typeof value === 'boolean') el.checked = value;
        else el.value = value;
        return el[event]();
    }
    return {
        controls, requests, rows, credit, edit,
        confirm: () => edit('estimateConfirmed', true, 'change'),
        select: id => edit('partyId', id, 'change'),
        preview: () => timer?.(),
    };
}

function history(id, rate = 10) {
    return { data: {
        party_id: id,
        recent_grades: [
            { product_id: 7, order_qty_trucks: 2, tons_per_truck: 35, last_rate: rate },
            { product_id: 8, order_qty_trucks: 12, last_rate: 20.50 }
        ],
        open_deals: [{ id: 9, stage: 5 }]
    } };
}

test('only complete current grade quantities are suggested and confirmed together', async () => {
    const { controls, requests, rows, credit, edit, select, preview, confirm } = openForm();
    const pending = select('1');
    assert.equal(preview(), undefined);
    requests[0].resolve(history(1));
    await pending;
    const amount = controls.proposedOrderValue;
    assert.equal(amount.value, '700.00');
    assert.throws(credit.confirmedOrder, /confirm/);
    confirm();
    assert.equal(credit.confirmedOrder().estimate_confirmed, true);
    edit('productId', '8', 'change');
    assert.equal(amount.value, '1435.00');
    assert.equal(controls.estimateConfirmed.checked, false);
    edit('orderQty', '3');
    edit('tonsPerTruck', '30');
    assert.equal(amount.value, '1845.00');
    edit('qtyModeWeight', true);
    assert.equal(amount.value, '');
    edit('orderWeight', '2.50');
    assert.equal(amount.value, '51.25');
    confirm();
    const fields = { '.extra-product': { value: '7' }, '.extra-trucks': { value: '' }, '.extra-weight': { value: '' } };
    rows.push({ querySelector: key => fields[key] });
    credit.refresh();
    assert.equal(amount.value, '');
    assert.equal(controls.estimateConfirmed.checked, false);
    fields['.extra-trucks'].value = '2';
    controls.extraGrades.input();
    assert.equal(amount.value, '651.25');
    fields['.extra-weight'].value = '0.0001';
    controls.extraGrades.input();
    assert.equal(amount.value, '');
    fields['.extra-weight'].value = '10.501';
    controls.extraGrades.input();
    confirm();
    const order = credit.confirmedOrder();
    assert.equal(order.proposed_order_value, 156.26);
    assert.equal(order.lines[1].order_weight_tons, 10.501);
    assert.equal(order.lines[1].order_qty_trucks, null);
    fields['.extra-product'].value = '42';
    controls.extraGrades.input();
    assert.equal(amount.value, '');
    assert.match(controls.estimateHelp.textContent, /20\.5\/MT.*Grade 2: no rate/);
    assert.equal(preview(), undefined);
    edit('proposedOrderValue', '155');
    confirm();
    assert.equal(credit.confirmedOrder().proposed_order_value, 155);
    controls.extraGrades.click({ target: { closest: () => ({ remove: () => rows.pop() }) } });
    assert.equal(amount.value, '155');
    assert.throws(credit.confirmedOrder, /confirm/);
    controls.useSuggestedEstimate.click();
    assert.equal(amount.value, '51.25');
});

test('a delayed prefill keeps entered quantities and an earlier request for the same party cannot override it', async () => {
    const { controls, requests, edit, select } = openForm();
    const old = select('1');
    await select('');
    const current = select('1');
    edit('orderQty', '3');
    edit('tonsPerTruck', '32.25');
    requests[1].resolve(history(1, 15));
    await current;
    requests[0].resolve(history(1, 30));
    await old;
    assert.equal(controls.proposedOrderValue.value, '1451.25');
    assert.equal(controls.linkedDealId.options.length, 2);
});

test('manual edits survive delayed prefill and re-evaluation; invalid totals never preview or submit', async () => {
    const { controls, requests, credit, edit, select, preview, confirm } = openForm();
    const pending = select('1');
    edit('productId', '8', 'change');
    edit('orderQty', '4');
    edit('proposedOrderValue', '123.45');
    requests[0].resolve(history(1));
    await pending;
    assert.equal(controls.productId.value, '8');
    assert.equal(controls.orderQty.value, '4');
    controls.linkedDealId.value = '9';
    confirm();
    edit('orderQty', '5');
    assert.equal(controls.proposedOrderValue.value, '123.45');
    assert.throws(credit.confirmedOrder, /confirm/);
    const evaluation = preview();
    assert.match(requests[1].url, /proposed_order_value=123\.45/);
    requests[1].resolve({ data: { tier: 1 } });
    await evaluation;
    assert.equal(controls.linkedDealId.value, '9');
    assert.equal(requests.length, 2);
    confirm();
    edit('proposedOrderValue', '123.46');
    assert.equal(controls.estimateConfirmed.checked, false);
    for (const invalid of ['', '0', '-1', '0.001', '10abc']) {
        edit('proposedOrderValue', invalid);
        confirm();
        assert.throws(credit.confirmedOrder, /confirm/);
        assert.equal(preview(), undefined);
    }
});

test('out-of-order history and credit responses cannot restore a previous party, amount or deal', async () => {
    const { controls, requests, edit, select, preview, confirm } = openForm();
    const first = select('1');
    const second = select('2');
    requests[1].resolve(history(2, 20));
    await second;
    requests[0].resolve(history(1));
    await first;
    assert.equal(controls.proposedOrderValue.value, '1400.00');
    assert.equal(controls.linkedDealId.options.length, 2);
    controls.linkedDealId.value = '9';
    const older = preview();
    assert.match(requests[2].url, /party_id=2&company_id=4&proposed_order_value=1400\.00/);
    edit('proposedOrderValue', '900');
    const newer = preview();
    requests[3].resolve({ data: { tier: 1 } });
    await newer;
    requests[2].resolve({ data: { tier: 3 } });
    await older;
    assert.match(controls.creditStatusPanel.innerHTML, /Credit check for ₹900: Within the credit limit/);
    confirm();
    const next = select('3');
    assert.equal(controls.creditStatusPanel.style.display, 'none');
    assert.equal(controls.estimateConfirmed.checked, false);
    assert.equal(controls.linkedDealId.value, '');
    assert.equal(controls.proposedOrderValue.value, '');
    requests[4].reject(Error('Offline'));
    await next;
    assert.equal(preview(), undefined);
});
