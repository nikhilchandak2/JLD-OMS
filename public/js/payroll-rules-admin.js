(function () {
    const root = document.getElementById('payrollRulesAdmin');
    if (!root) return;

    let rows = [];
    let fields = {};

    function showError(message) {
        const box = document.getElementById('error-container');
        if (!box) return;
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function showSuccess(message) {
        const box = document.getElementById('success-container');
        if (!box) return;
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function displayValue(field, value) {
        if (field.kind === 'rate') return Number(value || 0) * 100;
        return value == null ? '' : value;
    }

    function storedValue(field, raw, checked) {
        if (field.kind === 'bool') return !!checked;
        if (field.kind === 'text') return String(raw || '').trim();
        const number = Number(String(raw || '').replace(/[₹,%\s]/g, ''));
        if (!Number.isFinite(number)) return 0;
        return field.kind === 'rate' ? number / 100 : number;
    }

    function fieldControl(ruleId, field, value, prefix) {
        const id = `${prefix}-${ruleId}-${field.key}`;
        if (field.kind === 'bool') {
            return `<div class="form-check mt-4">
                <input class="form-check-input" type="checkbox" id="${id}" data-key="${field.key}" ${value ? 'checked' : ''}>
                <label class="form-check-label" for="${id}">${escapeHtml(field.label)}</label>
            </div>`;
        }
        const suffix = field.suffix ? ` <span class="text-muted">${escapeHtml(field.suffix)}</span>` : '';
        const step = field.kind === 'number' ? '1' : '0.01';
        const readonly = field.kind === 'text' ? 'readonly' : '';
        return `<label class="form-label" for="${id}">${escapeHtml(field.label)}${suffix}</label>
            <input class="form-control" id="${id}" data-key="${field.key}" data-kind="${field.kind}"
                   type="${field.kind === 'text' ? 'text' : 'number'}" step="${step}"
                   value="${escapeHtml(String(displayValue(field, value)))}" ${readonly}>`;
    }

    function readPayload(card, ruleKey, prefix, ruleId) {
        const spec = fields[ruleKey];
        const payload = {};
        (spec?.fields || []).forEach((field) => {
            const input = card.querySelector(`#${prefix}-${ruleId}-${field.key}`);
            payload[field.key] = storedValue(field, input?.value, input?.checked);
        });
        return payload;
    }

    function render() {
        const grouped = {};
        rows.forEach((row) => {
            grouped[row.rule_key] = grouped[row.rule_key] || [];
            grouped[row.rule_key].push(row);
        });
        root.innerHTML = Object.keys(fields).map((ruleKey) => {
            const spec = fields[ruleKey];
            const list = grouped[ruleKey] || [];
            const cards = list.map((row) => {
                const open = !row.effective_to;
                return `<div class="card mb-3" data-rule-id="${row.id}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
                            <div>
                                <div class="fw-semibold">${escapeHtml(row.label)}</div>
                                <div class="small text-muted">${escapeHtml(row.effective_from)}${row.effective_to ? ' to ' + escapeHtml(row.effective_to) : ' onwards'}${open ? ' · current' : ''}</div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Label</label>
                                <input class="form-control rule-label" value="${escapeHtml(row.label || '')}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Effective from</label>
                                <input class="form-control rule-from" type="date" value="${escapeHtml(row.effective_from || '')}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Effective to</label>
                                <input class="form-control rule-to" type="date" value="${escapeHtml(row.effective_to || '')}">
                            </div>
                            ${(spec.fields || []).map((field) => `<div class="col-md-4">${fieldControl(row.id, field, row.payload?.[field.key], 'edit')}</div>`).join('')}
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea class="form-control rule-notes" rows="2">${escapeHtml(row.notes || '')}</textarea>
                            </div>
                        </div>
                        <div class="d-flex gap-2 mt-3">
                            <button type="button" class="btn btn-primary btn-sm" data-save="${row.id}">Save changes</button>
                            ${open ? `<button type="button" class="btn btn-outline-primary btn-sm" data-version="${row.id}">Add new dated version</button>` : ''}
                        </div>
                        <div class="border rounded p-3 mt-3 d-none" data-version-form="${row.id}">
                            <div class="fw-semibold mb-2">New dated version</div>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">Effective from</label>
                                    <input class="form-control version-from" type="date">
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label">Label</label>
                                    <input class="form-control version-label" value="${escapeHtml(spec.title)}">
                                </div>
                                ${(spec.fields || []).map((field) => `<div class="col-md-4">${fieldControl(row.id, field, row.payload?.[field.key], 'version')}</div>`).join('')}
                                <div class="col-12">
                                    <label class="form-label">Notes</label>
                                    <textarea class="form-control version-notes" rows="2"></textarea>
                                </div>
                            </div>
                            <button type="button" class="btn btn-primary btn-sm mt-3" data-create="${row.id}" data-key="${escapeHtml(ruleKey)}">Save new version</button>
                        </div>
                    </div>
                </div>`;
            }).join('');
            return `<section class="mb-4">
                <h2 class="h5">${escapeHtml(spec.title)}</h2>
                ${cards || '<p class="text-muted">No dated row is saved for this rule.</p>'}
            </section>`;
        }).join('');
    }

    async function load() {
        const res = await apiCall('/api/payroll/rules');
        rows = res.data || [];
        fields = res.fields || {};
        render();
    }

    root.addEventListener('click', async (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        const card = button.closest('[data-rule-id]');
        if (!card) return;
        try {
            showError('');
            if (button.dataset.version) {
                card.querySelector(`[data-version-form="${button.dataset.version}"]`)?.classList.toggle('d-none');
                return;
            }
            if (button.dataset.save) {
                const id = Number(button.dataset.save);
                const row = rows.find((item) => Number(item.id) === id);
                await apiCall('/api/payroll/rules/' + id, {
                    method: 'PUT',
                    body: JSON.stringify({
                        label: card.querySelector('.rule-label')?.value || '',
                        effective_from: card.querySelector('.rule-from')?.value || '',
                        effective_to: card.querySelector('.rule-to')?.value || '',
                        notes: card.querySelector('.rule-notes')?.value || '',
                        payload: readPayload(card, row.rule_key, 'edit', id),
                    }),
                });
                showSuccess('Rule updated. Unlocked payroll months will use the saved dates and amounts.');
                await load();
            }
            if (button.dataset.create) {
                const id = Number(button.dataset.create);
                await apiCall('/api/payroll/rules', {
                    method: 'POST',
                    body: JSON.stringify({
                        rule_key: button.dataset.key,
                        label: card.querySelector('.version-label')?.value || '',
                        effective_from: card.querySelector('.version-from')?.value || '',
                        notes: card.querySelector('.version-notes')?.value || '',
                        payload: readPayload(card, button.dataset.key, 'version', id),
                    }),
                });
                showSuccess('New dated version saved.');
                await load();
            }
        } catch (err) {
            showError(err.message || 'Could not save the rule.');
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        load().catch((err) => {
            root.textContent = '';
            showError(err.message || 'Could not load payroll rules.');
        });
    });
})();
