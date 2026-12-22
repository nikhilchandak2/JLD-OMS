(function () {
    let invoiceId = 0;
    let selectedOrderId = 0;
    let selectedNeedsConfirm = false;
    let reloadPage = function () {};
    let searchTimer = 0;

    function escape(text) {
        return typeof escapeHtml === 'function'
            ? escapeHtml(text)
            : String(text ?? '').replace(/[&<>"']/g, (ch) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[ch]));
    }

    function modal() {
        const el = document.getElementById('manualMapModal');
        return el && window.bootstrap ? bootstrap.Modal.getOrCreateInstance(el) : null;
    }

    function setError(message) {
        const box = document.getElementById('manualMapError');
        if (!box) return;
        box.hidden = !message;
        box.textContent = message || '';
    }

    function renderOrders(orders) {
        const list = document.getElementById('manualMapOrders');
        selectedOrderId = 0;
        selectedNeedsConfirm = false;
        document.getElementById('manualMapSave').disabled = true;
        document.getElementById('manualMapMismatchWrap').classList.add('d-none');
        document.getElementById('manualMapMismatch').checked = false;
        if (!orders.length) {
            list.innerHTML = '<div class="text-muted p-2">No open orders match. Create the order first, then map this invoice.</div>';
            return;
        }
        list.innerHTML = orders.map((order) => {
            const notes = [];
            if (!order.party_match) notes.push('Party differs');
            if (!order.product_match) notes.push('Product differs');
            if (order.block_reason) notes.push(order.block_reason);
            return `<label class="list-group-item list-group-item-action ${order.can_map ? '' : 'disabled'}">
                <input class="form-check-input me-2" type="radio" name="manualMapOrder" value="${order.id}"
                    data-mismatch="${order.party_match && order.product_match ? '0' : '1'}"
                    ${order.can_map ? '' : 'disabled'}>
                <strong>${escape(order.order_no)}</strong>
                · ${escape(order.party_name || '—')}
                · ${escape(order.product_name || '—')}
                · ${order.remaining_trucks} truck${order.remaining_trucks === 1 ? '' : 's'} left
                ${notes.length ? `<div class="small text-muted">${escape(notes.join(' · '))}</div>` : ''}
            </label>`;
        }).join('');
    }

    async function loadOrders() {
        setError('');
        const search = document.getElementById('manualMapSearch').value.trim();
        const params = new URLSearchParams({ invoice_id: String(invoiceId) });
        if (search) params.set('search', search);
        try {
            const response = await apiCall('/api/busy/daily-invoices/map-orders?' + params.toString());
            const invoice = response.data?.invoice || {};
            document.getElementById('manualMapInvoice').textContent =
                'Invoice ' + (invoice.invoice_no || '') + ' · ' + (invoice.party_name || '—')
                + ' · ' + (invoice.product_name || '—') + ' · ' + (invoice.quantity_trucks || 0) + ' truck(s)';
            renderOrders(response.data?.orders || []);
        } catch (error) {
            setError(error.message || 'Could not load orders');
        }
    }

    async function saveMap() {
        if (!selectedOrderId) return;
        const mismatch = document.getElementById('manualMapMismatch');
        if (selectedNeedsConfirm && !mismatch.checked) {
            setError('Confirm the party or product difference before mapping.');
            return;
        }
        const btn = document.getElementById('manualMapSave');
        btn.disabled = true;
        setError('');
        try {
            const response = await apiCall('/api/busy/daily-invoices/map', {
                method: 'POST',
                body: JSON.stringify({
                    invoice_id: invoiceId,
                    order_id: selectedOrderId,
                    confirm_mismatch: selectedNeedsConfirm,
                }),
            });
            modal()?.hide();
            if (typeof showSuccess === 'function') {
                showSuccess(response.message || 'Invoice mapped');
            }
            reloadPage();
        } catch (error) {
            setError(error.message || 'Could not map this invoice');
            btn.disabled = false;
        }
    }

    window.openManualMap = function (id, afterSave) {
        invoiceId = Number(id) || 0;
        reloadPage = typeof afterSave === 'function' ? afterSave : function () {};
        document.getElementById('manualMapSearch').value = '';
        setError('');
        modal()?.show();
        loadOrders();
    };

    document.addEventListener('DOMContentLoaded', function () {
        const search = document.getElementById('manualMapSearch');
        const list = document.getElementById('manualMapOrders');
        const save = document.getElementById('manualMapSave');
        if (!search || !list || !save) return;
        search.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(loadOrders, 250);
        });
        list.addEventListener('change', function (event) {
            const input = event.target;
            if (!(input instanceof HTMLInputElement) || input.name !== 'manualMapOrder') return;
            selectedOrderId = Number(input.value) || 0;
            selectedNeedsConfirm = input.dataset.mismatch === '1';
            document.getElementById('manualMapMismatchWrap').classList.toggle('d-none', !selectedNeedsConfirm);
            document.getElementById('manualMapMismatch').checked = false;
            save.disabled = selectedOrderId <= 0;
            setError('');
        });
        save.addEventListener('click', saveMap);
    });
})();
