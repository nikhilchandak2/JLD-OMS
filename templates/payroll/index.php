<div class="page-header">
    <h1 class="page-title"><i class="bi bi-cash-stack me-2"></i>Payroll overview</h1>
    <p class="page-subtitle mb-0">Feed salary and attendance. PF, ESI, DA, gratuity, bonus, overtime and net pay are calculated from the current Rajasthan and Labour Code rules.</p>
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

<p class="text-muted mb-0">Save employee salaries, enter this month’s attendance, then create the run. The system calculates the statutory amounts.</p>
<script>window.PAYROLL_PAGE = 'dashboard';</script>
<script src="/js/payroll.js"></script>
