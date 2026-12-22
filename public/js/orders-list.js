(() => {
    'use strict';

    const byId = id => document.getElementById(id);
    const start = byId('filterStartDate');
    const end = byId('filterEndDate');
    const status = byId('filterStatus');
    const credit = byId('filterCredit');
    const search = byId('filterPartySearch');
    const exact = byId('exactParty');
    const party = byId('filterParty');
    const pagination = byId('pagination');
    const count = byId('orderCount');
    const body = byId('ordersBody');
    const pageSize = 20;
    let applied;
    let page;
    let requestId = 0;
    let partiesRequested = false;

    function showPartyMode() {
        search.hidden = search.disabled = exact.checked;
        byId('deliveryPicker').hidden = party.disabled = !exact.checked;
        byId('partyLabel').htmlFor = exact.checked ? party.id : search.id;
        if (exact.checked && !partiesRequested) loadParties();
    }

    async function loadParties() {
        partiesRequested = true;
        const notice = byId('partyNotice');
        const retry = byId('retryParties');
        notice.textContent = 'Loading delivery parties…';
        retry.hidden = true;
        try {
            const { data } = await apiCall('/api/reports/parties');
            // The link can point to an inactive party absent from this list.
            // Update its temporary option in place, without reselecting it after a reset.
            const restored = party.options[1];
            for (const item of data) {
                const id = String(item.id);
                if (restored && id === restored.value) restored.text = item.name;
                else party.add(new Option(item.name, id));
            }
            notice.textContent = data.length ? '' : 'No active delivery parties. Try a name search.';
        } catch {
            notice.textContent = 'Party list unavailable. Try a name search or retry.';
            retry.hidden = false;
            return;
        }
        if (window.jQuery?.fn.select2) {
            window.jQuery(party).select2({
                theme: 'bootstrap-5', width: '100%', placeholder: 'Select delivery party'
            });
        }
    }

    function restore(params) {
        start.value = params.get('start_date') || '';
        end.value = params.get('end_date') || '';
        status.value = params.get('status') || '';
        const gate = params.get('credit') || '';
        credit.value = ['blocked', 'pending_director', 'cleared'].includes(gate) ? gate : '';
        search.value = (params.get('party_search') || '').trim();
        const id = params.get('party_id');
        exact.checked = !search.value && /^[1-9]\d*$/.test(id);
        if (exact.checked) party.add(new Option(`Delivery party #${id}`, id));
        party.value = exact.checked ? id : '';
        if (window.jQuery?.fn.select2) window.jQuery(party).trigger('change.select2');
        showPartyMode();
    }

    function readFilters() {
        const filters = new URLSearchParams();
        if (start.value) filters.set('start_date', start.value);
        if (end.value) filters.set('end_date', end.value);
        if (status.value) filters.set('status', status.value);
        if (credit.value) filters.set('credit', credit.value);
        if (exact.checked) filters.set('party_id', party.value);
        else if (search.value.trim()) filters.set('party_search', search.value.trim());
        return filters;
    }

    // Only Apply commits edits. Pagination and Retry use the last applied snapshot.
    function navigate(nextPage) {
        page = nextPage;
        const query = new URLSearchParams(applied);
        if (page) query.set('page', page);
        const path = query.toString() ? `/orders?${query}` : '/orders';
        window.history.replaceState(window.history.state, '', path);
        loadOrders();
    }

    async function loadOrders() {
        const currentRequest = ++requestId;
        const returnTo = encodeURIComponent(window.location.pathname + window.location.search);
        const offset = page * pageSize;
        const query = new URLSearchParams(applied);
        query.set('limit', pageSize);
        query.set('offset', offset);

        byId('loading').hidden = false;
        byId('allDates').hidden = applied.has('start_date') || applied.has('end_date');
        byId('orderRows').hidden = byId('orderError').hidden = pagination.hidden = true;
        count.textContent = 'Loading orders…';
        body.innerHTML = pagination.innerHTML = '';
        try {
            const { data, pagination: meta } = await apiCall(`/api/orders?${query}`);
            if (currentRequest !== requestId) return;
            const total = Number(meta?.total);
            if (!Array.isArray(data) || !Number.isSafeInteger(total) || total < 0) {
                throw new Error('Unexpected order data.');
            }
            if (!data.length) {
                count.textContent = page
                    ? `No orders on this page · ${total} total`
                    : applied.toString() ? 'No matching orders. Change the filters or select Reset.' : 'No orders yet.';
                if (page) renderPagination(total, true);
                return;
            }
            body.innerHTML = data.map(order => renderOrder(order, returnTo)).join('');
            byId('orderRows').hidden = false;
            count.textContent = `${offset + 1}–${offset + data.length} of ${total} ${total === 1 ? 'order' : 'orders'}`;
            renderPagination(total);
        } catch (error) {
            if (currentRequest !== requestId) return;
            count.textContent = 'Could not load orders';
            byId('orderErrorText').textContent = error.message || 'Check your connection and try again.';
            byId('orderError').hidden = false;
        } finally {
            if (currentRequest === requestId) byId('loading').hidden = true;
        }
    }

    function renderPagination(total, emptyPage = false) {
        const pages = Math.ceil(total / pageSize);
        if (pages <= 1 && !emptyPage) return;
        function button(index, label) {
            const active = index === page;
            return `<li class="page-item${active ? ' active' : ''}">
                <button type="button" class="page-link" data-page="${index}" ${active ? 'aria-current="page" disabled' : ''}>${label}</button>
            </li>`;
        }
        let links = '';
        if (emptyPage) {
            links = button(0, 'Back to first page');
        } else {
            if (page) links += button(page - 1, 'Previous');
            for (let i = Math.max(0, page - 2); i <= Math.min(pages - 1, page + 2); i++) {
                links += button(i, i + 1);
            }
            if (page + 1 < pages) links += button(page + 1, 'Next');
        }
        pagination.innerHTML = links;
        pagination.hidden = false;
    }

    function weight(value) {
        return value == null ? '' : `<div class="small text-muted">${Number(value).toLocaleString('en-IN', { maximumFractionDigits: 3 })} MT</div>`;
    }

    function creditBadge(order) {
        if (order.credit_gate_status === 'blocked') {
            return '<div class="mt-1"><span class="badge bg-danger">On hold · Dispatch waiting</span></div>';
        }
        if (order.credit_gate_status === 'pending_director') {
            return '<div class="mt-1"><span class="badge bg-warning text-dark">Pending Director · Dispatch on hold</span></div>';
        }
        return '';
    }

    function dispatchState(order) {
        const dispatched = Number(order.total_dispatched) || 0;
        const trucks = Number(order.order_qty_trucks) || 0;
        if (dispatched <= 0) return '<div class="small">Not dispatched</div>';
        if (trucks > 0 && dispatched >= trucks) return '<div class="small text-success">All trucks dispatched</div>';
        return `<div class="small">${dispatched} of ${trucks} trucks dispatched</div>`;
    }

    function renderOrder(order, returnTo) {
        const detail = `/orders/${Number(order.id)}?return=${returnTo}`;
        const trucks = Number(order.order_qty_trucks) || 0;
        const dispatched = Number(order.total_dispatched) || 0;
        const pending = Number(order.pending_trucks) || 0;
        const pct = trucks > 0 ? Math.min(100, Math.max(0, Math.round(dispatched / trucks * 100))) : 0;
        const billing = order.billing_party_name && order.billing_party_name !== order.party_name
            ? `<div class="small text-muted">Bill to: ${escapeHtml(order.billing_party_name)}</div>` : '';
        return `<tr>
            <td class="order-text order-ref">
                <a href="${detail}" class="fw-semibold">${escapeHtml(order.order_no || '—')}</a>
                <div class="small text-muted">${formatDate(order.order_date)}</div>
                ${formatPriority(order.priority)}
            </td>
            <td class="order-text">${escapeHtml(order.party_name)}${billing}
                ${order.is_recurring ? '<span class="badge bg-info text-dark">Recurring</span>' : ''}
            </td>
            <td class="order-text">${escapeHtml(order.product_name)}</td>
            <td class="text-end" data-label="Trucks">${trucks}${weight(order.order_weight_tons)}</td>
            <td class="text-end" data-label="Dispatched">${dispatched}${order.total_dispatched_weight > 0 ? weight(order.total_dispatched_weight) : ''}${dispatchState(order)}</td>
            <td class="text-end" data-label="Pending">${pending > 0 ? `<span class="badge bg-warning text-dark">${pending}</span>` : '0'}</td>
            <td class="order-status">
                ${formatStatus(order.status)}
                ${creditBadge(order)}
                <div class="d-flex align-items-center gap-2 small">
                    <div class="progress flex-grow-1" role="progressbar" aria-label="Trucks dispatched" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar ${pct === 100 ? 'bg-success' : 'bg-info'}" style="width:${pct}%"></div>
                    </div>${pct}%
                </div>
            </td>
            <td class="order-view"><a href="${detail}" class="btn btn-sm btn-outline-primary">View</a></td>
        </tr>`;
    }

    exact.addEventListener('change', showPartyMode);
    byId('retryParties').addEventListener('click', loadParties);
    byId('retryOrders').addEventListener('click', loadOrders);
    pagination.addEventListener('click', event => {
        const button = event.target.closest('button[data-page]');
        if (!button) return;
        navigate(Number(button.dataset.page));
        byId('orderResults').scrollIntoView({ block: 'start' });
    });
    byId('orderFilters').addEventListener('submit', event => {
        event.preventDefault();
        if (start.value && end.value && start.value > end.value) {
            end.setCustomValidity('Choose an end date on or after the start date.');
            end.reportValidity();
            end.setCustomValidity('');
            return;
        }
        applied = readFilters();
        navigate(0);
    });
    byId('resetOrders').addEventListener('click', () => {
        restore(new URLSearchParams());
        applied = readFilters();
        navigate(0);
    });

    const initial = new URLSearchParams(window.location.search);
    const requestedPage = Number(initial.get('page'));
    page = Number.isSafeInteger(requestedPage) && requestedPage > 0 && Number.isSafeInteger(requestedPage * pageSize)
        ? requestedPage : 0;
    restore(initial);
    applied = readFilters();
    loadOrders();
})();
