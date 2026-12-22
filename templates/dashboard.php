<?php
$dashboardCompany = (int)($active_company['id'] ?? 0);
$companyLabel = htmlspecialchars($active_company['name'] ?? '', ENT_QUOTES, 'UTF-8');
if (!$dashboardCompany): ?>
    <h1 class="page-title">Dashboard</h1>
    <p class="alert alert-warning">Select an active company in the header to see today's work.</p>
<?php return; endif; ?>

<style>
.daily-work { display: grid; gap: 1rem; font-variant-numeric: tabular-nums; }
.daily-work .card { margin: 0; min-width: 0; border: 1px solid var(--jld-border); }
.daily-work h2 { color: var(--jld-primary); font-size: 1rem; font-weight: 650; margin: 0; }
.daily-work :is(.work-link, .work-heading) {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    padding: .9rem 1rem;
    overflow-wrap: anywhere;
    color: var(--jld-primary);
    text-decoration: none;
}
.daily-work .work-link { flex-direction: row; font-size: .9rem; }
.daily-work .work-heading { border-bottom: 1px solid var(--jld-border); }
.daily-work section .work-link + .work-link { border-top: 1px solid var(--jld-border); }
.daily-work .work-link:is(:hover, :focus-visible) { background: var(--oms-tint); }
.daily-work .work-link:focus-visible { outline: 2px solid var(--jld-primary); outline-offset: -2px; }
.daily-work small { display: block; color: var(--jld-dark-gray); font-size: .8rem; font-weight: 400; }
.work-count { display: flex; align-items: center; gap: .5rem; font-size: 1.55rem; }
.work-count i { font-size: .8rem; }
.work-actions, .work-details, .work-side { display: grid; gap: .75rem; }
.work-details { align-items: start; }
.work-side .work-link { padding-block: .72rem; }
.work-side .work-link strong { font-size: 1.05rem; }
.work-when { flex-shrink: 0; text-align: right; }
.work-when .late { color: #aa2735; font-weight: 600; }
.work-when .due { color: #865000; font-weight: 600; }
@media (min-width: 768px) {
    .work-actions { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .work-details { grid-template-columns: minmax(0, 2fr) minmax(16rem, 1fr); }
}
@media (max-width: 575.98px) {
    .daily-work { gap: .75rem; }
    .work-actions { gap: .4rem; }
    .daily-work .work-link { padding: .7rem; }
    .work-when { font-size: .8rem; }
}
</style>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
    <div>
        <h1 class="page-title mb-1">Today's work</h1>
        <p class="page-subtitle text-break"><strong><?= $companyLabel ?></strong>
            <span id="dashboardUpdated" role="status"></span>
        </p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-primary" id="dashboardRefresh" onclick="loadDashboard()">
            <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>
            <span id="dashboardRefreshLabel">Refresh</span>
        </button>
        <a class="btn btn-primary" id="dashboardNewOrder" href="/orders/new"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> New Order</a>
    </div>
</div>
<div id="dashboardError" class="alert alert-danger" role="alert" hidden></div>
<div id="loading" class="mb-3" role="status">
    <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Loading today's work…
</div>
<div class="daily-work" id="summaryCards" aria-busy="true">
    <nav class="work-actions" aria-label="Open work">
        <a class="card work-link" href="/dispatch">
            <span><strong>Dispatch Queue</strong><small>Orders in queue · All dates</small></span>
            <span class="work-count"><strong id="queueTotal">—</strong><i class="bi bi-chevron-right" aria-hidden="true"></i></span>
        </a>
        <a class="card work-link" href="/dispatch/handoffs#invoice-review">
            <span><strong>Invoice review</strong><small>Flagged for Accounts · All dates</small></span>
            <span class="work-count"><strong id="invoiceReview">—</strong><i class="bi bi-chevron-right" aria-hidden="true"></i></span>
        </a>
        <a class="card work-link" href="/admin/credit-approvals">
            <span><strong>Credit approvals</strong><small>Open requests · All companies</small></span>
            <span class="work-count"><strong id="creditApprovals">—</strong><i class="bi bi-chevron-right" aria-hidden="true"></i></span>
        </a>
    </nav>
    <div class="work-details">
        <section class="card">
            <div class="work-heading flex-wrap">
                <div>
                    <h2>Dispatch priorities</h2>
                    <small class="mt-1">Overdue and due today first, then urgent and oldest orders.</small>
                </div>
                <a class="small fw-semibold" href="/dispatch">Full queue <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </div>
            <div id="priorityOrders"></div>
        </section>
        <div class="work-side">
            <section class="card">
                <div class="work-heading"><h2>Orders</h2><a class="small fw-semibold" href="/reports">Reports</a></div>
                <a class="work-link" id="todayLink" href="/orders?start_date=<?= date('Y-m-d') ?>&amp;end_date=<?= date('Y-m-d') ?>">
                    Orders dated today <strong id="ordersToday">—</strong>
                </a>
                <a class="work-link" href="/orders?status=pending,partial">
                    <span>Pending Orders<small>Pending and partial · All dates</small></span>
                    <strong id="pendingOrders">—</strong>
                </a>
                <a class="work-link" href="/orders">Total Orders <strong id="totalOrders">—</strong></a>
            </section>
            <section class="card">
                <div class="work-heading"><h2>Fleet</h2><small>All companies</small></div>
                <a class="work-link" href="/vehicles">
                    <span>Active Vehicles<small><span id="totalVehicles">—</span> total vehicles</small></span>
                    <strong id="activeVehicles">—</strong>
                </a>
                <a class="work-link" href="/trips">
                    <span>Today's Trips<small><span id="totalTrips">—</span> total trips</small></span>
                    <strong id="todayTrips">—</strong>
                </a>
                <a class="work-link fw-semibold" href="/tracking">Live Vehicle Tracking <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </section>
        </div>
    </div>
    <small id="dashboardUnavailable" hidden>— means a count is unavailable. Open the relevant page to check.</small>
</div>

<script>
async function loadDashboard() {
    const refresh = document.getElementById('dashboardRefresh');
    if (refresh.disabled) return;
    const label = document.getElementById('dashboardRefreshLabel');
    const error = document.getElementById('dashboardError');
    const loading = document.getElementById('loading');
    const cards = document.getElementById('summaryCards');
    refresh.disabled = true;
    label.textContent = 'Refresh';
    error.hidden = true;
    loading.hidden = false;
    cards.setAttribute('aria-busy', 'true');

    try {
        const { data } = await apiCall('/api/dashboard/summary');
        if (data?.work && data.work.company_id !== <?= $dashboardCompany ?>) {
            updateSummaryCards({});
            error.textContent = 'The active company changed. Reload this page before opening a queue.';
            error.hidden = false;
            cards.hidden = true;
            document.getElementById('dashboardNewOrder').hidden = true;
            label.textContent = 'Reload';
            refresh.onclick = () => window.location.reload();
            return;
        }
        if (data?.totals?.orders == null || data?.pending?.orders == null ||
            !Array.isArray(data.work?.dispatch?.orders) || data.work.dispatch.total == null ||
            !/^\d{4}-\d{2}-\d{2}$/.test(data.work.date) || !data.work.updated || data.work.orders_today == null) {
            throw new Error('Incomplete dashboard summary.');
        }
        updateSummaryCards(data);
        cards.hidden = false;
    } catch {
        updateSummaryCards({});
        error.textContent = 'Could not load today’s work. Select Retry to try again.';
        error.hidden = false;
        label.textContent = 'Retry';
    } finally {
        loading.hidden = true;
        cards.setAttribute('aria-busy', 'false');
        refresh.disabled = false;
    }
}

function updateSummaryCards(summary) {
    const work = summary.work;
    const vehicleStats = summary.vehicle_tracking || {};
    document.getElementById('dashboardUpdated').textContent = work ? ` · Updated ${work.updated}` : '';
    document.getElementById('queueTotal').textContent = work?.dispatch.total ?? '—';
    document.getElementById('invoiceReview').textContent = work?.invoice_review ?? '—';
    document.getElementById('creditApprovals').textContent = work?.credit_approvals_all_companies ?? '—';
    document.getElementById('ordersToday').textContent = work?.orders_today ?? '—';
    if (work) document.getElementById('todayLink').href = `/orders?start_date=${work.date}&end_date=${work.date}`;
    document.getElementById('totalOrders').textContent = summary.totals?.orders ?? '—';
    document.getElementById('pendingOrders').textContent = summary.pending?.orders ?? '—';
    document.getElementById('activeVehicles').textContent = vehicleStats.active_vehicles ?? '—';
    document.getElementById('totalVehicles').textContent = vehicleStats.total_vehicles ?? '—';
    document.getElementById('todayTrips').textContent = vehicleStats.today_trips ?? '—';
    document.getElementById('totalTrips').textContent = vehicleStats.total_trips ?? '—';
    document.getElementById('dashboardUnavailable').hidden = !work || [
        work.invoice_review, work.credit_approvals_all_companies, vehicleStats.active_vehicles,
        vehicleStats.total_vehicles, vehicleStats.today_trips, vehicleStats.total_trips
    ].every(value => value != null);
    const list = document.getElementById('priorityOrders');
    list.innerHTML = '';
    if (!work) return;
    if (work.dispatch.total === 0) {
        list.innerHTML = '<p class="p-4 text-center text-muted mb-0">No orders in the dispatch queue.</p>';
        return;
    }
    const rows = work.dispatch.orders.map(order => {
        const due = order.scheduled_dispatch_date;
        const timing = !due ? 'Not scheduled' : due < work.date
            ? `<span class="late">Overdue · ${formatDate(due)}</span>`
            : due === work.date ? '<span class="due">Due today</span>' : `Due ${formatDate(due)}`;
        const trucks = Number(order.remaining_trucks);
        return `<a class="work-link" href="/orders/${Number(order.id)}?return=%2Fdashboard">
            <span>
                <strong>${escapeHtml(order.party_name)}</strong>
                ${order.priority === 'urgent' ? '<span class="badge bg-warning ms-1">Urgent</span>' : ''}
                <small>${escapeHtml(order.order_no)} · ${escapeHtml(order.product_name)}</small>
                <small>Ordered ${formatDate(order.order_date)}</small>
            </span>
            <span class="work-when">
                <strong>${trucks} truck${trucks === 1 ? '' : 's'} left</strong>
                <small>${timing}</small>
            </span>
        </a>`;
    }).join('');
    list.innerHTML = rows + (work.dispatch.total > work.dispatch.orders.length
        ? `<a class="work-link justify-content-center fw-semibold" href="/dispatch">View all ${Number(work.dispatch.total)} orders in queue →</a>` : '');
}

document.addEventListener('DOMContentLoaded', loadDashboard);
</script>

