<div class="page-header">
    <h1 class="page-title"><i class="bi bi-cash-stack me-2"></i>Payroll</h1>
    <p class="page-subtitle mb-0">Rajasthan payroll with 2026 Labour Code rules — PF, ESI, gratuity, DA, and bonus. Use the company switcher for the legal entity you are paying.</p>
</div>
<?php include __DIR__ . '/_nav.php'; ?>
<div id="error-container" class="error-message"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>

<div class="row g-3 mb-3" id="payrollStatCards">
    <div class="col-md-3">
        <div class="card"><div class="card-body">
            <div class="text-muted small">Covered employees</div>
            <div class="fs-4 fw-semibold" id="statHeadcount">—</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card"><div class="card-body">
            <div class="text-muted small">This month’s run</div>
            <div class="fs-4 fw-semibold" id="statRun">—</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card"><div class="card-body">
            <div class="text-muted small">Legal form</div>
            <div class="fs-5 fw-semibold" id="statLegal">—</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card"><div class="card-body">
            <div class="text-muted small">Establishment</div>
            <div class="fs-5 fw-semibold" id="statType">—</div>
        </div></div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Statutory due dates</div>
    <div class="card-body" id="dueDates">Loading…</div>
</div>

<div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-primary" href="/payroll/employees"><i class="bi bi-people me-1"></i> Employees</a>
    <a class="btn btn-outline-primary" href="/payroll/runs"><i class="bi bi-calendar3 me-1"></i> Monthly runs</a>
    <a class="btn btn-outline-primary" href="/payroll/establishments"><i class="bi bi-building me-1"></i> Establishments</a>
</div>
<script>window.PAYROLL_PAGE = 'dashboard';</script>
<script src="/js/payroll.js"></script>
