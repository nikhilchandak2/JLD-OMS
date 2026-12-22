/**
 * Plant-file UI for marketing + technical.
 * Excel fields, shown as short screens with forms and cards.
 */
(function () {
    const SCREENS = {
        site: { save: ['profile'], label: 'Save site', hint: 'Site — marketing' },
        materials: { save: ['raw_materials'], label: 'Save materials', hint: 'Materials — marketing' },
        plant: { save: ['process', 'production'], label: 'Save plant', hint: 'Plant — technical' },
        lab: { save: ['physical', 'chemical'], label: 'Save lab', hint: 'Lab — technical' },
        actions: { save: ['actions'], label: 'Save follow-up', hint: 'Follow-up — shared' },
    };
    const RAW_GROUPS = [
        { title: 'Material', keys: ['material_code', 'raw_material', 'grade_spec', 'function_application', 'supplier', 'origin_country'] },
        { title: 'CFR commercials', keys: ['qty_month', 'qty_unit', 'currency', 'cfr_price', 'destination_port', 'monthly_cfr_value'] },
        { title: 'Supply details', keys: ['moq', 'lead_time_days', 'payment_terms', 'quote_date', 'valid_until', 'packaging', 'current_stock', 'supply_quality_concerns', 'target_cfr_price', 'spec_links', 'demand_remarks'], collapsed: true },
    ];
    const PHYS_GROUPS = [
        { title: 'Sample', keys: ['material_body', 'material_id_grade', 'supplier_lot', 'test_date'] },
        { title: 'Body', keys: ['moisture_pct', 'density', 'viscosity_value', 'viscosity_unit', 'residue_pct', 'sieve_size_um', 'plasticity_method'] },
        { title: 'Fired & colour', keys: ['dry_mor_mpa', 'drying_shrinkage_pct', 'firing_shrinkage_pct', 'loi_pct', 'fired_mor_mpa', 'water_absorption_pct', 'lab_l', 'lab_a', 'lab_b', 'test_conditions', 'report_link'], collapsed: true },
    ];
    const CHEM_GROUPS = [
        { title: 'Sample', keys: ['material_body', 'material_id_grade', 'supplier_lot', 'test_date'] },
        { title: 'Oxides %', keys: ['sio2', 'al2o3', 'k2o', 'na2o', 'cao', 'fe2o3', 'tio2', 'mgo', 'loi_pct'], layout: 'oxides' },
        { title: 'Report', keys: ['reported_total', 'te_value', 'te_definition', 'material_type', 'moisture_pct', 'test_method_basis', 'coa_link'], collapsed: true },
    ];
    const ACTION_PRIMARY = ['issue', 'priority', 'status', 'owner_name', 'due_date'];
    const ACTION_MORE = ['opened_date', 'material_line_id', 'next_action', 'result_evidence', 'customer_acceptance', 'closed_date'];
    const OXIDE_SHORT = {
        sio2: 'SiO₂', al2o3: 'Al₂O₃', k2o: 'K₂O', na2o: 'Na₂O', cao: 'CaO',
        fe2o3: 'Fe₂O₃', tio2: 'TiO₂', mgo: 'MgO', loi_pct: 'LOI',
    };

    let meta = null;
    let workbook = null;
    let currentScreen = 'site';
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
        setTimeout(function () { box.classList.add('d-none'); }, 3500);
    }

    function canEdit() {
        return !!(meta && meta.can_edit && workbook && workbook.can_edit);
    }

    function colMap(columns) {
        const map = {};
        (columns || []).forEach(function (col) { map[col.key] = col; });
        return map;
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
        const ph = col.help ? ' placeholder="' + esc(col.help) + '"' : '';
        if (col.type === 'select') {
            let html = '<select class="form-select form-select-sm" data-col="' + name + '"' + disabled + '>';
            html += '<option value=""></option>';
            (col.options || []).forEach(function (opt) {
                html += '<option value="' + esc(opt) + '"' + (val === opt ? ' selected' : '') + '>' + esc(opt) + '</option>';
            });
            return html + '</select>';
        }
        if (col.type === 'textarea') {
            return '<textarea class="' + cls + '" rows="2" data-col="' + name + '"' + ph + disabled + '>' + esc(val) + '</textarea>';
        }
        const type = col.type === 'number' ? 'number' : (col.type === 'date' ? 'date' : 'text');
        const step = col.type === 'number' ? ' step="any"' : '';
        return '<input type="' + type + '"' + step + ' class="' + cls + '" data-col="' + name + '" value="' + esc(val) + '"' + ph + disabled + '>';
    }

    function fieldCell(col, value, extraClass) {
        if (!col) return '';
        const wide = col.type === 'textarea' ? ' wide' : '';
        return '<div class="intake-field' + wide + '"><label>' + esc(col.label) + '</label>' +
            inputControl(col, value, extraClass) + '</div>';
    }

    function oxideCell(col, value) {
        if (!col) return '';
        const label = OXIDE_SHORT[col.key] || col.label;
        return '<div class="intake-oxide"><label>' + esc(label) + '</label>' + inputControl(col, value) + '</div>';
    }

    function renderGroupFields(cols, row, group) {
        if (group.layout === 'oxides') {
            let html = '<div class="intake-subhead">' + esc(group.title) + '</div><div class="intake-oxides">';
            group.keys.forEach(function (key) {
                html += oxideCell(cols[key], row[key]);
            });
            return html + '</div>';
        }
        let inner = '';
        group.keys.forEach(function (key) {
            const col = cols[key];
            if (!col) return;
            const value = col.type === 'computed' ? (row.monthly_cfr_value == null ? '' : row.monthly_cfr_value) : row[key];
            inner += fieldCell(col, value, key === 'qty_month' || key === 'cfr_price' ? 'js-cfr' : '');
        });
        if (group.collapsed) {
            return '<details class="intake-more"><summary>' + esc(group.title) + '</summary><div class="intake-fields">' + inner + '</div></details>';
        }
        return '<div class="intake-subhead">' + esc(group.title) + '</div>' + inner;
    }

    function renderFieldGroups(container, groups, values, openCount) {
        if (!container) return;
        const keepOpen = openCount == null ? 1 : openCount;
        let html = '';
        (groups || []).forEach(function (group, i) {
            html += '<details class="intake-acc"' + (i < keepOpen ? ' open' : '') + '>';
            html += '<summary>' + esc(group.label) + '</summary><div class="intake-fields">';
            (group.fields || []).forEach(function (field) {
                html += fieldCell(field, fieldValue(values, field.key));
            });
            html += '</div></details>';
        });
        container.innerHTML = html;
    }

    function collectFields(root) {
        const fields = {};
        if (!root) return fields;
        root.querySelectorAll('[data-col]').forEach(function (el) {
            fields[el.getAttribute('data-col')] = el.value;
        });
        return fields;
    }

    function renderSiteMeta() {
        const mount = document.getElementById('siteMetaFields');
        if (!mount || !workbook) return;
        const intake = workbook.intake;
        const dis = canEdit() ? '' : ' disabled';
        mount.innerHTML =
            '<div class="intake-field"><label>Plant / site name</label><input class="form-control form-control-sm" id="intakeSiteLabel" value="' + esc(intake.site_label) + '"' + dis + '></div>' +
            '<div class="intake-field"><label>Review date</label><input type="date" class="form-control form-control-sm" id="intakeReviewDate" value="' + esc(intake.review_date || '') + '"' + dis + '></div>' +
            '<div class="intake-field"><label>Next review</label><input type="date" class="form-control form-control-sm" id="intakeNextReview" value="' + esc(intake.next_review_date || '') + '"' + dis + '></div>';
    }

    function renderContacts() {
        const mount = document.getElementById('contactsSheet');
        if (!mount) return;
        const dis = canEdit() ? '' : ' disabled';
        let html = '<div class="intake-contact-grid">';
        Object.keys(meta.contact_slots).forEach(function (slot) {
            const spec = meta.contact_slots[slot];
            const person = (workbook.contacts && workbook.contacts[slot]) || {};
            html += '<div class="intake-contact-card">' +
                '<strong>' + esc(spec.label) + '</strong>' +
                '<div class="intake-fields">' +
                '<div class="intake-field"><label>Name</label><input class="form-control form-control-sm" data-contact="' + esc(slot) + '" data-cfield="name" value="' + esc(person.name) + '"' + dis + '></div>' +
                '<div class="intake-field"><label>Title</label><input class="form-control form-control-sm" data-contact="' + esc(slot) + '" data-cfield="role" value="' + esc(person.role) + '"' + dis + '></div>' +
                '<div class="intake-field wide"><label>Email</label><input class="form-control form-control-sm" data-contact="' + esc(slot) + '" data-cfield="email" value="' + esc(person.email) + '"' + dis + '></div>' +
                '<div class="intake-field"><label>Phone</label><input class="form-control form-control-sm" data-contact="' + esc(slot) + '" data-cfield="phone" value="' + esc(person.phone) + '"' + dis + '></div>' +
                '</div></div>';
        });
        html += '</div>';
        mount.innerHTML = html;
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

    function bindCardEvents(mount, sheetKey) {
        if (!mount) return;
        mount.querySelectorAll('.js-cfr').forEach(function (el) {
            el.addEventListener('input', refreshCfrCard);
        });
        mount.querySelectorAll('[data-del-row]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const card = btn.closest('.intake-item');
                const id = parseInt(card.getAttribute('data-row-id') || '0', 10);
                if (id) deleted[sheetKey].push(id);
                card.remove();
            });
        });
        mount.querySelectorAll('[data-col="raw_material"], [data-col="material_body"], [data-col="issue"]').forEach(function (el) {
            el.addEventListener('input', function () {
                const title = el.closest('.intake-item').querySelector('.intake-item-head strong');
                if (title && el.value) title.textContent = el.value;
            });
        });
    }

    function renderCards(containerId, columns, rows, sheetKey, groups, titleKey) {
        const mount = document.getElementById(containerId);
        if (!mount) return;
        const cols = colMap(columns);
        const list = rows && rows.length ? rows : [emptyRow(columns)];
        mount.innerHTML = list.map(function (row, index) {
            const title = row[titleKey] || row.raw_material || row.issue || ('Row ' + (index + 1));
            let html = '<div class="intake-item" data-row-id="' + esc(row.id || '') + '"><div class="intake-item-head">';
            html += '<strong>' + esc(title || 'New') + '</strong>';
            if (canEdit()) html += '<button type="button" class="btn btn-sm btn-outline-danger py-0" data-del-row="' + esc(sheetKey) + '">Remove</button>';
            html += '</div><div class="intake-fields">';
            groups.forEach(function (group) {
                html += renderGroupFields(cols, row, group);
            });
            html += '</div></div>';
            return html;
        }).join('');
        bindCardEvents(mount, sheetKey);
    }

    function refreshCfrCard(ev) {
        const card = ev.target.closest('.intake-item');
        if (!card) return;
        const qty = parseFloat((card.querySelector('[data-col="qty_month"]') || {}).value);
        const price = parseFloat((card.querySelector('[data-col="cfr_price"]') || {}).value);
        const out = card.querySelector('[data-col="monthly_cfr_value"]');
        if (out) out.value = (!isNaN(qty) && !isNaN(price)) ? (qty * price).toFixed(2) : '';
        const title = card.querySelector('strong');
        const name = card.querySelector('[data-col="raw_material"]');
        if (title && name && name.value) title.textContent = name.value;
    }

    function collectCards(containerId, columns) {
        const rows = [];
        const mount = document.getElementById(containerId);
        if (!mount) return rows;
        mount.querySelectorAll('.intake-item').forEach(function (card) {
            const row = { id: parseInt(card.getAttribute('data-row-id') || '0', 10) || null };
            columns.forEach(function (col) {
                if (col.type === 'computed' || col.readonly) return;
                const el = card.querySelector('[data-col="' + col.key + '"]');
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

    function snapshotRows(sheet) {
        if (sheet === 'raw_materials') workbook.raw_materials = collectCards('rawSheet', meta.raw_material_columns);
        else if (sheet === 'actions') workbook.actions = collectCards('actionsSheet', meta.action_columns);
        else if (sheet === 'physical') workbook.physical = collectCards('physicalSheet', meta.physical_columns);
        else if (sheet === 'chemical') workbook.chemical = collectCards('chemicalSheet', meta.chemical_columns);
    }

    function applySavedIds(containerId, rows) {
        const cards = document.querySelectorAll('#' + containerId + ' .intake-item');
        (rows || []).forEach(function (row, i) {
            if (cards[i] && row.id) cards[i].setAttribute('data-row-id', String(row.id));
        });
    }

    function renderActions() {
        const mount = document.getElementById('actionsSheet');
        if (!mount) return;
        const cols = colMap(meta.action_columns);
        const rows = workbook.actions && workbook.actions.length ? workbook.actions : [emptyRow(meta.action_columns)];
        mount.innerHTML = rows.map(function (row) {
            let html = '<div class="intake-item" data-row-id="' + esc(row.id || '') + '">' +
                '<div class="intake-item-head"><strong>' + esc(row.issue || row.action_code || 'New action') + '</strong>' +
                (canEdit() ? '<button type="button" class="btn btn-sm btn-outline-danger py-0" data-del-row="actions">Remove</button>' : '') +
                '</div><div class="intake-fields">';
            ACTION_PRIMARY.forEach(function (key) { html += fieldCell(cols[key], row[key]); });
            html += '<details class="intake-more"><summary>Dates, evidence, close-out</summary><div class="intake-fields">';
            ACTION_MORE.forEach(function (key) { html += fieldCell(cols[key], row[key]); });
            html += '</div></details></div></div>';
            return html;
        }).join('');
        bindCardEvents(mount, 'actions');
    }

    function renderProduction() {
        const mount = document.getElementById('productionSheet');
        if (!mount || !workbook) return;
        const dis = canEdit() ? '' : ' disabled';
        const byStage = {};
        (workbook.production || []).forEach(function (row) {
            if (!byStage[row.stage]) byStage[row.stage] = [];
            byStage[row.stage].push(row);
        });
        const stages = Object.keys(byStage);
        let html = '';
        stages.forEach(function (stage, i) {
            html += '<details class="intake-acc"' + (i === 0 ? ' open' : '') + '><summary>' + esc(stage) + '</summary>';
            html += '<div class="intake-prod-grid">';
            html += '<div class="intake-prod-head"><span>Parameter</span><span>Actual</span><span>Target</span><span class="pnotes">Notes</span></div>';
            byStage[stage].forEach(function (row) {
                html += '<div class="intake-prod-row" data-param="' + esc(row.param_key) + '">' +
                    '<div class="pname">' + esc(row.label) + ' <span class="punit">' + esc(row.unit) + '</span></div>' +
                    '<input class="form-control form-control-sm" data-pfield="actual_value" value="' + esc(row.actual_value) + '"' + dis + '>' +
                    '<input class="form-control form-control-sm" data-pfield="target_value" value="' + esc(row.target_value) + '"' + dis + '>' +
                    '<input class="form-control form-control-sm pnotes" data-pfield="notes" value="' + esc(row.notes) + '"' + dis + '>' +
                    '</div>';
            });
            html += '</div></details>';
        });
        mount.innerHTML = html;
    }

    function collectProduction() {
        const params = {};
        document.querySelectorAll('#productionSheet [data-param]').forEach(function (row) {
            params[row.getAttribute('data-param')] = {
                actual_value: (row.querySelector('[data-pfield="actual_value"]') || {}).value || '',
                target_value: (row.querySelector('[data-pfield="target_value"]') || {}).value || '',
                notes: (row.querySelector('[data-pfield="notes"]') || {}).value || '',
            };
        });
        return params;
    }

    function renderHeader() {
        document.getElementById('intakePartyName').textContent = workbook.intake.party_name;
        document.getElementById('intakeBreadcrumb').textContent = workbook.intake.site_label;
        const link = document.getElementById('intakePartyLink');
        if (link) link.href = '/crm/parties/' + workbook.intake.party_id;
        const select = document.getElementById('intakeSiteSelect');
        if (select) {
            select.innerHTML = (workbook.intake.sites || []).map(function (s) {
                return '<option value="' + esc(s.id) + '"' + (String(s.id) === String(workbook.intake.id) ? ' selected' : '') + '>' + esc(s.site_label) + '</option>';
            }).join('');
        }
        const c = workbook.completeness || {};
        document.getElementById('intakeCompleteness').textContent = (c.overall_pct == null ? '–' : c.overall_pct + '% filled');
        const who = workbook.intake.updated_by_name ? workbook.intake.updated_by_name + ' · ' : '';
        document.getElementById('intakeUpdated').textContent = who + (workbook.intake.updated_at || '');
        document.querySelectorAll('[data-add-row], #btnAddSite, #btnSaveScreen').forEach(function (el) {
            el.disabled = !canEdit();
        });
        syncSaveBar();
    }

    function syncSaveBar() {
        const spec = SCREENS[currentScreen];
        const hint = document.getElementById('intakeSaveHint');
        const btn = document.getElementById('btnSaveScreen');
        if (hint) hint.textContent = spec.hint;
        if (btn) btn.textContent = spec.label;
    }

    function showScreen(name) {
        currentScreen = name;
        document.querySelectorAll('#intakeNav button').forEach(function (btn) {
            btn.classList.toggle('active', btn.getAttribute('data-screen') === name);
        });
        document.querySelectorAll('.intake-screen').forEach(function (el) {
            el.classList.toggle('active', el.getAttribute('data-screen') === name);
        });
        syncSaveBar();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function paintWorkbook() {
        renderHeader();
        renderSiteMeta();
        renderContacts();
        renderFieldGroups(document.getElementById('profileSheet'), meta.profile_groups, workbook.profile_fields, 2);
        renderFieldGroups(document.getElementById('processSheet'), meta.process_groups, workbook.process_fields, 1);
        renderCards('rawSheet', meta.raw_material_columns, workbook.raw_materials, 'raw_materials', RAW_GROUPS, 'raw_material');
        renderCards('physicalSheet', meta.physical_columns, workbook.physical, 'physical', PHYS_GROUPS, 'material_body');
        renderCards('chemicalSheet', meta.chemical_columns, workbook.chemical, 'chemical', CHEM_GROUPS, 'material_body');
        renderActions();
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
            workbook = (await apiCall('/api/crm/tech-intake/' + intakeId)).data;
        } else {
            workbook = (await apiCall('/api/crm/parties/' + partyId + '/tech-intake', { method: 'POST', body: '{}' })).data;
            if (window.history && workbook.intake) {
                window.history.replaceState({}, '', '/crm/parties/' + workbook.intake.party_id + '/intake?intake_id=' + workbook.intake.id);
            }
        }
        paintWorkbook();
    }

    function payloadFor(sheet) {
        if (sheet === 'profile') {
            return {
                site_label: (document.getElementById('intakeSiteLabel') || {}).value,
                review_date: (document.getElementById('intakeReviewDate') || {}).value,
                next_review_date: (document.getElementById('intakeNextReview') || {}).value,
                contacts: collectContacts(),
                fields: collectFields(document.getElementById('profileSheet')),
            };
        }
        if (sheet === 'process') return { fields: collectFields(document.getElementById('processSheet')) };
        if (sheet === 'raw_materials') return { rows: collectCards('rawSheet', meta.raw_material_columns), deleted_ids: deleted.raw_materials };
        if (sheet === 'actions') return { rows: collectCards('actionsSheet', meta.action_columns), deleted_ids: deleted.actions };
        if (sheet === 'physical') return { rows: collectCards('physicalSheet', meta.physical_columns), deleted_ids: deleted.physical };
        if (sheet === 'chemical') return { rows: collectCards('chemicalSheet', meta.chemical_columns), deleted_ids: deleted.chemical };
        if (sheet === 'production') return { params: collectProduction() };
        return {};
    }

    async function saveScreen() {
        if (!workbook) return;
        const spec = SCREENS[currentScreen];
        let last = null;
        for (let i = 0; i < spec.save.length; i++) {
            const sheet = spec.save[i];
            last = await apiCall('/api/crm/tech-intake/' + workbook.intake.id + '/sheets/' + sheet, {
                method: 'PUT',
                body: JSON.stringify(payloadFor(sheet)),
            });
            deleted[sheet] = [];
        }
        workbook = last.data;
        renderHeader();
        if (currentScreen === 'materials') applySavedIds('rawSheet', workbook.raw_materials);
        if (currentScreen === 'actions') applySavedIds('actionsSheet', workbook.actions);
        if (currentScreen === 'lab') {
            applySavedIds('physicalSheet', workbook.physical);
            applySavedIds('chemicalSheet', workbook.chemical);
        }
        notice(spec.label.replace('Save ', 'Saved ') + '.');
    }

    function bindWorkbook() {
        document.getElementById('intakeNav').addEventListener('click', function (ev) {
            const btn = ev.target.closest('[data-screen]');
            if (btn) showScreen(btn.getAttribute('data-screen'));
        });
        document.getElementById('btnSaveScreen').addEventListener('click', function () {
            saveScreen().catch(function (err) { showError(err.message || 'Save failed'); });
        });
        document.querySelectorAll('[data-add-row]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const sheet = btn.getAttribute('data-add-row');
                snapshotRows(sheet);
                if (sheet === 'raw_materials') {
                    workbook.raw_materials = (workbook.raw_materials || []).concat([emptyRow(meta.raw_material_columns)]);
                    renderCards('rawSheet', meta.raw_material_columns, workbook.raw_materials, 'raw_materials', RAW_GROUPS, 'raw_material');
                } else if (sheet === 'actions') {
                    workbook.actions = (workbook.actions || []).concat([emptyRow(meta.action_columns)]);
                    renderActions();
                } else if (sheet === 'physical') {
                    workbook.physical = (workbook.physical || []).concat([emptyRow(meta.physical_columns)]);
                    renderCards('physicalSheet', meta.physical_columns, workbook.physical, 'physical', PHYS_GROUPS, 'material_body');
                } else if (sheet === 'chemical') {
                    workbook.chemical = (workbook.chemical || []).concat([emptyRow(meta.chemical_columns)]);
                    renderCards('chemicalSheet', meta.chemical_columns, workbook.chemical, 'chemical', CHEM_GROUPS, 'material_body');
                }
            });
        });
        document.getElementById('intakeSiteSelect').addEventListener('change', function () {
            openWorkbook(workbook.intake.party_id, parseInt(this.value, 10)).catch(function (err) { showError(err.message); });
        });
        document.getElementById('btnAddSite').addEventListener('click', function () {
            const label = window.prompt('Plant name');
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
                notice('Plant file created.');
            }).catch(function (err) { showError(err.message); });
        });
    }

    function renderIndex(rows) {
        const body = document.getElementById('intakeListBody');
        if (!body) return;
        if (!rows.length) {
            body.innerHTML = '<div class="text-muted">No plant files yet. Search a customer above to start one.</div>';
            return;
        }
        body.innerHTML = rows.map(function (row) {
            return '<a class="intake-file" href="/crm/parties/' + esc(row.party_id) + '/intake?intake_id=' + esc(row.id) + '">' +
                '<div><strong>' + esc(row.party_name) + '</strong><small>' + esc(row.site_label) + '</small></div>' +
                '<div class="text-end"><strong>' + esc(row.completeness_pct) + '%</strong><small class="d-block">' +
                esc(row.open_actions || 0) + ' open · ' + esc((row.updated_at || '').slice(0, 16)) + '</small></div></a>';
        }).join('');
    }

    function bindIndex() {
        const search = document.getElementById('intakePartySearch');
        const results = document.getElementById('intakePartyResults');
        let allRows = [];
        let searchTimer = null;

        function filterList() {
            const q = search.value.trim().toLowerCase();
            const filtered = !q ? allRows : allRows.filter(function (row) {
                return (String(row.party_name || '') + ' ' + String(row.site_label || '')).toLowerCase().indexOf(q) !== -1;
            });
            renderIndex(filtered);
        }

        function runSearch() {
            const q = search.value.trim();
            filterList();
            if (q.length < 1) {
                results.innerHTML = '';
                return;
            }
            apiCall('/api/crm/tech-intake/parties?q=' + encodeURIComponent(q)).then(function (res) {
                const rows = res.data || [];
                results.innerHTML = rows.map(function (p) {
                    return '<a class="list-group-item list-group-item-action" href="/crm/parties/' + esc(p.id) + '/intake">' +
                        esc(p.name) + (p.region ? ' <span class="text-muted">· ' + esc(p.region) + '</span>' : '') + '</a>';
                }).join('') || '<div class="text-muted small px-2 py-1">No matching companies.</div>';
            }).catch(function (err) { showError(err.message); });
        }

        search.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(runSearch, 220);
        });

        function loadList() {
            apiCall('/api/crm/tech-intake').then(function (res) {
                allRows = res.data || [];
                filterList();
            }).catch(function (err) { showError(err.message); });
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
            showError(err.message || 'Could not open the plant file');
        });
    });
})();
