(function () {
    const page = window.PAYROLL_PAGE;
    if (!page) return;
    let runDetailGen = 0;

    const rupee = (n) => '₹' + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const labelMap = {
        proprietorship: 'Proprietorship',
        partnership: 'Partnership',
        company: 'Company',
        commercial: 'Commercial',
        factory: 'Factory',
        mine: 'Mine',
        mining: 'Mining',
        permanent: 'Permanent',
        fixed_term: 'Fixed-term',
        excluded_owner: 'Excluded owner',
        draft: 'Draft',
        processed: 'Processed',
        locked: 'Locked',
        active: 'Active',
        inactive: 'Inactive',
    };
    const label = (v) => labelMap[v] || (v || '—');

    function statusBadge(status) {
        const map = { draft: 'secondary', processed: 'info', locked: 'success', active: 'success', inactive: 'secondary' };
        return `<span class="badge bg-${map[status] || 'secondary'}">${escapeHtml(label(status))}</span>`;
    }

    async function boot() {
        try {
            if (page === 'dashboard') await loadDashboard();
            if (page === 'employees') await loadEmployees();
            if (page === 'employee-detail') await loadEmployeeDetail();
            if (page === 'runs') await loadRuns();
            if (page === 'run-detail') await loadRunDetail();
            if (page === 'payslip') await loadPayslip();
            if (page === 'establishments') await loadEstablishment();
            if (page === 'rules') await loadRules();
        } catch (err) {
            showError(err.message || 'Failed to load payroll');
        }
    }

    async function loadDashboard() {
        const res = await apiCall('/api/payroll/dashboard');
        const d = res.data || {};
        const est = d.establishment || {};
        setText('statHeadcount', String(d.headcount ?? 0));
        setText('statRun', d.current_run ? statusBadge(d.current_run.status) : 'None yet', true);
        setText('statLegal', label(est.legal_form));
        setText('statType', label(est.establishment_type));
        const due = d.due_dates || {};
        const el = document.getElementById('dueDates');
        if (el) {
            el.innerHTML = `<p class="mb-1">${escapeHtml(due.label || '')}</p>
                <p class="mb-0">PF: <strong>${escapeHtml(due.pf || '—')}</strong> · ESI: <strong>${escapeHtml(due.esi || '—')}</strong></p>`;
        }
    }

    async function loadEmployees() {
        const res = await apiCall('/api/payroll/employees');
        const rows = res.data || [];
        const tbody = document.querySelector('#employeesTable tbody');
        if (!tbody) return;
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-muted">No employees yet.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map((e) => {
            const preview = e.statutory_preview || {};
            const salary = e.current_salary || {};
            return `<tr>
            <td>${escapeHtml(e.employee_code)}</td>
            <td>${escapeHtml(e.name)}</td>
            <td>${escapeHtml(label(e.employment_type))}</td>
            <td>${salary.basic != null ? rupee(salary.basic) : '—'}</td>
            <td>${preview.da != null ? rupee(preview.da) : '—'}</td>
            <td>${preview.pf_employee != null ? rupee(preview.pf_employee) : '—'}</td>
            <td>${statusBadge(e.status)}</td>
            <td><a href="/payroll/employees/${e.id}">Open</a></td>
        </tr>`;
        }).join('');
    }

    window.payrollOpenEmployeeModal = function () {
        const join = document.getElementById('empJoin');
        if (join && !join.value) join.value = new Date().toISOString().slice(0, 10);
    };

    window.payrollSaveNewEmployee = async function () {
        try {
            if (num('empBasic') <= 0) {
                throw new Error('Enter the monthly salary (Basic) you are paying this employee.');
            }
            const daRaw = val('empDa');
            await apiCall('/api/payroll/employees', {
                method: 'POST',
                body: JSON.stringify({
                    employee_code: val('empCode'),
                    name: val('empName'),
                    designation: val('empDesig'),
                    employment_type: val('empType'),
                    join_date: val('empJoin'),
                    uan: val('empUan'),
                    esic_no: val('empEsic'),
                    is_disabled: chk('empDisabled'),
                    pf_on_actuals: chk('empPfActuals'),
                    salary: {
                        effective_from: val('empJoin'),
                        basic: num('empBasic'),
                        da: daRaw === '' ? null : Number(daRaw.replace(/[₹,\s]/g, '')),
                        hra: num('empHra'),
                        other_allowances: num('empOther'),
                    },
                }),
            });
            showSuccess('Employee saved. DA, PF and ESI will be calculated from the latest government rules on the payroll run.');
            bootstrap.Modal.getInstance(document.getElementById('employeeModal'))?.hide();
            await loadEmployees();
        } catch (err) {
            showError(err.message);
        }
    };

    async function loadEmployeeDetail() {
        const id = window.PAYROLL_EMPLOYEE_ID;
        const res = await apiCall('/api/payroll/employees/' + id);
        const e = res.data || {};
        setText('empTitle', e.name || 'Employee');
        setVal('dCode', e.employee_code);
        setVal('dName', e.name);
        setVal('dDesig', e.designation);
        setVal('dType', e.employment_type);
        setVal('dJoin', dateInput(e.join_date));
        setVal('dExit', dateInput(e.exit_date));
        setVal('dUan', e.uan);
        setVal('dEsic', e.esic_no);
        setVal('dPan', e.pan);
        setVal('dStatus', e.status);
        setChk('dPfActuals', e.pf_on_actuals);
        setChk('dDisabled', e.is_disabled);
        renderSalaryTable(e.salary_structures || []);
        renderStatutoryPreview(e.statutory_preview);
        bindEmployeeDetailForms(id);
    }

    function bindEmployeeDetailForms(id) {
        const empForm = document.getElementById('employeeForm');
        const salForm = document.getElementById('salaryForm');
        if (empForm && !empForm.dataset.bound) {
            empForm.dataset.bound = '1';
            empForm.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                try {
                    await apiCall('/api/payroll/employees/' + id, {
                        method: 'PUT',
                        body: JSON.stringify({
                            employee_code: val('dCode'),
                            name: val('dName'),
                            designation: val('dDesig'),
                            employment_type: val('dType'),
                            join_date: val('dJoin'),
                            exit_date: val('dExit'),
                            uan: val('dUan'),
                            esic_no: val('dEsic'),
                            pan: val('dPan'),
                            status: val('dStatus'),
                            pf_on_actuals: chk('dPfActuals'),
                            is_disabled: chk('dDisabled'),
                        }),
                    });
                    showSuccess('Employee updated.');
                } catch (err) {
                    showError(err.message);
                }
            });
        }
        if (salForm && !salForm.dataset.bound) {
            salForm.dataset.bound = '1';
            salForm.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                try {
                    const daRaw = val('sDa');
                    const res = await apiCall('/api/payroll/employees/' + id + '/salary', {
                        method: 'POST',
                        body: JSON.stringify({
                            effective_from: val('sFrom'),
                            basic: num('sBasic'),
                            da: daRaw === '' ? null : Number(daRaw),
                            hra: num('sHra'),
                            conveyance: num('sConv'),
                            retaining_allowance: num('sRet'),
                            other_allowances: num('sOther'),
                        }),
                    });
                    showSuccess('Salary structure saved. Statutory amounts below are estimated from current government rules.');
                    renderSalaryTable((res.data && res.data.salary_structures) || []);
                    renderStatutoryPreview(res.data && res.data.statutory_preview);
                } catch (err) {
                    showError(err.message);
                }
            });
        }
    }

    function renderStatutoryPreview(preview) {
        const el = document.getElementById('statPreview');
        if (!el) return;
        if (!preview) {
            el.innerHTML = 'Save a salary structure to see DA, PF and ESI for the current month.';
            return;
        }
        const reasons = preview.reasons || [];
        el.innerHTML = `<div class="row g-2">
            ${[['Basic', preview.basic], ['DA', preview.da], ['PF (employee)', preview.pf_employee], ['ESI (employee)', preview.esi_employee], ['Gross', preview.gross_earnings], ['Net pay', preview.net_pay]].map(([k, v]) =>
                `<div class="col-md-2"><div class="text-muted small">${k}</div><div class="fw-semibold">${rupee(v)}</div></div>`
            ).join('')}
        </div>
        <ul class="small text-muted mb-0 mt-2">${reasons.map((r) => `<li>${escapeHtml(r)}</li>`).join('')}</ul>`;
    }

    function renderSalaryTable(rows) {
        const tbody = document.querySelector('#salaryTable tbody');
        if (!tbody) return;
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-muted">No salary structure yet.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map((s) => `<tr>
            <td>${formatDate(s.effective_from)}</td>
            <td>${rupee(s.basic)}</td>
            <td>${s.da === null || s.da === '' ? 'Establishment DA' : rupee(s.da)}</td>
            <td>${rupee(s.hra)}</td>
            <td>${rupee(s.other_allowances)}</td>
        </tr>`).join('');
    }

    async function loadRuns() {
        const res = await apiCall('/api/payroll/runs');
        const rows = res.data || [];
        const tbody = document.querySelector('#runsTable tbody');
        if (!tbody) return;
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-muted">No runs yet.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map((r) => `<tr>
            <td>${escapeHtml(periodLabel(r.period_year, r.period_month))}</td>
            <td>${statusBadge(r.status)}</td>
            <td>${escapeHtml(String(r.line_count ?? 0))}</td>
            <td>${rupee(r.net_total)}</td>
            <td><a href="/payroll/runs/${r.id}">Open</a></td>
        </tr>`).join('');
        const month = document.getElementById('runPeriod');
        if (month && !month.value) month.value = new Date().toISOString().slice(0, 7);
    }

    window.payrollCreateRun = async function () {
        const raw = val('runPeriod');
        const parts = raw.split('-');
        try {
            const res = await apiCall('/api/payroll/runs', {
                method: 'POST',
                body: JSON.stringify({ year: Number(parts[0]), month: Number(parts[1]) }),
            });
            window.location.href = '/payroll/runs/' + res.data.id;
        } catch (err) {
            showError(err.message);
        }
    };

    async function loadRunDetail() {
        const id = window.PAYROLL_RUN_ID;
        const gen = ++runDetailGen;
        const res = await apiCall('/api/payroll/runs/' + id);
        if (gen !== runDetailGen) return;
        const run = res.data || {};
        setText('runTitle', 'Payroll · ' + periodLabel(run.period_year, run.period_month) + ' · ' + label(run.status));
        if (run.overtime_hint) setText('runHint', run.overtime_hint);
        const locked = run.status === 'locked';
        document.getElementById('btnProcess')?.toggleAttribute('disabled', locked);
        document.getElementById('btnLock')?.toggleAttribute('disabled', run.status !== 'processed');
        const totals = run.totals || {};
        const box = document.getElementById('runTotals');
        if (box) {
            box.innerHTML = [
                ['Employees', totals.employee_count ?? 0],
                ['Gross', rupee(totals.gross_earnings)],
                ['Net pay', rupee(totals.net_pay)],
                ['Employer cost', rupee(totals.employer_cost)],
            ].map(([k, v]) => `<div class="col-md-3"><div class="card"><div class="card-body"><div class="text-muted small">${k}</div><div class="fs-5 fw-semibold">${v}</div></div></div>`).join('');
        }
        const tbody = document.querySelector('#runLinesTable tbody');
        const lines = run.lines || [];
        if (!locked && !lines.length && !window.__payrollAutoCalc) {
            window.__payrollAutoCalc = true;
            try {
                await apiCall('/api/payroll/runs/' + id + '/process', {
                    method: 'POST',
                    body: JSON.stringify({ lines: [] }),
                });
                await loadRunDetail();
                return;
            } catch (err) {
                showError(err.message);
            }
        }
        if (tbody) {
            if (!lines.length) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-muted">No employees were calculated. Add employees with salary under this company, then click Recalculate.</td></tr>';
            } else {
                tbody.innerHTML = lines.map((l) => `<tr data-emp="${l.employee_id}">
                    <td>${escapeHtml(l.employee_name)}<div class="small text-muted">${escapeHtml(l.employee_code || '')}</div></td>
                    <td><input type="number" class="form-control form-control-sm ot-hours" value="${escapeHtml(String(l.overtime_hours ?? 0))}" ${locked ? 'disabled' : ''}></td>
                    <td><input type="number" class="form-control form-control-sm lop-days" value="${escapeHtml(String(l.lop_days ?? 0))}" ${locked ? 'disabled' : ''}></td>
                    <td>${rupee(l.da)}</td>
                    <td>${rupee(l.gross_earnings)}</td>
                    <td>${rupee(l.pf_employee)}</td>
                    <td>${rupee(l.esi_employee)}</td>
                    <td>${rupee(l.net_pay)}</td>
                    <td><a href="/payroll/runs/${id}/payslips/${l.employee_id}">Payslip</a></td>
                </tr>`).join('');
            }
        }
    }

    function collectLineInputs() {
        return Array.from(document.querySelectorAll('#runLinesTable tbody tr[data-emp]')).map((tr) => ({
            employee_id: Number(tr.getAttribute('data-emp')),
            overtime_hours: Number(tr.querySelector('.ot-hours')?.value || 0),
            lop_days: Number(tr.querySelector('.lop-days')?.value || 0),
        }));
    }

    window.payrollProcessRun = async function () {
        try {
            await apiCall('/api/payroll/runs/' + window.PAYROLL_RUN_ID + '/process', {
                method: 'POST',
                body: JSON.stringify({ lines: collectLineInputs() }),
            });
            showSuccess('Payroll recalculated from saved salaries and current government rules.');
            await loadRunDetail();
        } catch (err) {
            showError(err.message);
        }
    };

    window.payrollLockRun = async function () {
        if (!confirm('Lock this run? Amounts will not change after that.')) return;
        try {
            await apiCall('/api/payroll/runs/' + window.PAYROLL_RUN_ID + '/lock', { method: 'POST', body: '{}' });
            showSuccess('Run locked.');
            await loadRunDetail();
        } catch (err) {
            showError(err.message);
        }
    };

    async function loadPayslip() {
        const res = await apiCall(`/api/payroll/runs/${window.PAYROLL_RUN_ID}/payslips/${window.PAYROLL_EMPLOYEE_ID}`);
        const d = res.data || {};
        const run = d.run || {};
        const line = d.line || {};
        const est = d.establishment || {};
        const reasons = line.reasons_json || [];
        const root = document.getElementById('payslipRoot');
        if (!root) return;
        root.innerHTML = `<div class="card-body">
            <div class="d-flex justify-content-between flex-wrap">
                <div>
                    <h2 class="h4">${escapeHtml(line.employee_name || '')}</h2>
                    <div class="text-muted">${escapeHtml(line.employee_code || '')} · ${escapeHtml(line.designation || '')}</div>
                </div>
                <div class="text-end">
                    <div>${escapeHtml(periodLabel(run.period_year, run.period_month))}</div>
                    <div class="small text-muted">${escapeHtml(label(est.legal_form))} · ${escapeHtml(label(est.establishment_type))}</div>
                </div>
            </div>
            <hr>
            <div class="row">
                <div class="col-md-6">
                    <h3 class="h6">Earnings</h3>
                    ${row('Basic', line.basic)}${row('DA', line.da)}${row('HRA', line.hra)}
                    ${row('Conveyance', line.conveyance)}${row('Other', line.other_allowances)}
                    ${row('Overtime', line.overtime_pay)}${row('Bonus paid', line.bonus_paid)}
                    ${row('Gross', line.gross_earnings, true)}
                </div>
                <div class="col-md-6">
                    <h3 class="h6">Deductions</h3>
                    ${row('PF (employee)', line.pf_employee)}${row('ESI (employee)', line.esi_employee)}
                    ${row('Professional tax', line.professional_tax)}${row('LWF', line.lwf)}
                    ${row('Net pay', line.net_pay, true)}
                    <h3 class="h6 mt-3">Employer</h3>
                    ${row('PF + EDLI + admin', (Number(line.pf_employer||0)+Number(line.edli||0)+Number(line.pf_admin||0)))}
                    ${row('ESI (employer)', line.esi_employer)}
                    ${row('Gratuity accrual', line.gratuity_accrual)}
                    ${row('Bonus accrual', line.bonus_accrual)}
                </div>
            </div>
            <p class="small mt-3 mb-1"><strong>Code wages:</strong> ${rupee(line.code_wages)} — PF, ESI, gratuity and bonus use this figure after the 50% rule.</p>
            <ul class="small text-muted mb-0">${reasons.map((r) => `<li>${escapeHtml(r)}</li>`).join('')}</ul>
        </div>`;
    }

    function row(name, amount, strong) {
        const cls = strong ? 'fw-semibold' : '';
        return `<div class="d-flex justify-content-between ${cls}"><span>${escapeHtml(name)}</span><span>${rupee(amount)}</span></div>`;
    }

    async function loadEstablishment() {
        const res = await apiCall('/api/payroll/establishment');
        const e = res.data || {};
        setVal('eLegal', e.legal_form);
        setVal('eType', e.establishment_type);
        setVal('eState', e.state || 'RJ');
        setVal('ePfCode', e.pf_code);
        setVal('eEsiCode', e.esi_code);
        setVal('eDaMode', e.da_mode);
        setVal('eDaPct', e.da_percent);
        setVal('eDaAmt', e.da_amount);
        setVal('eMw', e.mw_industry);
        setVal('eBonus', e.bonus_percent);
        setVal('eNotes', e.notes);
        setChk('ePfReg', e.pf_registered);
        setChk('eEsiReg', e.esi_registered);
        setChk('eGratReg', e.gratuity_registered);
        setChk('eEsiOverride', e.esi_override);
        setChk('eBonusAnnual', e.bonus_annual_only);

        const typeEl = document.getElementById('eType');
        if (typeEl && !typeEl.dataset.bound) {
            typeEl.dataset.bound = '1';
            typeEl.addEventListener('change', () => {
                const type = typeEl.value;
                if (type === 'mine') {
                    setChk('ePfReg', true);
                    setChk('eGratReg', true);
                    setChk('eEsiReg', false);
                } else {
                    setChk('ePfReg', true);
                    setChk('eEsiReg', true);
                    setChk('eGratReg', true);
                }
            });
        }

        document.getElementById('establishmentForm')?.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            try {
                await apiCall('/api/payroll/establishment', {
                    method: 'PUT',
                    body: JSON.stringify({
                        legal_form: val('eLegal'),
                        establishment_type: val('eType'),
                        state: val('eState'),
                        pf_code: val('ePfCode'),
                        esi_code: val('eEsiCode'),
                        da_mode: val('eDaMode'),
                        da_percent: num('eDaPct'),
                        da_amount: num('eDaAmt'),
                        mw_industry: val('eMw'),
                        bonus_percent: num('eBonus'),
                        notes: val('eNotes'),
                        pf_registered: chk('ePfReg'),
                        esi_registered: chk('eEsiReg'),
                        gratuity_registered: chk('eGratReg'),
                        esi_override: chk('eEsiOverride'),
                        bonus_annual_only: chk('eBonusAnnual'),
                    }),
                });
                showSuccess('Establishment saved.');
            } catch (err) {
                showError(err.message);
            }
        });
    }

    async function loadRules() {
        const res = await apiCall('/api/payroll/rules');
        const rows = res.data || [];
        const root = document.getElementById('rulesList');
        if (!root) return;
        const canEdit = !!window.PAYROLL_CAN_EDIT_RULES;
        root.innerHTML = rows.map((r) => {
            const payload = JSON.stringify(r.payload || {}, null, 2);
            return `<div class="card">
                <div class="card-body">
                    <div class="d-flex justify-content-between flex-wrap gap-2">
                        <div>
                            <div class="fw-semibold">${escapeHtml(r.label)}</div>
                            <div class="small text-muted">${escapeHtml(r.rule_key)} · from ${formatDate(r.effective_from)}${r.effective_to ? ' to ' + formatDate(r.effective_to) : ' onwards'}</div>
                        </div>
                    </div>
                    <p class="small mt-2 mb-2">${escapeHtml(r.notes || '')}</p>
                    <textarea class="form-control font-monospace small rule-payload" data-id="${r.id}" rows="8" ${canEdit ? '' : 'readonly'}>${escapeHtml(payload)}</textarea>
                    ${canEdit ? `<button type="button" class="btn btn-sm btn-primary mt-2" onclick="payrollSaveRule(${r.id})">Save</button>` : ''}
                </div>
            </div>`;
        }).join('');
    }

    window.payrollSaveRule = async function (id) {
        const ta = document.querySelector(`.rule-payload[data-id="${id}"]`);
        try {
            const payload = JSON.parse(ta.value);
            await apiCall('/api/payroll/rules/' + id, {
                method: 'PUT',
                body: JSON.stringify({ payload }),
            });
            showSuccess('Rule updated.');
        } catch (err) {
            showError(err.message || 'Invalid JSON');
        }
    };

    function periodLabel(year, month) {
        const d = new Date(Date.UTC(Number(year), Number(month) - 1, 1));
        return d.toLocaleString('en-IN', { month: 'long', year: 'numeric', timeZone: 'UTC' });
    }
    function val(id) { return (document.getElementById(id)?.value || '').trim(); }
    function num(id) {
        const raw = val(id).replace(/[₹,\s]/g, '');
        const n = Number(raw);
        return Number.isFinite(n) ? n : 0;
    }
    function chk(id) { return !!document.getElementById(id)?.checked; }
    function setVal(id, v) { const el = document.getElementById(id); if (el) el.value = v == null ? '' : String(v); }
    function setChk(id, v) { const el = document.getElementById(id); if (el) el.checked = v === true || v === 1 || v === '1'; }
    function setText(id, html, asHtml) {
        const el = document.getElementById(id);
        if (!el) return;
        if (asHtml) el.innerHTML = html;
        else el.textContent = html;
    }
    function dateInput(v) {
        if (!v) return '';
        const m = String(v).match(/^(\d{4}-\d{2}-\d{2})/);
        return m ? m[1] : '';
    }

    document.addEventListener('DOMContentLoaded', boot);
})();
