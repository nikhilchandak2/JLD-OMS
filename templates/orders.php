<style>
.orders-list { container-type: inline-size; }
#orderFilters {
    display: grid;
    grid-template-columns: minmax(13rem, 1fr) 9.25rem 10.5rem 9.25rem 9.25rem auto;
    align-items: end;
    gap: .75rem;
    padding: 1rem;
}
#orderFilters > * { min-width: 0; }
#orderFilters .form-label { font-size: .875rem; margin-bottom: .25rem; }
#orderFilters :is(.form-control, .form-select, .btn) {
    padding: .45rem .625rem;
    min-width: 0;
    min-height: 2.75rem;
}
#orderFilters .form-select { padding-right: 2rem; }
#orderFilters .select2-selection { min-height: 2.75rem; padding-block: .55rem; }
#orderFilters .select2-selection__rendered { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
#ordersTable :is(th, td) { padding: .65rem .5rem; font-size: .875rem; }
#ordersTable .order-text { overflow-wrap: anywhere; }
#ordersTable .progress { height: .375rem; min-width: 3rem; }
#ordersTable .btn { padding: .375rem .625rem; }
#orderResults { scroll-margin-top: 5rem; }
#orderErrorText { overflow-wrap: anywhere; }
.orders-list .pagination { --bs-pagination-active-bg: var(--jld-primary); --bs-pagination-active-border-color: var(--jld-primary); }
@container (max-width: 68rem) {
    #orderFilters { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .orders-party { grid-column: span 2; }
}
@container (max-width: 48rem) {
    #ordersTable, #ordersTable tbody { display: block; }
    #ordersTable thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    #ordersTable tbody tr {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: .5rem;
        padding: .875rem;
        border-top: 1px solid var(--jld-border);
    }
    #ordersTable tbody td { padding: 0; border: 0; min-width: 0; box-shadow: none; }
    #ordersTable .order-text { grid-column: 1 / -1; }
    #ordersTable .order-ref { grid-column: 1 / 3; }
    #ordersTable .order-view { grid-area: 1 / 3; text-align: right; }
    #ordersTable .order-status { grid-column: 1 / -1; }
    #ordersTable td[data-label] { text-align: left !important; white-space: normal; }
    #ordersTable td[data-label]::before { display: block; content: attr(data-label); font-size: .75rem; color: var(--jld-gray); }
}
@container (max-width: 36rem) {
    #orderFilters { grid-template-columns: repeat(2, minmax(0, 1fr)); padding: .75rem; gap: .5rem; }
    .orders-status, .orders-credit, .orders-actions { grid-column: 1 / -1; }
    #orderFilters input[type=date] { padding-inline: .25rem; }
}
@container (max-width: 21rem) {
    #orderFilters { grid-template-columns: minmax(0, 1fr); }
    .orders-party { grid-column: 1; }
    #ordersTable td[data-label] { overflow-wrap: anywhere; }
}
</style>

<div class="orders-list">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h1 class="page-title mb-0"><i class="bi bi-clipboard-check me-2"></i>Orders</h1>
            <p class="page-subtitle mb-0">Open an order to see trucks left, credit hold, and dispatch.</p>
        </div>
        <?php if (in_array($user['role'], ['entry', 'order_processing', 'admin', 'sales', 'crm'], true)): ?>
        <a href="/orders/new" class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i>New Order</a>
        <?php endif; ?>
    </div>
    <?php include __DIR__ . '/partials/orders-howto.php'; ?>

    <div id="error-container" class="error-message"></div>
    <div id="success-container" class="error-message"></div>

    <form class="card mb-3" id="orderFilters" aria-label="Filter orders" autocomplete="off">
        <div class="orders-party">
            <div class="d-flex flex-wrap justify-content-between gap-1">
                <label for="filterPartySearch" class="form-label" id="partyLabel">Party</label>
                <label class="small"><input type="checkbox" class="form-check-input me-1" id="exactParty">Exact delivery party</label>
            </div>
            <input type="search" class="form-control" id="filterPartySearch" maxlength="100"
                   placeholder="Billing or delivery name" aria-label="Billing or delivery party name">
            <div id="deliveryPicker" hidden>
                <select class="form-select" id="filterParty" required disabled>
                    <option value="">Select delivery party</option>
                </select>
                <div class="small text-muted" role="status">
                    <span id="partyNotice"></span>
                    <button type="button" id="retryParties" class="btn btn-link btn-sm" hidden>Retry</button>
                </div>
            </div>
        </div>
        <div class="orders-status">
            <label for="filterStatus" class="form-label">Status</label>
            <select class="form-select" id="filterStatus">
                <option value="">All orders</option>
                <option value="pending,partial">Open orders</option>
                <option value="pending">Pending</option>
                <option value="partial">Partial</option>
                <option value="completed">Completed</option>
            </select>
        </div>
        <div class="orders-credit">
            <label for="filterCredit" class="form-label">Credit</label>
            <select class="form-select" id="filterCredit">
                <option value="">Any credit</option>
                <option value="blocked">On hold</option>
                <option value="pending_director">Pending Director</option>
                <option value="cleared">Cleared</option>
            </select>
        </div>
        <div>
            <label for="filterStartDate" class="form-label">From</label>
            <input type="date" class="form-control" id="filterStartDate">
        </div>
        <div>
            <label for="filterEndDate" class="form-label">To</label>
            <input type="date" class="form-control" id="filterEndDate">
        </div>
        <div class="orders-actions d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-fill">Apply</button>
            <button type="button" class="btn btn-outline-secondary flex-fill" id="resetOrders">Reset</button>
        </div>
    </form>

    <div class="card" id="orderResults">
        <div class="px-3 py-2 d-flex gap-2 align-items-center flex-wrap" role="status">
            <span class="spinner-border spinner-border-sm text-primary" id="loading" aria-hidden="true"></span>
            <span id="orderCount" class="fw-semibold">Loading orders…</span>
            <span id="allDates" class="small text-muted" hidden>All dates</span>
        </div>
        <div id="orderError" class="alert alert-danger m-2" role="alert" hidden>
            <span id="orderErrorText"></span>
            <button type="button" id="retryOrders" class="btn btn-outline-danger btn-sm">Retry</button>
        </div>
        <div class="table-responsive" id="orderRows" hidden>
            <table class="table table-hover" id="ordersTable">
                <thead>
                    <tr>
                        <th>Order / Date</th>
                        <th>Delivery party</th>
                        <th>Product</th>
                        <th class="text-end">Trucks</th>
                        <th class="text-end">Dispatched</th>
                        <th class="text-end">Pending</th>
                        <th>Status</th>
                        <th><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody id="ordersBody"></tbody>
            </table>
        </div>
        <nav aria-label="Orders pagination">
            <ul class="pagination pagination-sm flex-wrap justify-content-center my-2" id="pagination" hidden></ul>
        </nav>
    </div>
</div>
<script src="/js/orders-list.js" defer></script>
