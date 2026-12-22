<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1 class="page-title"><i class="bi bi-calendar-check me-2"></i>Attendance</h1>
        <p class="page-subtitle mb-0">Enter days present and overtime hours. Loss-of-pay days, overtime pay, PF, ESI and net pay are calculated from salary and the current rules.</p>
    </div>
    <div class="d-flex gap-2 align-items-end">
        <div>
            <label class="form-label mb-1" for="attPeriod">Month</label>
            <input type="month" class="form-control" id="attPeriod">
        </div>
        <button type="button" class="btn btn-outline-primary" onclick="payrollLoadAttendance()">Load</button>
        <button type="button" class="btn btn-primary" id="btnSaveAttendance" onclick="payrollSaveAttendance()">Save attendance</button>
    </div>
</div>
<?php include __DIR__ . '/_nav.php'; ?>
<div id="error-container" class="error-message"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>
<p class="text-muted small" id="attHint">Blank attendance is treated as a full month present and zero overtime.</p>

<div class="card">
    <div class="card-body table-responsive">
        <table class="table table-sm" id="attendanceTable">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Days present</th>
                    <th>OT hours</th>
                    <th>LOP days</th>
                </tr>
            </thead>
            <tbody><tr><td colspan="4" class="text-muted">Loading…</td></tr></tbody>
        </table>
    </div>
</div>
<script>window.PAYROLL_PAGE = 'attendance';</script>
<script src="/js/payroll.js"></script>
