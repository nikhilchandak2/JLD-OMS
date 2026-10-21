<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1 class="page-title" id="runTitle">Payroll run</h1>
        <p class="page-subtitle mb-0" id="runHint">Employees and statutory amounts (DA, PF, ESI, gratuity, bonus) are calculated from saved salaries and the latest government rules. Enter OT or LOP only if this month is different, then recalculate.</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary" id="btnProcess" onclick="payrollProcessRun()">Recalculate</button>
        <button type="button" class="btn btn-outline-danger" id="btnLock" onclick="payrollLockRun()">Lock</button>
    </div>
</div>
<?php include __DIR__ . '/_nav.php'; ?>
<div id="error-container" class="error-message"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>

<div class="row g-3 mb-3" id="runTotals"></div>
<div class="card">
    <div class="card-body table-responsive">
        <table class="table table-sm" id="runLinesTable">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>OT hours</th>
                    <th>LOP days</th>
                    <th>DA</th>
                    <th>Gross</th>
                    <th>PF</th>
                    <th>ESI</th>
                    <th>Net</th>
                    <th></th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>
<script>window.PAYROLL_PAGE = 'run-detail'; window.PAYROLL_RUN_ID = <?= (int)($run_id ?? 0) ?>;</script>
<script src="/js/payroll.js"></script>
