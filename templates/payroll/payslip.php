<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1 class="page-title">Payslip</h1>
        <p class="page-subtitle mb-0">Frozen statutory snapshot for this run.</p>
    </div>
    <button type="button" class="btn btn-outline-primary d-print-none" onclick="window.print()">Print</button>
</div>
<?php include __DIR__ . '/_nav.php'; ?>
<div id="error-container" class="error-message d-print-none"></div>
<div id="payslipRoot" class="card">
    <div class="card-body">Loading…</div>
</div>
<script>window.PAYROLL_PAGE = 'payslip'; window.PAYROLL_RUN_ID = <?= (int)($run_id ?? 0) ?>; window.PAYROLL_EMPLOYEE_ID = <?= (int)($employee_id ?? 0) ?>;</script>
<script src="/js/payroll.js"></script>
