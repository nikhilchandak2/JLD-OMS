/**
 * Customer Technical Support & Raw Materials Intake workbook.
 * Marketing and technical fill the same sheets as the Excel pack.
 */
(function () {
    let meta = null;
    let workbook = null;
    const deleted = { raw_materials: [], physical: [], chemical: [], actions: [] };

    function esc(value) {
        if (typeof escapeHtml === 'function') return escapeHtml(value);
        const div = document.createElement('div');
        div.textContent = String(value == null ? '' : value);
        return div.innerHTML;
    }

    function notice(message) {
        const box = document.getElementById('intakeNotice');
        if (!box) return;
        box.textContent = message;
        box.classList.remove('d-none');
        setTimeout(function () { box.classList.add('d-none'); }, 4000);
    }

    function canEdit() {
        return !!(meta && meta.can_edit && workbook && workbook.can_edit);
    }

    function fieldValue(map, key) {
        const v = map && map[key];
        return v == null ? '' : String(v);
    }

    function inputControl(col, value, extraClass) {
        const disabled = (!canEdit() || col.readonly || col.type === 'computed') ? ' disabled' : '';
        const cls = 'form-control form-control-sm' + (extraClass ? ' ' + extraClass : '');
        const name = esc(col.key);
        const val = value == null ? '' : String(value);
        if (col.type === 'select') {
            let html = '<select class="form-select form-select-sm" data-col="' + name + '"' + disabled + '>';
            html += '<option value=""></option>';
            (col.options || []).forEach(function (opt) {
                html += '<option value="' + esc(opt) + '"' + (val === opt ? ' selected' : '') + '>' + esc(opt) + '</option>';
            });
            return html + '</select>';
        }
        if (col.type === 'textarea') {
            return '<textarea class="' + cls + '" rows="2" data-col="' + name + '"' + disabled + '>' + esc(val) + '</textarea>';
        }
        const type = col.type === 'number' ? 'number' : (col.type === 'date' ? 'date' : 'text');
        const step = col.type === 'number' ? ' step="any"' : '';
        return '<input type="' + type + '"' + step + ' class="' + cls + '" data-col="' + name + '" value="' + esc(val) + '"' + disabled + '>';
    }

    function renderParamGroups(container, groups, values) {
        let html = '<table class="table table-sm intake-param-table mb-0"><thead><tr><th>Parameter</th><th>Customer response</th><th>Details to capture</th></tr></thead><tbody>';
        groups.forEach(function (group) {
            html += '<tr class="table-light"><td colspan="3" class="intake-section-title py-2">' + esc(group.label) + '</td></tr>';
            group.fields.forEach(function (field) {
                html += '<tr><td>' + esc(field.label) + '</td><td>' +
                    inputControl(field, fieldValue(values, field.key)) +
                    '</td><td class="help">' + esc(field.help || '') + '</td></tr>';
            });
        });
        html += '</tbody></table>';
        container.innerHTML = html;
    }

    function collectFields(container) {
        const fields = {};
        container.querySelectorAll('[data-col]').forEach(function (el) {
            fields[el.getAttribute('data-col')] = el.value;
        });
        return fields;
    }

    function renderProfile() {
        const root = document.getElementById('profileSheet');
        if (!root || !workbook) return;
        const intake = workbook.intake;
        let html = '<div class="row g-2 mb-3">';
        html += '<div class="col-md-4"><label class="form-label">Plant / site name</label>' +
            '<input class="form-control" id="intakeSiteLabel" value="' + esc(intake.site_label) + '"' + (canEdit() ? '' : ' disabled') + '></div>';
        html += '<div class="col-md-4"><label class="form-label">Review date</label>' +
            '<input type="date" class="form-control" id="intakeReviewDate" value="' + esc(intake.review_date || '') + '"' + (canEdit() ? '' : ' disabled') + '></div>';
        html += '<div class="col-md-4"><label class="form-label">Next review</label>' +
            '<input type="date" class="form-control" id="intakeNextReview" value="' + esc(intake.next_review_date || '') + '"' + (canEdit() ? '' : ' disabled') + '></div>';
        html += '</div>';
        html += '<div class="intake-section-title">Contacts and ownership</div><div class="row g-3 mb-3">';
        Object.keys(meta.contact_slots).forEach(function (slot) {
            const spec = meta.contact_slots[slot];
            const person = (workbook.contacts && workbook.contacts[slot]) || {};
            html += '<div class="col-md-6"><div class="border rounded p-3 h-100">';
            html += '<div class="fw-semibold mb-1">' + esc(spec.label) + '</div>';
            html += '<div class="small text-muted mb-2">' + esc(spec.help) + '</div>';
            html += '<div class="row g-2">';
            html += '<div class="col-md-6"><input class="form-control form-control-sm" data-contact="' + esc(slot) + '" data-cfield="name" placeholder="Name" value="' + esc(person.name) + '"' + (canEdit() ? '' : ' disabled') + '></div>';
            html += '<div class="col-md-6"><input class="form-control form-control-sm" data-contact="' + esc(slot) + '" data-cfield="role" placeholder="Role" value="' + esc(person.role) + '"' + (canEdit() ? '' : ' disabled') + '></div>';
            html += '<div class="col-md-6"><input class="form-control form-control-sm" data-contact="' + esc(slot) + '" data-cfield="email" placeholder="Email" value="' + esc(person.email) + '"' + (canEdit() ? '' : ' disabled') + '></div>';
            html += '<div class="col-md-6"><input class="form-control form-control-sm" data-contact="' + esc(slot) + '" data-cfield="phone" placeholder="Telephone" value="' + esc(person.phone) + '"' + (canEdit() ? '' : ' disabled') + '></div>';
            html += '</div></div></div>';
        });
        html += '</div><div id="profileFieldsMount"></div>';
        root.innerHTML = html;
        renderParamGroups(root.querySelector('#profileFieldsMount'), meta.profile_groups, workbook.profile_fields);
    }

    function collectContacts() {
        const contacts = {};
        document.querySelectorAll('[data-contact]').forEach(function (el) {
            const slot = el.getAttribute('data-contact');
            const field = el.getAttribute('data-cfield');
            if (!contacts[slot]) contacts[slot] = { name: '', role: '', email: '', phone: '' };
            contacts[slot][field] = el.value;
        });
        return contacts;
    }

    function renderGrid(containerId, columns, rows, sheetKey) {
        const mount = document.getElementById(containerId);
        if (!mount) return;
        let html = '<table class="table table-sm table-bordered mb-0"><thead><tr>';
        columns.forEach(function (col) { html += '<th>' + esc(col.label) + '</th>'; });
        if (canEdit()) html += '<th></th>';
        html += '</tr></thead><tbody>';
        (rows || []).forEach(function (row) {
            html += '<tr data-row-id="' + esc(row.id || '') + '">';
            columns.forEach(function (col) {
                const value = col.type === 'computed' ? (row.monthly_cfr_value == null ? '' : row.monthly_cfr_value) : row[col.key];
                html += '<td>' + inputControl(col, value, col.key === 'qty_month' || col.key === 'cfr_price' ? 'js-cfr' : '') + '</td>';
            });
            if (canEdit()) {
                html += '<td><button type="button" class="btn btn-outline-danger btn-sm" data-del-row="' + esc(sheetKey) + '">×</button></td>';
            }
            html += '</tr>';
        });
        html += '</tbody></table>';
        mount.innerHTML = html;
        mount.querySelectorAll('.js-cfr').forEach(function (el) {
            el.addEventListener('input', refreshCfrRow);
        });
        mount.querySelectorAll('[data-del-row]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const tr = btn.closest('tr');
                const id = parseInt(tr.getAttribute('data-row-id') || '0', 10);
                if (id) deleted[sheetKey].push(id);
                tr.remove();
            });
        });
    }

    function refreshCfrRow(ev) {
        const tr = ev.target.closest('tr');
        if (!tr) return;
        const qty = parseFloat((tr.querySelector('[data-col="qty_month"]') || {}).value);
        const price = parseFloat((tr.querySelector('[data-col="cfr_price"]') || {}).value);
        const out = tr.querySelector('[data-col="monthly_cfr_value"]');
        if (out) out.value = (!isNaN(qty) && !isNaN(price)) ? (qty * price).toFixed(2) : '';
    }

    function collectGrid(containerId, columns) {
        const rows = [];
        const mount = document.getElementById(containerId);
        if (!mount) return rows;
        mount.querySelectorAll('tbody tr').forEach(function (tr) {
            const row = { id: parseInt(tr.getAttribute('data-row-id') || '0', 10) || null };
            columns.forEach(function (col) {
                if (col.type === 'computed' || col.readonly) return;
                const el = tr.querySelector('[data-col="' + col.key + '"]');
                row[col.key] = el ? el.value : '';
            });
            rows.push(row);
        });
        return rows;
    }

    function emptyRow(columns) {
        const row = {};
        columns.forEach(function (col) { row[col.key] = ''; });
        return row;
    }

    function renderProduction() {
        const mount = document.getElementById('productionSheet');
        if (!mount || !workbook) return;
        let html = '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Stage</th><th>Production parameter</th><th>Unit / basis</th><th>Actual value</th><th>Target / acceptable range</th><th>Measurement notes / evidence</th></tr></thead><tbody>';
        let lastStage = '';
        (workbook.production || []).forEach(function (row) {
            html += '<tr data-param="' + esc(row.param_key) + '">';
            html += '<td>' + (row.stage === lastStage ? '' : esc(row.stage)) + '</td>';
            html += '<td>' + esc(row.label) + '</td><td class="text-muted">' + esc(row.unit) + '</td>';
            html += '<td><input class="form-control form-control-sm" data-pfield="actual_value" value="' + esc(row.actual_value) + '"' + (canEdit() ? '' : ' disabled') + '></td>';
            html += '<td><input class="form-control form-control-sm" data-pfield="target_value" value="' + esc(row.target_value) + '"' + (canEdit() ? '' : ' disabled') + '></td>';
            html += '<td><input class="form-control form-control-sm" data-pfield="notes" value="' + esc(row.notes) + '"' + (canEdit() ? '' : ' disabled') + '></td>';
            html += '</tr>';
            lastStage = row.stage;
        });
        html += '</tbody></table></div>';
        mount.innerHTML = html;
    }

    function collectProduction() {
        const params = {};
        document.querySelectorAll('#productionSheet tr[data-param]').forEach(function (tr) {
            params[tr.getAttribute('data-param')] = {
                actual_value: (tr.querySelector('[data-pfield="actual_value"]') || {}).value || '',
                target_value: (tr.querySelector('[data-pfield="target_value"]') || {}).value || '',
                notes: (tr.querySelector('[data-pfield="notes"]') || {}).value || '',
            };
        });
        return params;
    }

    function renderCompleteness() {
        const box = document.getElementById('intakeCompleteness');
        if (!box || !workbook || !workbook.completeness) return;
        const c = workbook.completeness;
        let html = '<span class="badge text-bg-primary me-1">' + esc(c.overall_pct) + '% filled</span>';
        Object.keys(c.sections || {}).forEach(function (key) {
            const s = c.sections[key];
            html += '<span class="badge text-bg-light text-dark me-1">' + esc(key.replace(/_/g, ' ')) + ' ' + s.filled + '/' + s.total + '</span>';
        });
        box.innerHTML = html;
        const updated = document.getElementById('intakeUpdated');
        if (updated) {
            updated.textContent = (workbook.intake.updated_by_name ? workbook.intake.updated_by_name + ' · ' : '') + (workbook.intake.updated_at || '');
        }
    }

    function renderHeader() {
        const name = document.getElementById('intakePartyName');
        if (name) name.textContent = workbook.intake.party_name;
        const crumb = document.getElementById('intakeBreadcrumb');
        if (crumb) crumb.textContent = workbook.intake.site_label;
        const link = document.getElementById('intakePartyLink');
        if (link) link.href = '/crm/parties/' + workbook.intake.party_id;
        const select = document.getElementById('intakeSiteSelect');
        if (select) {
            select.innerHTML = (workbook.intake.sites || []).map(function (s) {
                return '<option value="' + esc(s.id) + '"' + (String(s.id) === String(workbook.intake.id) ? ' selected' : '') + '>' + esc(s.site_label) + '</option>';
            }).join('');
        }
        document.querySelectorAll('[data-save-sheet], [data-add-row], #btnAddSite').forEach(function (el) {
            el.disabled = !canEdit();
        });
        renderCompleteness();
    }

    function paintWorkbook() {
        renderHeader();
        renderProfile();
        document.getElementById('processSheet') && renderParamGroups(
            document.getElementById('processSheet'),
            meta.process_groups,
            workbook.process_fields
        );
        renderGrid('rawSheet', meta.raw_material_columns, workbook.raw_materials, 'raw_materials');
        renderGrid('actionsSheet', meta.action_columns, workbook.actions, 'actions');
        renderGrid('physicalSheet', meta.physical_columns, workbook.physical, 'physical');
        renderGrid('chemicalSheet', meta.chemical_columns, workbook.chemical, 'chemical');
        renderProduction();
    }

    async function loadMeta() {
        if (meta) return meta;
        const res = await apiCall('/api/crm/tech-intake/meta');
        meta = res.data;
        return meta;
    }

    async function openWorkbook(partyId, intakeId) {
        await loadMeta();
        deleted.raw_materials = [];
        deleted.physical = [];
        deleted.chemical = [];
        deleted.actions = [];
        if (intakeId) {
            const res = await apiCall('/api/crm/tech-intake/' + intakeId);
            workbook = res.data;
        } else {
            const res = await apiCall('/api/crm/parties/' + partyId + '/tech-intake', { method: 'POST', body: '{}' });
            workbook = res.data;
            if (window.history && workbook.intake) {
                window.history.replaceState({}, '', '/crm/parties/' + workbook.intake.party_id + '/intake?intake_id=' + workbook.intake.id);
            }
        }
        paintWorkbook();
    }

    async function saveSheet(sheet) {
        if (!workbook) return;
        let body = {};
        if (sheet === 'profile') {
            body = {
                site_label: (document.getElementById('intakeSiteLabel') || {}).value,
                review_date: (document.getElementById('intakeReviewDate') || {}).value,
                next_review_date: (document.getElementById('intakeNextReview') || {}).value,
                contacts: collectContacts(),
                fields: collectFields(document.getElementById('profileFieldsMount')),
            };
        } else if (sheet === 'process') {
            body = { fields: collectFields(document.getElementById('processSheet')) };
        } else if (sheet === 'raw_materials') {
            body = { rows: collectGrid('rawSheet', meta.raw_material_columns), deleted_ids: deleted.raw_materials };
        } else if (sheet === 'actions') {
            body = { rows: collectGrid('actionsSheet', meta.action_columns), deleted_ids: deleted.actions };
        } else if (sheet === 'physical') {
            body = { rows: collectGrid('physicalSheet', meta.physical_columns), deleted_ids: deleted.physical };
        } else if (sheet === 'chemical') {
            body = { rows: collectGrid('chemicalSheet', meta.chemical_columns), deleted_ids: deleted.chemical };
        } else if (sheet === 'production') {
            body = { params: collectProduction() };
        }
        const res = await apiCall('/api/crm/tech-intake/' + workbook.intake.id + '/sheets/' + sheet, {
            method: 'PUT',
            body: JSON.stringify(body),
        });
        workbook = res.data;
        deleted[sheet] = [];
        paintWorkbook();
        notice('Saved ' + sheet.replace(/_/g, ' ') + '.');
    }

    function bindWorkbook() {
        document.querySelectorAll('[data-save-sheet]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                saveSheet(btn.getAttribute('data-save-sheet')).catch(function (err) {
                    showError(err.message || 'Save failed');
                });
            });
        });
        document.querySelectorAll('[data-add-row]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const sheet = btn.getAttribute('data-add-row');
                if (sheet === 'raw_materials') {
                    workbook.raw_materials = (workbook.raw_materials || []).concat([emptyRow(meta.raw_material_columns)]);
                    renderGrid('rawSheet', meta.raw_material_columns, workbook.raw_materials, 'raw_materials');
                } else if (sheet === 'actions') {
                    workbook.actions = (workbook.actions || []).concat([emptyRow(meta.action_columns)]);
                    renderGrid('actionsSheet', meta.action_columns, workbook.actions, 'actions');
                } else if (sheet === 'physical') {
                    workbook.physical = (workbook.physical || []).concat([emptyRow(meta.physical_columns)]);
                    renderGrid('physicalSheet', meta.physical_columns, workbook.physical, 'physical');
                } else if (sheet === 'chemical') {
                    workbook.chemical = (workbook.chemical || []).concat([emptyRow(meta.chemical_columns)]);
                    renderGrid('chemicalSheet', meta.chemical_columns, workbook.chemical, 'chemical');
                }
            });
        });
        const siteSelect = document.getElementById('intakeSiteSelect');
        if (siteSelect) {
            siteSelect.addEventListener('change', function () {
                openWorkbook(workbook.intake.party_id, parseInt(siteSelect.value, 10)).catch(function (err) {
                    showError(err.message);
                });
            });
        }
        const addSite = document.getElementById('btnAddSite');
        if (addSite) {
            addSite.addEventListener('click', function () {
                const label = window.prompt('Plant / site name');
                if (!label) return;
                apiCall('/api/crm/parties/' + workbook.intake.party_id + '/tech-intake', {
                    method: 'POST',
                    body: JSON.stringify({ site_label: label }),
                }).then(function (res) {
                    workbook = res.data;
                    if (window.history && workbook.intake) {
                        window.history.replaceState({}, '', '/crm/parties/' + workbook.intake.party_id + '/intake?intake_id=' + workbook.intake.id);
                    }
                    paintWorkbook();
                    notice('Site workbook created.');
                }).catch(function (err) { showError(err.message); });
            });
        }
    }

    function renderIndex(rows) {
        const body = document.getElementById('intakeListBody');
        if (!body) return;
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="6" class="text-muted">No workbooks yet. Search a customer above to start one.</td></tr>';
            return;
        }
        body.innerHTML = rows.map(function (row) {
            return '<tr>' +
                '<td>' + esc(row.party_name) + '</td>' +
                '<td>' + esc(row.site_label) + '</td>' +
                '<td>' + esc(row.completeness_pct) + '%</td>' +
                '<td>' + esc(row.open_actions) + '</td>' +
                '<td>' + esc(row.updated_at || '') + '</td>' +
                '<td><a class="btn btn-sm btn-primary" href="/crm/parties/' + esc(row.party_id) + '/intake?intake_id=' + esc(row.id) + '">Open</a></td>' +
                '</tr>';
        }).join('');
    }

    function bindIndex() {
        const search = document.getElementById('intakePartySearch');
        const results = document.getElementById('intakePartyResults');
        let timer = null;
        function runSearch() {
            const q = search.value.trim();
            apiCall('/api/crm/tech-intake/parties?q=' + encodeURIComponent(q)).then(function (res) {
                const rows = res.data || [];
                results.innerHTML = rows.map(function (p) {
                    return '<button type="button" class="list-group-item list-group-item-action" data-party="' + esc(p.id) + '">' +
                        esc(p.name) + (p.region ? ' <span class="text-muted">· ' + esc(p.region) + '</span>' : '') +
                        '</button>';
                }).join('') || '<div class="text-muted small px-2 py-1">No matching companies.</div>';
                results.querySelectorAll('[data-party]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        window.location.href = '/crm/parties/' + btn.getAttribute('data-party') + '/intake';
                    });
                });
            }).catch(function (err) { showError(err.message); });
        }
        if (search) {
            search.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(runSearch, 250);
            });
        }
        const filter = document.getElementById('intakeListFilter');
        function loadList() {
            const q = filter ? filter.value.trim() : '';
            apiCall('/api/crm/tech-intake?q=' + encodeURIComponent(q)).then(function (res) {
                renderIndex(res.data || []);
            }).catch(function (err) { showError(err.message); });
        }
        if (filter) {
            filter.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(loadList, 250);
            });
        }
        loadList();
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (window.JLD_INTAKE_INDEX) {
            bindIndex();
            return;
        }
        if (!window.JLD_INTAKE_PARTY_ID && !window.JLD_INTAKE_ID) return;
        bindWorkbook();
        const params = new URLSearchParams(window.location.search);
        const fromQuery = parseInt(params.get('intake_id') || '0', 10);
        openWorkbook(window.JLD_INTAKE_PARTY_ID, fromQuery || window.JLD_INTAKE_ID || 0).catch(function (err) {
            showError(err.message || 'Could not open the intake workbook');
        });
    });
})();
