// Direct capture only. The same lines drive the suggestion and the POST body.
function initDirectOrderCredit() {
    const byId = id => document.getElementById(id);
    const party = byId('partyId');
    const product = byId('productId');
    const extras = byId('extraGrades');
    const amount = byId('proposedOrderValue');
    const confirmation = byId('estimateConfirmed');
    const useSuggestion = byId('useSuggestedEstimate');
    const deal = byId('linkedDealId');
    const panel = byId('creditStatusPanel');
    const reason = byId('repReason');
    const rates = new Map();
    let currentParty = '';
    let partyVersion = 0;
    let previewVersion = 0;
    let timer;
    let manual = false;
    let productEdited = false;
    let quantityEdited = false;
    let confirmedFor = null;

    function readLines() {
        const tons = Number(byId('tonsPerTruck').value || 40);
        const line = (id, mode, trucks, weight) => ({
            product_id: Number(id),
            order_qty_mode: mode,
            order_qty_trucks: mode === 'trucks' ? Number(trucks) : null,
            order_weight_tons: mode === 'weight' ? Number(weight) : null,
            tons_per_truck: tons
        });
        const lines = [line(product.value, byId('qtyModeWeight').checked ? 'weight' : 'trucks',
            byId('orderQty').value, byId('orderWeight').value)];
        for (const row of extras.querySelectorAll('.extra-grade-row')) {
            const weight = row.querySelector('.extra-weight');
            const trucks = row.querySelector('.extra-trucks');
            const unit = row.querySelector('.extra-unit');
            const byWeight = unit ? unit.value === 'weight' : Number(weight.value) > 0;
            weight.hidden = weight.disabled = !byWeight;
            weight.required = byWeight;
            trucks.hidden = trucks.disabled = byWeight;
            trucks.required = !byWeight;
            lines.push(line(row.querySelector('.extra-product').value, byWeight ? 'weight' : 'trucks',
                trucks.value, weight.value));
        }
        return lines;
    }

    function tonnesFor(line) {
        if (line.order_qty_mode === 'weight') {
            const mt = line.order_weight_tons;
            return mt > 0 && Number(mt.toFixed(3)) === mt ? mt : null;
        }
        const trucks = line.order_qty_trucks;
        const tons = line.tons_per_truck;
        if (!Number.isInteger(trucks) || trucks < 1 || tons < 1 || Number(tons.toFixed(2)) !== tons) return null;
        return Number((trucks * tons).toFixed(3));
    }

    function suggestion(lines) {
        // Accumulate paise × kg and round once, after all grades are priced.
        let total = 0;
        for (const line of lines) {
            const rate = rates.get(line.product_id);
            const tonnes = tonnesFor(line);
            if (!(rate > 0 && tonnes > 0)) return null;
            total += Math.round(rate * 100) * Math.round(tonnes * 1000);
        }
        const value = Math.round(total / 1000) / 100;
        return value > 0 && value <= Number(amount.max) ? value : null;
    }

    function signature(lines) {
        return JSON.stringify([party.value, byId('companyId').value, lines, amount.value]);
    }

    function validAmount() {
        const value = Number(amount.value);
        return amount.validity.valid && value > 0 && Number.isFinite(value) && Number(value.toFixed(2)) === value;
    }

    function requireReason(required) {
        byId('reasonOptions').hidden = !required;
        reason.disabled = !required;
        reason.required = required;
    }

    function preview() {
        const version = ++previewVersion;
        clearTimeout(timer);
        requireReason(false);
        panel.style.display = 'none';
        panel.textContent = '';
        const companyId = byId('companyId').value;
        if (!party.value || !(Number(companyId) > 0) || !validAmount()) return;

        panel.style.display = 'block';
        panel.textContent = 'Checking credit…';
        const query = new URLSearchParams({
            party_id: party.value, company_id: companyId, proposed_order_value: amount.value
        });
        timer = setTimeout(async () => {
            try {
                const { data: status } = await apiCall(`/api/credit/evaluate?${query}`);
                if (version !== previewVersion) return;
                const tier = Number(status.tier);
                if (![1, 2, 3].includes(tier)) throw new Error('No credit decision was returned.');
                requireReason(tier > 1);
                const tone = tier === 1 ? 'success' : (tier === 2 ? 'warning' : 'danger');
                const label = tier === 1 ? 'Within the credit limit'
                    : (status.allows_provisional_proceed ? 'Can go while the Director confirms'
                        : 'On hold until the Director decides');
                const headroom = status.headroom == null ? '—' : formatMoney(status.headroom);
                const asOf = status.ledger_as_of ? `Ledger as of ${status.ledger_as_of}` : 'Ledger not available';
                const missing = (status.missing_entities || []).map(e => e.company_name || ('#' + e.company_id)).join(', ');
                panel.innerHTML = `
                    <div class="alert alert-${tone} py-2 mb-0">
                        <small>
                            <strong>Credit check for ₹${formatMoney(amount.value)}: ${label}.</strong><br>
                            Available credit: <strong>${headroom === '—' ? headroom : '₹' + headroom}</strong>
                            · ${escapeHtml(asOf)}${missing ? ' · missing: ' + escapeHtml(missing) : ''}
                            · from the last uploaded ledger
                        </small>
                    </div>`;
            } catch (error) {
                if (version !== previewVersion) return;
                panel.textContent = `Credit preview unavailable: ${error.message}`;
            }
            panel.style.display = 'block';
        }, 250);
    }

    function refresh() {
        const lines = readLines();
        const suggested = suggestion(lines);
        if (!manual) amount.value = suggested === null ? '' : suggested.toFixed(2);
        useSuggestion.hidden = !manual || suggested === null;
        const prices = lines.map((line, index) => {
            const rate = rates.get(line.product_id);
            const tonnes = tonnesFor(line);
            const label = lines.length > 1 ? `Grade ${index + 1}: ` : '';
            return label + (rate > 0 ? `₹${formatMoney(rate)}/MT${tonnes ? ` × ${tonnes} MT` : ''}` : 'no rate');
        });
        byId('estimateHelp').textContent = !party.value || !product.value
            ? 'Select a party and product. The amount is filled from the last rate.'
            : `Last dispatch: ${prices.join('; ')}. ` + (suggested === null
            ? 'Enter the order amount if any grade has no previous rate.'
            : `Calculated amount ₹${formatMoney(suggested)}.`);
        if (confirmedFor !== signature(lines)) {
            confirmedFor = null;
            confirmation.checked = false;
        }
        updateOrderSummary();
        preview();
    }

    async function changeParty() {
        const id = party.value;
        updateOrderSummary();
        if (id === currentParty) return;
        const version = ++partyVersion;
        rates.clear();
        reason.value = '';
        byId('dealOptions').hidden = true;
        byId('prefillStatus').textContent = id ? 'Checking previous orders…' : '';
        deal.options.length = 1;
        deal.value = '';
        if (currentParty) {
            manual = false;
            if (!productEdited) {
                product.value = '';
                if (typeof $ === 'function') $(product).trigger('change.select2');
            }
            if (!quantityEdited) {
                byId('qtyModeTrucks').checked = true;
                byId('orderQty').value = byId('orderWeight').value = '';
                byId('tonsPerTruck').value = '40';
            }
            toggleQtyMode();
        }
        currentParty = id;
        refresh();
        if (!id) return;

        let data;
        try {
            ({ data } = await apiCall(`/api/credit/parties/${id}/prefill`));
        } catch {
            if (version === partyVersion) byId('prefillStatus').textContent = 'History unavailable. Enter the order details manually.';
            return; // Manual entry remains available without history.
        }
        if (version !== partyVersion || party.value !== id || String(data.party_id) !== id) return;
        const grades = data.recent_grades || [];
        byId('prefillStatus').textContent = '';
        for (const grade of grades) rates.set(Number(grade.product_id), Number(grade.last_rate));
        for (const d of data.open_deals || []) {
            deal.add(new Option(`#${d.id} ${d.title || 'Stage ' + d.stage}${d.grades ? ' · ' + d.grades : ''}`, d.id));
        }
        byId('dealOptions').hidden = deal.options.length <= 1;
        if (!byId('dealOptions').hidden) {
            const more = byId('moreOrderOptions');
            if (more) more.open = true;
        }
        const first = grades[0];
        if (first && !productEdited && !product.value) {
            product.value = String(first.product_id);
            if (typeof $ === 'function') $(product).trigger('change.select2');
            if (product.value) byId('prefillStatus').textContent = 'Previous order details filled in. Check the grade and quantity.';
            if (product.value && !quantityEdited) {
                if (first.order_qty_mode === 'weight' && first.order_weight_tons > 0) {
                    byId('qtyModeWeight').checked = true;
                    byId('orderWeight').value = first.order_weight_tons;
                } else {
                    byId('orderQty').value = first.order_qty_trucks || '';
                }
                byId('tonsPerTruck').value = first.tons_per_truck || 40;
            }
            toggleQtyMode();
        }
        refresh();
    }

    function onChange(field, handler) {
        if (typeof $ === 'function') $(field).on('change', handler);
        else field.addEventListener('change', handler);
    }
    onChange(party, changeParty);
    onChange(product, () => {
        productEdited = true;
        byId('prefillStatus').textContent = '';
        refresh();
    });
    for (const id of ['orderQty', 'orderWeight', 'tonsPerTruck', 'qtyModeWeight', 'qtyModeTrucks']) {
        byId(id).addEventListener('input', () => {
            quantityEdited = true;
            byId('prefillStatus').textContent = '';
            refresh();
        });
    }
    extras.addEventListener('input', refresh);
    extras.addEventListener('click', event => {
        if (!event.target.closest('.remove-grade')) return;
        event.target.closest('.extra-grade-row').remove();
        refresh();
    });
    amount.addEventListener('input', () => {
        manual = true;
        refresh();
    });
    useSuggestion.addEventListener('click', () => {
        manual = false;
        refresh();
    });
    confirmation.addEventListener('change', () => {
        confirmation.checked = confirmation.checked && validAmount();
        confirmedFor = confirmation.checked ? signature(readLines()) : null;
        if (!validAmount()) amount.reportValidity();
    });
    refresh();

    return {
        readLines,
        refresh,
        preview,
        showRequiredReason() {
            ++previewVersion;
            clearTimeout(timer);
            panel.textContent = 'The credit check requires a reason before you can continue.';
            panel.style.display = 'block';
            requireReason(true);
            reason.focus();
        },
        confirmedOrder() {
            const lines = readLines();
            if (!validAmount() || !confirmation.checked || confirmedFor !== signature(lines)) {
                confirmation.checked = false;
                throw new Error('Enter and confirm a positive order amount for all grades.');
            }
            return {
                ...lines[0],
                lines: lines.length > 1 ? lines : undefined,
                proposed_order_value: Number(amount.value),
                estimate_confirmed: true
            };
        }
    };
}
