<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1 class="page-title"><i class="bi bi-calendar3 me-2"></i>Monthly runs</h1>
        <p class="page-subtitle mb-0">Creating a month immediately pulls every active employee with a saved salary and calculates DA, PF, ESI and the rest. Lock the run when the figures are final.</p>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#runModal">New run</button>
</div>
<?php include __DIR__ . '/_nav.php'; ?>
<div id="error-container" class="error-message"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>

<div class="card">
    <div class="card-body table-responsive">
        <table class="table table-striped" id="runsTable">
            <thead>
                <tr>
                    <th>Period</th>
                    <th>Status</th>
                    <th>Employees</th>
                    <th>Net pay</th>
                    <th></th>
                </tr>
            </thead>
            <tbody><tr><td colspan="5" class="text-muted">Loading…</td></tr></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="runModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create payroll run</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="runPeriod">Month</label>
                <input type="month" class="form-control" id="runPeriod">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="payrollCreateRun()">Create</button>
            </div>
        </div>
    </div>
</div>
<script>window.PAYROLL_PAGE = 'runs';</script>
<script src="/js/payroll.js"></script>
