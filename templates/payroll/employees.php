<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1 class="page-title"><i class="bi bi-people me-2"></i>Employees</h1>
        <p class="page-subtitle mb-0">Staff on the active company. Proprietors and partners must be marked excluded owner so they stay off PF, ESI, and gratuity.</p>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#employeeModal" onclick="payrollOpenEmployeeModal()">
        <i class="bi bi-person-plus me-1"></i> Add employee
    </button>
</div>
<?php include __DIR__ . '/_nav.php'; ?>
<div id="error-container" class="error-message"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>

<div class="card">
    <div class="card-body table-responsive">
        <table class="table table-striped" id="employeesTable">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Type</th>
                    <th>Joined</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody><tr><td colspan="6" class="text-muted">Loading…</td></tr></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">New employee</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label" for="empCode">Code</label>
                        <input class="form-control" id="empCode">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="empName">Name</label>
                        <input class="form-control" id="empName">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="empDesig">Designation</label>
                        <input class="form-control" id="empDesig">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="empType">Employment type</label>
                        <select class="form-select" id="empType">
                            <option value="permanent">Permanent</option>
                            <option value="fixed_term">Fixed-term</option>
                            <option value="excluded_owner">Excluded owner (proprietor / partner)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="empJoin">Join date</label>
                        <input type="date" class="form-control" id="empJoin">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="empUan">UAN</label>
                        <input class="form-control" id="empUan">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="empEsic">ESIC no.</label>
                        <input class="form-control" id="empEsic">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="empBasic">Basic</label>
                        <input type="number" class="form-control" id="empBasic" value="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="empHra">HRA</label>
                        <input type="number" class="form-control" id="empHra" value="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="empOther">Other allowances</label>
                        <input type="number" class="form-control" id="empOther" value="0">
                    </div>
                    <div class="col-md-6">
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="empPfActuals">
                            <label class="form-check-label" for="empPfActuals">PF on actuals (above ceiling)</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="empDisabled">
                            <label class="form-check-label" for="empDisabled">Person with disability (ESI ceiling ₹25,000)</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="payrollSaveNewEmployee()">Save</button>
            </div>
        </div>
    </div>
</div>
<script>window.PAYROLL_PAGE = 'employees';</script>
<script src="/js/payroll.js"></script>
