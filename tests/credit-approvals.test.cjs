const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');

const template = readFileSync(require.resolve('../templates/admin/credit-approvals.php'), 'utf8');
const create = readFileSync(require.resolve('../templates/new-order.php'), 'utf8');
const detail = readFileSync(require.resolve('../templates/order-detail.php'), 'utf8');

test('credit approvals use plain language, show the order, and avoid prompt()', () => {
    assert.match(template, /Credit approvals/);
    assert.doesNotMatch(template, /Credit gate/);
    assert.doesNotMatch(template, /prompt\(/);
    assert.match(template, /id="modifiedLimitValue"/);
    assert.match(template, /id="rejectNote"/);
    assert.match(template, /Hold dispatch — decide first/);
    assert.match(template, /r\.order_no/);
    assert.match(template, /id="queueError"/);
});

test('order entry keeps credit confirmation and hides optional fields until opened', () => {
    assert.match(create, /id="estimateConfirmed"/);
    assert.match(create, /id="moreOrderOptions"/);
    assert.match(create, /1\. Customer and grades/);
    assert.match(create, /3\. Order amount and credit/);
    assert.match(create, /Order amount \(₹\)/);
    assert.doesNotMatch(create, /Estimated total/);
    assert.match(create, /4\. Review order/);
});

test('order detail names the hold and the creator', () => {
    assert.match(detail, /Waiting for Director approval/);
    assert.match(detail, /id="createdByName"/);
    assert.match(detail, /No loads recorded yet/);
});
