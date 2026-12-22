<style>
    #partyResults .party-bar { height: .5rem; background: var(--jld-light-gray); }
    #partyResults .party-bar > div { height: 100%; background: var(--jld-primary); }
    #partiesTable th:first-child { min-width: 10rem; overflow-wrap: anywhere; }
    @media (max-width: 767.98px) {
        #partiesTable thead { position: absolute; clip-path: inset(50%); width: 1px; overflow: hidden; }
        #partiesTable tbody, #partiesTable tr, #partiesTable th { display: block; }
        #partiesTable tr { padding: .75rem 1rem; border-bottom: 1px solid var(--jld-border); }
        #partiesTable tbody th, #partiesTable tbody td { border: 0; padding: .25rem 0; }
        #partiesTable tbody td { display: flex; justify-content: space-between; gap: .5rem; }
        #partiesTable tbody td::before { content: attr(data-label); color: var(--bs-secondary-color); }
    }
</style>
<?php include __DIR__ . '/partials/reports-nav.php'; ?>
<?php include __DIR__ . '/partials/reports-dates.php'; ?>
<div class="page-header">
    <div class="d-flex flex-wrap gap-3 justify-content-between align-items-start">
        <div>
            <h1 class="page-title">
                <i class="bi bi-people me-2"></i>Party activity
            </h1>
            <p class="page-subtitle">
                <?php if (!empty($active_company)): ?>
                    Includes parties that ordered from <?= htmlspecialchars($active_company['name'], ENT_QUOTES, 'UTF-8') ?> on or before the end date.
                <?php else: ?>
                    All companies and all parties.
                <?php endif; ?>
                Activity is based on orders in the selected period, not account status.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (in_array($user['role'] ?? '', ['admin', 'entry'], true)): ?>
                <a href="/admin/parties" class="btn btn-outline-primary">Manage Parties</a>
                <a href="/orders/new" class="btn btn-outline-primary">New Order</a>
            <?php endif; ?>
            <a href="/orders/analytics" class="btn btn-outline-primary">Orders &amp; dispatches</a>
        </div>
    </div>
</div>

<form class="card mb-3" id="partyFilters">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-sm-6 col-lg-3">
                <label for="filterStartDate" class="form-label">Order date from</label>
                <input type="date" class="form-control" id="filterStartDate" required value="<?= htmlspecialchars($omsStart30) ?>">
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="filterEndDate" class="form-label">Through (inclusive)</label>
                <input type="date" class="form-control" id="filterEndDate" required value="<?= htmlspecialchars($omsToday) ?>">
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="filterActivity" class="form-label">Activity in period</label>
                <select class="form-select" id="filterActivity">
                    <option value="">All parties</option>
                    <option value="active">Active (1+ orders)</option>
                    <option value="inactive">Inactive (0 orders)</option>
                    <option value="high">High activity (5+ orders)</option>
                </select>
            </div>
            <div class="col-sm-6 col-lg-3 d-flex align-items-end">
                <button class="btn btn-primary w-100" type="submit">
                    <i class="bi bi-search me-1"></i> Apply Filters
                </button>
            </div>
        </div>
    </div>
</form>

<div id="error-container" class="error-message"></div>
<div id="loading" class="loading" role="status">
    <div class="spinner-border spinner-border-sm me-2" aria-hidden="true"></div>Loading party analytics…
</div>
<div id="partyResults" hidden>
    <p id="appliedPeriod" class="small text-muted" role="status"></p>
    <div class="row g-3 mb-3" id="partiesSummary"></div>
    <div class="row g-3 mb-3" id="partyCharts">
        <div class="col-lg-7">
            <div class="card h-100">
                <h2 class="card-header h6">Top 10 parties by orders</h2>
                <div class="card-body" id="topPartiesChart"></div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <h2 class="card-header h6">Parties by activity</h2>
                <div class="card-body" id="activityChart"></div>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h6 mb-0">Party activity in period</h2>
            <span id="partyRange" class="small text-muted"></span>
        </div>
        <p id="noParties" class="text-center text-muted p-4 mb-0" hidden>No parties match this period and activity filter.</p>
        <div class="table-responsive">
            <table class="table" id="partiesTable">
                <thead>
                    <tr>
                        <th scope="col">Party</th>
                        <th scope="col" class="text-end">Orders</th>
                        <th scope="col" class="text-end">Trucks ordered</th>
                        <th scope="col" class="text-end">Pending / partial</th>
                        <th scope="col">Last order in period</th>
                        <th scope="col">Activity</th>
                    </tr>
                </thead>
                <tbody id="partyRows"></tbody>
            </table>
        </div>
        <nav aria-label="Party pages" id="pagination" hidden>
            <div class="d-flex flex-wrap gap-2 align-items-center justify-content-center py-3">
                <button type="button" class="btn btn-sm btn-outline-primary" id="previousPage">Previous</button>
                <span class="small" id="pageNumber"></span>
                <button type="button" class="btn btn-sm btn-outline-primary" id="nextPage">Next</button>
            </div>
        </nav>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const byId = id => document.getElementById(id);
    const pageSize = 50;
    const number = value => Number(value).toLocaleString('en-IN');
    let requestId = 0;

    function applyFilters() {
        const activity = byId('filterActivity');
        const filters = {
            start_date: byId('filterStartDate').value,
            end_date: byId('filterEndDate').value,
            activity: activity.value
        };
        return loadPage(filters, activity.selectedOptions[0].text, 0);
    }

    async function loadPage(filters, label, offset) {
        const request = ++requestId;
        byId('partyResults').hidden = true;
        byId('loading').style.display = 'block';
        showError('');
        try {
            if (!filters.start_date || !filters.end_date || filters.start_date > filters.end_date) {
                throw new Error('Choose a start date on or before the end date.');
            }
            const params = new URLSearchParams({ ...filters, offset, limit: pageSize });
            const response = await apiCall(`/api/analytics/parties?${params}`);
            if (request !== requestId) return;
            if (!response.success || !response.data?.pagination) {
                throw new Error(response.error || 'Could not load party analytics. Please try again.');
            }
            const { parties, summary, pagination, top_parties, activity_distribution } = response.data;
            if (offset && !parties.length) return loadPage(filters, label, 0);

            byId('appliedPeriod').textContent = `${formatDate(filters.start_date)} – ${formatDate(filters.end_date)} · ${label} · Totals across all matching pages`;
            renderSummary(summary);
            renderCharts(top_parties, activity_distribution, summary.total_parties);
            renderRows(parties);
            const { total, limit, has_more } = pagination;
            byId('partyRange').textContent = total ? `${offset + 1}–${offset + parties.length} of ${number(total)}` : '';
            byId('pagination').hidden = total <= limit;
            byId('pageNumber').textContent = `Page ${offset / limit + 1} of ${Math.ceil(total / limit)}`;
            byId('previousPage').disabled = offset === 0;
            byId('nextPage').disabled = !has_more;
            byId('previousPage').onclick = () => loadPage(filters, label, offset - limit);
            byId('nextPage').onclick = () => loadPage(filters, label, offset + limit);
            byId('partyResults').hidden = false;
        } catch (error) {
            if (request === requestId) showError(error.message || 'Could not load party analytics. Please try again.');
        } finally {
            if (request === requestId) byId('loading').style.display = 'none';
        }
    }

    function renderSummary(summary) {
        const cards = [
            ['Matching parties', summary.total_parties, `${number(summary.active_parties)} active · ${number(summary.inactive_parties)} inactive`],
            ['Orders', summary.total_orders, summary.total_parties ? `${number(summary.avg_orders_per_party)} per party` : 'No matching parties'],
            ['Trucks ordered', summary.total_trucks, 'Ordered quantity'],
            ['Open orders', summary.pending_orders, 'Pending or partial']
        ];
        byId('partiesSummary').innerHTML = cards.map(([title, value, detail]) => `
            <div class="col-6 col-lg-3">
                <div class="card h-100"><div class="card-body">
                    <div class="small">${title}</div>
                    <div class="fs-3 fw-semibold text-primary">${number(value)}</div>
                    <div class="small text-muted">${detail}</div>
                </div></div>
            </div>`).join('');
    }

    function bar(label, count, max) {
        return `<div class="mb-2">
            <div class="d-flex gap-2 justify-content-between small">
                <span class="text-break">${escapeHtml(label)}</span><strong>${number(count)}</strong>
            </div>
            <div class="party-bar rounded overflow-hidden" aria-hidden="true"><div style="width:${100 * count / max}%"></div></div>
        </div>`;
    }

    function renderCharts(top, distribution, total) {
        byId('partyCharts').hidden = !total;
        byId('topPartiesChart').innerHTML = top.length
            ? top.map(p => bar(p.name, p.total_orders, top[0].total_orders)).join('')
            : '<p class="text-muted mb-0">No orders for the matching parties in this period.</p>';
        byId('activityChart').innerHTML = total ? [
            bar('Active · 5+ orders', distribution.high, total),
            bar('Active · 1–4 orders', distribution.one_to_four, total),
            bar('Inactive · 0 orders', distribution.inactive, total)
        ].join('') : '';
    }

    function renderRows(parties) {
        byId('noParties').hidden = parties.length > 0;
        byId('partiesTable').hidden = !parties.length;
        byId('partyRows').innerHTML = parties.map(party => {
            const orders = Number(party.total_orders);
            const status = orders >= 5 ? 'Active (high)' : orders ? 'Active' : 'Inactive';
            return `<tr>
                <th scope="row">${escapeHtml(party.name)}</th>
                <td data-label="Orders" class="text-end">${number(orders)}</td>
                <td data-label="Trucks ordered" class="text-end">${number(party.total_trucks)}</td>
                <td data-label="Pending / partial" class="text-end">${number(party.pending_orders)}</td>
                <td data-label="Last order in period">${formatDate(party.last_order_date)}</td>
                <td data-label="Activity"><span class="badge ${orders ? 'bg-success' : 'bg-secondary'}">${status}</span></td>
            </tr>`;
        }).join('');
    }

    byId('partyFilters').addEventListener('submit', event => {
        event.preventDefault();
        return applyFilters();
    });
    return applyFilters();
});
</script>



