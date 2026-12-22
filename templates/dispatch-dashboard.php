<?php
$title = 'Dispatch Queue';
include __DIR__ . '/partials/dispatch-nav.php';
?>

<div class="page-header mb-3">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <h1 class="page-title">
                <i class="bi bi-truck-flatbed me-2" aria-hidden="true"></i>Dispatch Queue
            </h1>
            <p class="page-subtitle text-break">
                <strong><?= htmlspecialchars($active_company['name'] ?? 'All companies', ENT_QUOTES, 'UTF-8') ?></strong>
                · Upload the Busy invoice to record dispatch. Overdue and urgent orders come first. Credit holds stay off this list.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#busyUploadModal">
                <i class="bi bi-upload me-1" aria-hidden="true"></i> Upload Busy invoice
            </button>
            <button type="button" class="btn btn-outline-primary" onclick="loadDispatchQueue()">
                <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i> Refresh
            </button>
        </div>
    </div>
</div>
<?php include __DIR__ . '/partials/dispatch-howto.php'; ?>

<div id="error-container" class="error-message"></div>
<div id="success-container" class="error-message"></div>
<?php $feedKey = 'ledger'; $mode = 'group'; include __DIR__ . '/partials/data-as-of-banner.php'; ?>
<?php $feedKey = 'dispatch_day_file'; $mode = 'group'; include __DIR__ . '/partials/data-as-of-banner.php'; ?>

<div class="row g-2 g-md-3 mb-4" id="summaryCards" hidden>
    <div class="col-md-3 col-6">
        <div class="card text-center h-100 mb-0">
            <div class="card-body">
                <div class="fs-3 fw-bold text-primary" id="cardPending">-</div>
                <div class="text-muted small">Orders Pending</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card text-center h-100 mb-0">
            <div class="card-body">
                <div class="fs-3 fw-bold text-primary" id="cardPartial">-</div>
                <div class="text-muted small">Partially Dispatched</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card text-center h-100 mb-0">
            <div class="card-body">
                <div class="fs-3 fw-bold text-primary" id="cardTrucksRemaining">-</div>
                <div class="text-muted small">Trucks Remaining</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card text-center h-100 mb-0">
            <div class="card-body">
                <div class="fs-3 fw-bold text-success" id="cardDispatchedToday">-</div>
                <div class="text-muted small">Trucks Dispatched Today</div>
            </div>
        </div>
    </div>
</div>

<div id="loading" class="loading" role="status">
    <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Loading dispatch queue…
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-list-check me-2"></i>Orders Awaiting Dispatch</span>
        <label class="mb-0">
            <span class="visually-hidden">Find an order</span>
            <input type="search" class="form-control form-control-sm" id="queueSearch" placeholder="Order, party or product" style="min-width: 14rem;">
        </label>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped align-middle" id="queueTable">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Party / Product</th>
                        <th>Remaining</th>
                        <th>Due</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
        <div id="emptyState" class="text-muted text-center" style="display: none; padding: 1rem 0;">
            No orders pending dispatch.
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-receipt me-2"></i>Recent Dispatches</span>
        <div class="d-flex gap-2">
            <a href="/dispatch/history" class="btn btn-sm btn-outline-primary">View full history</a>
            <button type="button" class="btn btn-sm btn-outline-secondary" aria-label="Refresh recent dispatches" onclick="loadRecentDispatches()"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-striped mb-0" id="recentDispatchesTable">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Order</th>
                        <th>Party</th>
                        <th>Trucks</th>
                        <th>Rate (₹/MT)</th>
                        <th>Weight (MT)</th>
                        <th>Transport</th>
                        <th>Busy Inv.</th>
                    </tr>
                </thead>
                <tbody><tr><td colspan="8" class="text-center text-muted p-3">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="busyUploadModal" tabindex="-1" aria-labelledby="busyUploadTitle">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="busyUploadTitle"><i class="bi bi-file-earmark-spreadsheet me-2" aria-hidden="true"></i>Upload Busy invoice</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="busyUploadForm">
                <div class="modal-body">
                    <p class="text-muted">
                        Upload a Busy PDF or CSV to create or update dispatches
                        <?php if (!empty($active_company['name'])): ?>
                            for <strong><?= htmlspecialchars($active_company['name'], ENT_QUOTES, 'UTF-8') ?></strong>
                        <?php endif; ?>.
                    </p>
                    <div class="alert alert-info py-2 small">
                        <strong>PDF:</strong> Busy tax invoice — party, weight, rate ₹/MT, vehicle no.<br>
                        <strong>CSV (Supply Outward Register):</strong>
                        Party Name, Date, Rawana No, Truck No., Invoice, Item, Item Rate, Qty (MT), MC Name.<br>
                        Each row = one truck. Qty is loading weight in MT.<br>
                        One upload updates dispatches <strong>and</strong>
                        <a href="/dispatch/daily">Today's Busy invoices</a> so each invoice can be linked to an order.
                    </div>
                    <div class="mb-3">
                        <label for="busyInvoiceFile" class="form-label">Invoice file (PDF or CSV) <span class="text-danger">*</span></label>
                        <input type="file" class="form-control" id="busyInvoiceFile" name="file" accept=".pdf,.csv,application/pdf" required>
                    </div>
                    <div id="busyUploadResult" class="d-none" role="status"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary" id="busyUploadBtn">
                        <span class="spinner-border spinner-border-sm d-none" id="busyUploadSpinner"></span>
                        Import &amp; Update Dispatches
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let queueOrders = [];

function queueToday() {
    if (typeof omsToday === 'function') return omsToday();
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
}

function dueState(order, today) {
    const due = order.scheduled_dispatch_date;
    if (!due) return { rank: 3, label: 'Not scheduled', tone: 'text-muted' };
    if (due < today) return { rank: 0, label: 'Overdue · ' + formatDate(due), tone: 'text-danger fw-semibold' };
    if (due === today) return { rank: 1, label: 'Due today', tone: 'text-primary fw-semibold' };
    return { rank: 2, label: 'Due ' + formatDate(due), tone: 'text-primary fw-semibold' };
}

function sortQueue(orders, today) {
    return orders.slice().sort((a, b) => {
        const due = dueState(a, today).rank - dueState(b, today).rank;
        if (due) return due;
        const urgent = (b.priority === 'urgent') - (a.priority === 'urgent');
        if (urgent) return urgent;
        const date = String(a.order_date || '').localeCompare(String(b.order_date || ''));
        if (date) return date;
        return Number(a.id) - Number(b.id);
    });
}

function matchesQueueSearch(order, query) {
    if (!query) return true;
    return [order.order_no, order.party_name, order.product_name, order.company_name]
        .some(value => String(value || '').toLowerCase().includes(query));
}

function renderDispatchQueue() {
    const tbody = document.querySelector('#queueTable tbody');
    const emptyState = document.getElementById('emptyState');
    const today = queueToday();
    const query = document.getElementById('queueSearch').value.trim().toLowerCase();
    const visible = sortQueue(queueOrders, today).filter(order => matchesQueueSearch(order, query));

    if (!queueOrders.length) {
        tbody.innerHTML = '';
        emptyState.textContent = 'No orders pending dispatch.';
        emptyState.style.display = 'block';
        return;
    }
    if (!visible.length) {
        tbody.innerHTML = '';
        emptyState.textContent = 'No queue orders match that search.';
        emptyState.style.display = 'block';
        return;
    }

    emptyState.style.display = 'none';
    tbody.innerHTML = visible.map(o => {
        const due = dueState(o, today);
        const remaining = Number(o.remaining_trucks) || 0;
        const ordered = Number(o.order_qty_trucks) || 0;
        const held = o.credit_gate_status === 'blocked' || o.credit_gate_status === 'pending_director';
        return `
        <tr class="${due.rank === 0 ? 'table-warning' : ''}">
            <td>
                <a href="/orders/${o.id}" class="fw-bold">${escapeHtml(o.order_no)}</a>
                <div class="d-flex flex-wrap gap-1 mt-1">
                    ${o.priority === 'urgent' ? '<span class="badge bg-danger">Urgent</span>' : ''}
                    ${o.status === 'partial' ? '<span class="badge bg-info text-dark">Partial</span>' : ''}
                    ${held ? '<span class="badge bg-warning text-dark">Dispatch on hold</span>' : ''}
                </div>
                <div><small class="text-muted">${escapeHtml(o.company_name || '')} · ${o.age_days} day${Number(o.age_days) === 1 ? '' : 's'}</small></div>
            </td>
            <td>
                <div>${escapeHtml(o.party_name)}</div>
                <small class="text-muted">${escapeHtml(o.product_name)}</small>
            </td>
            <td>
                <span class="badge bg-primary">${remaining} left</span>
                <div><small class="text-muted">${o.total_dispatched} of ${ordered} dispatched</small></div>
            </td>
            <td><span class="${due.tone}">${due.label}</span></td>
            <td class="text-end text-nowrap">
                <a href="/orders/${o.id}" class="btn btn-sm btn-outline-primary" aria-label="View order" title="View order">
                    <i class="bi bi-eye"></i><span class="d-none d-md-inline ms-1">View</span>
                </a>
            </td>
        </tr>`;
    }).join('');
}

async function loadDispatchQueue() {
    const loading = document.getElementById('loading');
    const tbody = document.querySelector('#queueTable tbody');
    const emptyState = document.getElementById('emptyState');
    const cards = document.getElementById('summaryCards');

    cards.hidden = true;
    loading.style.display = 'block';
    tbody.innerHTML = '';
    emptyState.style.display = 'none';

    try {
        const response = await apiCall('/api/dispatch/pending');
        const summary = response.data.summary || {};
        queueOrders = response.data.orders || [];

        document.getElementById('cardPending').textContent = summary.pending_orders ?? 0;
        document.getElementById('cardPartial').textContent = summary.partial_orders ?? 0;
        document.getElementById('cardTrucksRemaining').textContent = summary.trucks_remaining ?? 0;
        document.getElementById('cardDispatchedToday').textContent = summary.dispatched_today_trucks ?? 0;
        cards.hidden = false;
        renderDispatchQueue();
    } catch (error) {
        tbody.innerHTML = `<tr><td colspan="5" class="text-center p-3">
            <span role="alert" class="text-danger">${escapeHtml(error.message || 'Could not load dispatch queue.')}</span>
            <button type="button" class="btn btn-outline-primary ms-2" onclick="loadDispatchQueue()">Retry</button>
        </td></tr>`;
    } finally {
        loading.style.display = 'none';
    }
}

function formatTransportDoc(d) {
    let text = '—';
    if (d.eway_bill_no) text = escapeHtml(d.eway_bill_no) + ' <span class="badge bg-primary">E-way</span>';
    else if (d.rawana_no) text = escapeHtml(d.rawana_no) + ' <span class="badge bg-secondary">Rawana</span>';
    if (d.has_eway_bill_file || d.eway_bill_file_path) {
        text += ` <a href="/api/dispatches/${d.id}/eway-bill-file" target="_blank" aria-label="Open E-way bill" class="btn btn-sm btn-outline-primary py-0 px-1"><i class="bi bi-file-earmark-pdf"></i></a>`;
    }
    return text;
}

document.getElementById('queueSearch').addEventListener('input', renderDispatchQueue);

document.addEventListener('DOMContentLoaded', function() {
    loadDispatchQueue();
    loadRecentDispatches();
    if (window.location.hash === '#busyUploadModal') {
        document.querySelector('[data-bs-target="#busyUploadModal"]').click();
        history.replaceState(history.state, '', location.pathname + location.search);
    }
});

async function loadRecentDispatches() {
    const tbody = document.querySelector('#recentDispatchesTable tbody');
    tbody.innerHTML = '<tr><td colspan="8" class="text-center p-3"><span role="status">Loading…</span></td></tr>';
    try {
        const response = await apiCall('/api/dispatches?limit=10');
        const rows = response.data || [];
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted p-3">No dispatches yet</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map(d => `
            <tr>
                <td>${formatDate(d.dispatch_date)}</td>
                <td><a href="/orders/${d.order_id}"><strong>${escapeHtml(d.order_no || '')}</strong></a></td>
                <td>${escapeHtml(d.party_name || '—')}</td>
                <td>${d.dispatch_qty_trucks}</td>
                <td>${d.product_rate != null ? Number(d.product_rate).toLocaleString('en-IN', { minimumFractionDigits: 2 }) : '—'}</td>
                <td>${d.loading_weight_tons != null ? Number(d.loading_weight_tons).toLocaleString('en-IN', { minimumFractionDigits: 3 }) : '<span class="badge bg-warning text-dark">Awaiting weight</span>'}</td>
                <td>${formatTransportDoc(d)}</td>
                <td>${d.busy_invoice_no ? escapeHtml(d.busy_invoice_no) : '—'}</td>
            </tr>
        `).join('');
    } catch (error) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center p-3">
            <span role="alert" class="text-danger">${escapeHtml(error.message || 'Could not load recent dispatches.')}</span>
            <button type="button" class="btn btn-outline-primary ms-2" onclick="loadRecentDispatches()">Retry</button>
        </td></tr>`;
    }
}

document.getElementById('busyUploadForm').addEventListener('submit', async function(e) {
    e.preventDefault();

    const fileInput = document.getElementById('busyInvoiceFile');
    const submitBtn = document.getElementById('busyUploadBtn');
    const spinner = document.getElementById('busyUploadSpinner');
    const resultBox = document.getElementById('busyUploadResult');

    if (!fileInput.files || !fileInput.files[0]) {
        showError('Please select a Busy invoice PDF or CSV file.');
        return;
    }

    const formData = new FormData();
    formData.append('file', fileInput.files[0]);
    formData.append('csrf_token', <?= json_encode($csrf_token ?? '') ?>);

    submitBtn.disabled = true;
    spinner.classList.remove('d-none');
    resultBox.classList.add('d-none');

    try {
        const response = await fetch('/api/busy/invoices/upload', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': <?= json_encode($csrf_token ?? '') ?>
            }
        });

        const data = await response.json();
        if (!response.ok) {
            const details = Array.isArray(data.details) ? data.details : [];
            if (details.length > 0) {
                resultBox.className = 'alert alert-danger';
                resultBox.innerHTML = `<strong>${escapeHtml(data.error || 'Upload failed')}</strong><ul class="mb-0 mt-2">${details.map(d => `<li>${escapeHtml(d)}</li>`).join('')}</ul>`;
                resultBox.classList.remove('d-none');
                showError('');
                return;
            }
            throw new Error(data.error || data.message || 'Upload failed');
        }

        const details = (data.data?.details || []).map(row => {
            if (row.status === 'success') {
                const orderLink = row.order_id
                    ? `<a href="/orders/${row.order_id}" class="ms-1">View order</a>`
                    : '';
                return `<li class="text-success">${escapeHtml(row.invoice_no)} → Order ${escapeHtml(row.order_no)} (${row.action})${orderLink}</li>`;
            }
            if (row.status === 'unmapped') {
                return `<li class="text-warning">${escapeHtml(row.invoice_no)}: Dispatch not mapped to any order — <a href="/dispatch/daily">view daily list</a></li>`;
            }
            return `<li class="text-danger">${escapeHtml(row.invoice_no)}: ${escapeHtml(row.error || 'Failed')}</li>`;
        }).join('');

        const hasIssues = (data.data?.failed > 0) || (data.data?.unmapped > 0);
        resultBox.className = 'alert ' + (hasIssues ? 'alert-warning' : 'alert-success');
        const historyLink = `<div class="mt-2"><a href="/dispatch/uploads">View upload history</a></div>`;
        resultBox.innerHTML = `<strong>${escapeHtml(data.message || 'Done')}</strong><ul class="mb-0 mt-2">${details}</ul>${historyLink}`;
        resultBox.classList.remove('d-none');

        if ((data.data?.successful > 0) || (data.data?.unmapped > 0)) {
            showSuccess(data.message || 'Invoices imported.');
            await loadDispatchQueue();
            await loadRecentDispatches();
        }
    } catch (error) {
        resultBox.className = 'alert alert-danger';
        resultBox.textContent = error.message || 'Upload failed.';
    } finally {
        submitBtn.disabled = false;
        spinner.classList.add('d-none');
    }
});
</script>
