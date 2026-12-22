<?php $openId = (int)($override_id ?? 0); ?>
<?php include dirname(__DIR__) . '/partials/accounts-nav.php'; ?>
<style>
.credit-tier3 { border: 2px solid #dc3545; background: #fff5f5; }
.credit-tier2 { border: 1px solid #ffc107; }
.credit-action-btn { min-height: 48px; font-size: 1.05rem; }
.credit-breakdown { display: none; }
.credit-breakdown.open { display: block; }
.credit-request-meta { overflow-wrap: anywhere; }
</style>

<div class="page-header">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
            <h1 class="page-title">
                <i class="bi bi-shield-check me-2"></i>Credit approvals
            </h1>
            <p class="page-subtitle mb-0">Director decisions for orders that exceed the party credit limit. Requests that stop dispatch are listed first.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="/admin/reminders" class="btn btn-outline-secondary" title="Send payment reminders">
                <i class="bi bi-envelope-check me-1"></i> Reminders
            </a>
            <button class="btn btn-primary" type="button" onclick="loadQueue()">
                <i class="bi bi-arrow-clockwise me-1"></i> Refresh
            </button>
        </div>
    </div>
</div>

<div id="error-container" class="error-message"></div>
<div id="success-container" class="error-message"></div>
<?php $feedKey = 'ledger'; $mode = 'group'; include dirname(__DIR__) . '/partials/data-as-of-banner.php'; ?>

<div id="volumeStrip" class="small text-muted mb-3"></div>
<div id="queueError" class="alert alert-danger" role="alert" hidden>
    <span id="queueErrorText"></span>
    <button type="button" class="btn btn-outline-danger btn-sm" onclick="loadQueue()">Retry</button>
</div>

<div id="loading" class="loading">
    <div class="spinner-border" role="status"><span class="visually-hidden">Loading...</span></div>
    <p>Loading credit requests…</p>
</div>

<div id="detailPanel" class="d-none mb-4"></div>

<div class="card credit-tier3 mb-4">
    <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
        <strong><i class="bi bi-exclamation-octagon me-2"></i>Hold dispatch — decide first</strong>
        <span class="badge bg-light text-danger" id="tier3Count">0</span>
    </div>
    <div class="card-body" id="tier3List"></div>
</div>

<div class="card credit-tier2 mb-4">
    <div class="card-header bg-warning d-flex justify-content-between align-items-center flex-wrap gap-2">
        <strong><i class="bi bi-collection me-2"></i>Can proceed while waiting</strong>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-success" id="btnBatchApprove" disabled>Approve selected</button>
            <span class="badge bg-dark" id="tier2Count">0</span>
        </div>
    </div>
    <div class="card-body" id="tier2List"></div>
</div>

<script>
const openOverrideId = <?= $openId ?>;
let queueState = { tier2: [], tier3: [] };

function money(v) {
    if (v === null || v === undefined || v === '') return '—';
    return Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function requestLabel(r) {
    const order = r.order_no ? 'Order ' + escapeHtml(r.order_no) : 'No order number';
    const company = r.company_name ? escapeHtml(r.company_name) : '';
    return '<div class="fw-bold">' + escapeHtml(r.party_name) + '</div>' +
        '<div class="small credit-request-meta">' + order + (company ? ' · ' + company : '') + '</div>' +
        '<div class="small">₹' + money(r.proposed_order_value) + ' · overage ₹' + money(r.computed_overage) + '</div>' +
        '<div class="small text-truncate">' + escapeHtml(r.rep_reason || '') + '</div>';
}

async function loadQueue() {
    const loading = document.getElementById('loading');
    const queueError = document.getElementById('queueError');
    loading.style.display = 'block';
    queueError.hidden = true;
    try {
        const [queueRes, volRes] = await Promise.all([
            apiCall('/api/credit/overrides?open_only=1'),
            apiCall('/api/credit/overrides/volume')
        ]);
        queueState = queueRes.data || { tier2: [], tier3: [] };
        renderVolume(volRes.data || {});
        renderLists();
        if (openOverrideId) {
            await openDetail(openOverrideId);
        }
    } catch (e) {
        document.getElementById('queueErrorText').textContent = e.message || 'Could not load credit requests.';
        queueError.hidden = false;
        showError(e.message);
    } finally {
        loading.style.display = 'none';
    }
}

function renderVolume(vol) {
    const waiting = (vol[3] && vol[3].pending) || 0;
    const proceed = (vol[2] && vol[2].pending) || 0;
    document.getElementById('volumeStrip').textContent =
        'Waiting now: ' + ((queueState.tier3 || []).length + (queueState.tier2 || []).length) +
        ' · Hold dispatch: ' + (queueState.tier3 || []).length +
        ' · Can proceed while waiting: ' + (queueState.tier2 || []).length +
        (waiting || proceed ? ' · Pending this period: hold ' + waiting + ', waiting ' + proceed : '');
}

function renderLists() {
    const t3 = queueState.tier3 || [];
    const t2 = queueState.tier2 || [];
    document.getElementById('tier3Count').textContent = String(t3.length);
    document.getElementById('tier2Count').textContent = String(t2.length);
    document.getElementById('tier3List').innerHTML = t3.length
        ? t3.map(cardHtml).join('')
        : '<p class="text-muted mb-0">No orders are waiting on a hold decision.</p>';
    document.getElementById('tier2List').innerHTML = t2.length
        ? '<div class="mb-2"><label class="small"><input type="checkbox" id="t2SelectAll" onchange="toggleAllT2(this.checked)"> Select all</label></div>' + t2.map(tier2Row).join('')
        : '<p class="text-muted mb-0">No orders are waiting while they can proceed.</p>';
    syncBatchButton();
}

function cardHtml(r) {
    return '<button type="button" class="btn btn-outline-danger w-100 text-start mb-2 py-3 credit-action-btn" onclick="openDetail(' + r.id + ')">' +
        requestLabel(r) + '</button>';
}

function tier2Row(r) {
    return '<div class="d-flex align-items-center gap-2 border rounded p-2 mb-2">' +
        '<input type="checkbox" class="form-check-input t2-check" value="' + r.id + '" onchange="syncBatchButton()" style="min-width:1.25rem;min-height:1.25rem">' +
        '<button type="button" class="btn btn-link text-start flex-grow-1 p-0 text-decoration-none" onclick="openDetail(' + r.id + ')">' +
        '<div class="fw-semibold text-dark">' + escapeHtml(r.party_name) + '</div>' +
        '<div class="small text-muted">' + (r.order_no ? 'Order ' + escapeHtml(r.order_no) : 'No order number') +
        (r.company_name ? ' · ' + escapeHtml(r.company_name) : '') +
        ' · ₹' + money(r.proposed_order_value) + ' · ' + escapeHtml(r.rep_reason || '') + '</div></button></div>';
}

function toggleAllT2(on) {
    document.querySelectorAll('.t2-check').forEach(function (el) { el.checked = on; });
    syncBatchButton();
}

function syncBatchButton() {
    const n = document.querySelectorAll('.t2-check:checked').length;
    const btn = document.getElementById('btnBatchApprove');
    btn.disabled = n === 0;
    btn.textContent = n ? ('Approve selected (' + n + ')') : 'Approve selected';
}

document.getElementById('btnBatchApprove').addEventListener('click', async function () {
    const ids = Array.from(document.querySelectorAll('.t2-check:checked')).map(function (el) { return parseInt(el.value, 10); });
    if (!ids.length) return;
    try {
        await apiCall('/api/credit/overrides/batch-approve', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ids: ids })
        });
        showSuccess('Approved ' + ids.length + ' request(s) that could proceed while waiting.');
        document.getElementById('detailPanel').classList.add('d-none');
        await loadQueue();
    } catch (e) {
        showError(e.message);
    }
});

async function openOrderForRequest(event, orderId, companyId) {
    event.preventDefault();
    try {
        if (companyId) {
            const active = await apiCall('/api/companies/active');
            if (Number(active.data && active.data.id) !== Number(companyId)) {
                await apiCall('/api/companies/active', {
                    method: 'POST',
                    body: JSON.stringify({ company_id: Number(companyId) })
                });
            }
        }
        window.location.href = '/orders/' + Number(orderId);
    } catch (e) {
        showError(e.message || 'Could not open this order.');
    }
    return false;
}

async function openDetail(id) {
    const panel = document.getElementById('detailPanel');
    panel.classList.remove('d-none');
    panel.innerHTML = '<div class="card"><div class="card-body">Loading…</div></div>';
    try {
        const res = await apiCall('/api/credit/overrides/' + id);
        panel.innerHTML = detailHtml(res.data);
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (e) {
        showError(e.message);
        panel.classList.add('d-none');
    }
}

function detailHtml(r) {
    const lag = r.lagging_entity || (r.incomplete_feed_entities && r.incomplete_feed_entities[0]) || null;
    const lagName = lag ? (lag.company_name || ('#' + lag.company_id)) : null;
    const missing = (r.incomplete_feed_entities || []).map(function (e) { return e.company_name || ('#' + e.company_id); }).join(', ');
    const breakdown = r.outstanding_breakdown || [];
    const history = r.prior_overrides || [];
    const asOf = r.ledger_as_of ? new Date(r.ledger_as_of.replace(' ', 'T')).toLocaleString() : 'no contributing feed';
    const hold = Number(r.tier) === 3;
    const tierClass = hold ? 'border-danger' : 'border-warning';
    const orderLink = r.order_id
        ? '<a href="/orders/' + Number(r.order_id) + '" onclick="return openOrderForRequest(event, ' + Number(r.order_id) + ', ' + Number(r.company_id || 0) + ')">Order ' + escapeHtml(r.order_no || ('#' + r.order_id)) + '</a>'
            + (r.company_name ? ' <span class="text-muted">(' + escapeHtml(r.company_name) + ')</span>' : '')
        : 'No linked order';

    return '<div class="card ' + tierClass + '">' +
        '<div class="card-body">' +
        '<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">' +
        '<div><div class="text-muted small">Party</div><div class="h4 mb-0">' + escapeHtml(r.party_name) + '</div>' +
        '<div class="small credit-request-meta">' + orderLink +
        (r.company_name ? ' · ' + escapeHtml(r.company_name) : '') + '</div></div>' +
        '<span class="badge ' + (hold ? 'bg-danger' : 'bg-warning text-dark') + '">' +
        (hold ? 'Hold dispatch' : 'Can proceed while waiting') + '</span></div>' +
        '<div class="mb-2"><div class="text-muted small">Aggregate outstanding</div>' +
        '<div class="h5 mb-0">₹' + money(r.outstanding_snapshot) + '</div>' +
        '<button type="button" class="btn btn-link btn-sm px-0" onclick="this.nextElementSibling.classList.toggle(\'open\')">Per-company breakdown</button>' +
        '<div class="credit-breakdown small">' + breakdown.map(function (b) {
            return '<div class="d-flex justify-content-between border-bottom py-1"><span>' + escapeHtml(b.company_name || 'Company') +
                '</span><span>₹' + money(b.outstanding) + (b.as_of ? ' · ' + escapeHtml(b.as_of) : ' · missing') + '</span></div>';
        }).join('') + '</div></div>' +
        '<p class="small mb-2">Ledger as of <strong>' + escapeHtml(asOf) + '</strong>' +
        (lagName ? '. Lagging company: <strong>' + escapeHtml(lagName) + '</strong>' : '') +
        (missing ? '. Missing: ' + escapeHtml(missing) : '') +
        '. Not live.</p>' +
        '<p class="mb-1">Proposed value <strong>₹' + money(r.proposed_order_value) + '</strong> · overage <strong>₹' + money(r.computed_overage) + '</strong></p>' +
        '<p class="mb-3">Reason given: ' + escapeHtml(r.rep_reason || '—') + '</p>' +
        (history.length ? '<details class="mb-3"><summary class="small">Earlier requests for this party (' + history.length + ')</summary>' +
            history.map(function (h) {
                return '<div class="small border-bottom py-1">' + escapeHtml(h.status) + ' · ' +
                    (Number(h.tier) === 3 ? 'Hold dispatch' : 'Can proceed') + ' · ₹' + money(h.proposed_order_value) +
                    ' · ' + escapeHtml(h.requested_at || '') + '</div>';
            }).join('') + '</details>' : '') +
        '<div class="d-grid gap-2">' +
        '<button type="button" class="btn btn-success credit-action-btn" onclick="decide(' + r.id + ', \'approve\')">Approve</button>' +
        '<button type="button" class="btn btn-outline-success credit-action-btn" onclick="showModified(' + r.id + ')">Approve with a new limit</button>' +
        '<button type="button" class="btn btn-outline-danger credit-action-btn" onclick="showReject(' + r.id + ')">Reject</button>' +
        (r.status === 'call_requested'
            ? '<div class="alert alert-info py-2 mb-0">Call requested — still waiting on you.</div>'
            : '<button type="button" class="btn btn-outline-primary credit-action-btn" onclick="decide(' + r.id + ', \'call\')">Call me first</button>') +
        '</div>' +
        '<div id="modifiedBox" class="border rounded p-3 mt-3" hidden>' +
        '<label for="modifiedLimitValue" class="form-label">New group-wide credit limit (₹)</label>' +
        '<input type="number" class="form-control mb-2" id="modifiedLimitValue" min="0.01" step="0.01">' +
        '<button type="button" class="btn btn-success" onclick="confirmModified(' + r.id + ')">Confirm new limit</button>' +
        '</div>' +
        '<div id="rejectBox" class="border rounded p-3 mt-3" hidden>' +
        '<label for="rejectNote" class="form-label">Rejection note</label>' +
        '<textarea class="form-control mb-2" id="rejectNote" rows="2" maxlength="500"></textarea>' +
        '<button type="button" class="btn btn-danger" onclick="confirmReject(' + r.id + ')">Confirm rejection</button>' +
        '</div></div></div>';
}

async function decide(id, action, extra) {
    try {
        await apiCall('/api/credit/overrides/' + id + '/decide', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({ action: action }, extra || {}))
        });
        showSuccess('Credit request updated.');
        document.getElementById('detailPanel').classList.add('d-none');
        await loadQueue();
    } catch (e) {
        showError(e.message);
    }
}

function showModified(id) {
    document.getElementById('rejectBox').hidden = true;
    document.getElementById('modifiedBox').hidden = false;
    document.getElementById('modifiedLimitValue').focus();
}

function showReject(id) {
    document.getElementById('modifiedBox').hidden = true;
    document.getElementById('rejectBox').hidden = false;
    document.getElementById('rejectNote').focus();
}

function confirmModified(id) {
    const val = Number(document.getElementById('modifiedLimitValue').value);
    if (!Number.isFinite(val) || val <= 0) {
        showError('Enter a positive credit limit.');
        return;
    }
    decide(id, 'approve_modified', { modified_limit_value: val });
}

function confirmReject(id) {
    const note = String(document.getElementById('rejectNote').value || '').trim();
    if (!note) {
        showError('A note is required to reject.');
        return;
    }
    decide(id, 'reject', { decision_note: note });
}

document.addEventListener('DOMContentLoaded', loadQueue);
</script>
