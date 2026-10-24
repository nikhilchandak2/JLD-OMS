<?php $role = $user['role'] ?? ''; ?>
<div class="page-header mb-4">
    <div class="d-flex justify-content-between align-items-end flex-wrap gap-3">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1">
                    <li class="breadcrumb-item"><a href="/crm">CRM</a></li>
                    <li class="breadcrumb-item active">Technical intake</li>
                </ol>
            </nav>
            <h1 class="page-title mb-1">Customer technical intake</h1>
            <p class="page-subtitle mb-0">One workbook per customer site — the same format marketing and technical fill together.</p>
        </div>
    </div>
</div>

<div id="error-container" class="error-message mb-3"></div>
<div id="intakeNotice" class="alert alert-success d-none" role="alert"></div>

<div class="card mb-3">
    <div class="card-body">
        <label class="form-label" for="intakePartySearch">Open or start a workbook</label>
        <input type="search" class="form-control" id="intakePartySearch" placeholder="Search a customer…" autocomplete="off">
        <div class="list-group mt-2" id="intakePartyResults"></div>
        <p class="form-text mb-0">Pick a company to open its site workbook. Add another plant from inside the workbook.</p>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>Site workbooks</span>
        <input type="search" class="form-control form-control-sm" id="intakeListFilter" placeholder="Filter by company or site" style="max-width: 260px;">
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Company</th>
                    <th>Site</th>
                    <th>Filled</th>
                    <th>Open actions</th>
                    <th>Updated</th>
                    <th></th>
                </tr>
            </thead>
            <tbody id="intakeListBody">
                <tr><td colspan="6" class="text-muted">Loading…</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
window.JLD_INTAKE_INDEX = true;
window.JLD_USER_ROLE = <?= json_encode($role) ?>;
</script>
<script src="/js/crm-tech-intake.js"></script>
