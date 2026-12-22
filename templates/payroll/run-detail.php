<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1 class="page-title" id="runTitle">Payroll run</h1>
        <p class="page-subtitle mb-0" id="runHint">OT, LOP, DA, PF, ESI, gratuity, bonus and net pay are calculated from attendance, salary and the current rules. Change attendance, then recalculate.</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary" id="btnProcess" onclick="payrollProcessRun()" disabled>Recalculate</button>
        <button type="button" class="btn btn-outline-danger" id="btnLock" onclick="payrollLockRun()" disabled>Lock</button>
    </div>
</div>
<?php include __DIR__ . '/_nav.php'; ?>
<div id="error-container" class="error-message"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>
<div id="runUnsaved" class="alert alert-warning" role="status" hidden>
    Attendance changed after this calculation. Recalculate and review the updated totals before locking.
</div>
<p class="mb-3"><a href="/payroll/attendance">Open attendance for this company</a></p>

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
<script src="/js/payroll.js?v=<?= filemtime(__DIR__ . '/../../public/js/payroll.js') ?>"></script>
