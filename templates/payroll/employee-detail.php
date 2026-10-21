<div class="page-header">
    <h1 class="page-title" id="empTitle">Employee</h1>
        <p class="page-subtitle mb-0">Enter the salary you pay. DA blank uses the establishment DA policy. PF, ESI, gratuity and bonus are calculated from current government rules — see the estimate below.</p>
</div>
<?php include __DIR__ . '/_nav.php'; ?>
<div id="error-container" class="error-message"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>

<form id="employeeForm" class="card mb-3">
    <div class="card-body row g-2">
        <div class="col-md-3">
            <label class="form-label" for="dCode">Code</label>
            <input class="form-control" id="dCode">
        </div>
        <div class="col-md-5">
            <label class="form-label" for="dName">Name</label>
            <input class="form-control" id="dName">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="dDesig">Designation</label>
            <input class="form-control" id="dDesig">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="dType">Employment type</label>
            <select class="form-select" id="dType">
                <option value="permanent">Permanent</option>
                <option value="fixed_term">Fixed-term</option>
                <option value="excluded_owner">Excluded owner</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="dJoin">Join date</label>
            <input type="date" class="form-control" id="dJoin">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="dExit">Exit date</label>
            <input type="date" class="form-control" id="dExit">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="dUan">UAN</label>
            <input class="form-control" id="dUan">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="dEsic">ESIC no.</label>
            <input class="form-control" id="dEsic">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="dPan">PAN</label>
            <input class="form-control" id="dPan">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="dStatus">Status</label>
            <select class="form-select" id="dStatus">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>
        <div class="col-md-4 d-flex align-items-end">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="dPfActuals">
                <label class="form-check-label" for="dPfActuals">PF on actuals</label>
            </div>
        </div>
        <div class="col-md-4 d-flex align-items-end">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="dDisabled">
                <label class="form-check-label" for="dDisabled">PwD</label>
            </div>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-primary">Save employee</button>
        </div>
    </div>
</form>

<div class="card mb-3" id="statPreviewCard">
    <div class="card-header">This month’s statutory estimate</div>
    <div class="card-body" id="statPreview">Save a salary structure to see DA, PF and ESI for the current month.</div>
</div>

<div class="card mb-3">
    <div class="card-header">Add / update salary structure</div>
    <div class="card-body">
        <form id="salaryForm" class="row g-2">
            <div class="col-md-3">
                <label class="form-label" for="sFrom">Effective from</label>
                <input type="date" class="form-control" id="sFrom">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="sBasic">Basic</label>
                <input type="number" class="form-control" id="sBasic" step="0.01">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="sDa">DA (blank = establishment)</label>
                <input type="number" class="form-control" id="sDa" step="0.01">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="sHra">HRA</label>
                <input type="number" class="form-control" id="sHra" step="0.01" value="0">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="sConv">Conveyance</label>
                <input type="number" class="form-control" id="sConv" step="0.01" value="0">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="sRet">Retaining allowance</label>
                <input type="number" class="form-control" id="sRet" step="0.01" value="0">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="sOther">Other allowances</label>
                <input type="number" class="form-control" id="sOther" step="0.01" value="0">
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-outline-primary">Save structure</button>
            </div>
        </form>
        <div class="table-responsive mt-3">
            <table class="table table-sm" id="salaryTable">
                <thead><tr><th>From</th><th>Basic</th><th>DA</th><th>HRA</th><th>Other</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
<script>window.PAYROLL_PAGE = 'employee-detail'; window.PAYROLL_EMPLOYEE_ID = <?= (int)($employee_id ?? 0) ?>;</script>
<script src="/js/payroll.js"></script>
