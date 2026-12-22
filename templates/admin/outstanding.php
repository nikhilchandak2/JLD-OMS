<?php include __DIR__ . '/../partials/accounts-nav.php'; ?>

<div class="page-header mb-3">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <h1 class="page-title"><i class="bi bi-wallet2 me-2" aria-hidden="true"></i>Outstanding</h1>
            <p class="page-subtitle mb-0">Party balances from the latest ledger when it has been uploaded, otherwise from recorded receivables. These figures are not live.</p>
        </div>
        <button type="button" class="btn btn-outline-primary" onclick="loadOutstanding()">
            <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i> Refresh
        </button>
    </div>
</div>

<div id="error-container" class="error-message"></div>
<div id="success-container" class="error-message"></div>
<?php $feedKey = 'ledger'; $mode = 'group'; include __DIR__ . '/../partials/data-as-of-banner.php'; ?>

<div class="row g-2 g-md-3 mb-4" id="outstandingCards" hidden>
    <div class="col-md-4">
        <div class="card text-center h-100 mb-0">
            <div class="card-body">
                <div class="fs-3 fw-bold text-primary" id="cardParties">-</div>
                <div class="text-muted small">Parties with a balance</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card text-center h-100 mb-0">
            <div class="card-body">
                <div class="fs-3 fw-bold text-primary" id="cardOutstanding">-</div>
                <div class="text-muted small">Total outstanding</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card text-center h-100 mb-0">
            <div class="card-body">
                <div class="fs-3 fw-bold text-danger" id="cardOverLimit">-</div>
                <div class="text-muted small">Over credit limit</div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>Party balances</span>
        <label class="mb-0">
            <span class="visually-hidden">Find a party</span>
            <input type="search" class="form-control form-control-sm" id="outstandingSearch" placeholder="Party name" style="min-width: 14rem;">
        </label>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="outstandingTable">
                <thead>
                    <tr>
                        <th>Party</th>
                        <th class="text-end">Outstanding</th>
                        <th class="text-end">Credit limit</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td colspan="5" class="text-center text-muted p-4">Loading…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
let outstandingRows = [];

function formatMoney(value) {
    return Number(value || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function renderOutstanding() {
    const tbody = document.querySelector('#outstandingTable tbody');
    const query = document.getElementById('outstandingSearch').value.trim().toLowerCase();
    const visible = outstandingRows.filter(row => !query || String(row.party_name || '').toLowerCase().includes(query));
    if (!outstandingRows.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted p-4">No outstanding receivable balances.</td></tr>';
        return;
    }
    if (!visible.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted p-4">No parties match that search.</td></tr>';
        return;
    }
    tbody.innerHTML = visible.map(row => `
        <tr>
            <td>${escapeHtml(row.party_name)}</td>
            <td class="text-end">${formatMoney(row.outstanding)}</td>
            <td class="text-end">${row.credit_limit != null ? formatMoney(row.credit_limit) : '—'}</td>
            <td>${row.over_limit ? '<span class="badge bg-danger">Over credit limit</span>' : '<span class="badge bg-success">Within limit</span>'}</td>
            <td class="text-end">
                <a class="btn btn-sm btn-outline-primary" href="/admin/parties?party_id=${Number(row.party_id)}">Open party</a>
            </td>
        </tr>
    `).join('');
}

async function loadOutstanding() {
    const tbody = document.querySelector('#outstandingTable tbody');
    const cards = document.getElementById('outstandingCards');
    cards.hidden = true;
    tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted p-4"><span role="status">Loading…</span></td></tr>';
    try {
        const response = await apiCall('/api/crm/receivables/aging');
        outstandingRows = response.data || [];
        document.getElementById('cardParties').textContent = outstandingRows.length;
        document.getElementById('cardOutstanding').textContent = formatMoney(outstandingRows.reduce((sum, row) => sum + Number(row.outstanding || 0), 0));
        document.getElementById('cardOverLimit').textContent = outstandingRows.filter(row => row.over_limit).length;
        cards.hidden = false;
        renderOutstanding();
    } catch (error) {
        tbody.innerHTML = `<tr><td colspan="5" class="text-center p-4">
            <span role="alert" class="text-danger">${escapeHtml(error.message || 'Could not load outstanding.')}</span>
            <button type="button" class="btn btn-outline-primary ms-2" onclick="loadOutstanding()">Retry</button>
        </td></tr>`;
    }
}

document.getElementById('outstandingSearch').addEventListener('input', renderOutstanding);
document.addEventListener('DOMContentLoaded', loadOutstanding);
</script>
