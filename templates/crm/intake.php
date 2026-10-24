<?php
$party_id = (int)($party_id ?? 0);
$intake_id = (int)($intake_id ?? 0);
$role = $user['role'] ?? '';
?>
<style>
.intake-workbook .nav-tabs .nav-link { font-size: 0.875rem; }
.intake-param-table th { width: 22%; font-weight: 600; }
.intake-param-table td.help { width: 28%; color: var(--jld-gray); font-size: 0.8rem; }
.intake-grid-wrap { overflow-x: auto; }
.intake-grid-wrap table { min-width: 1400px; }
.intake-grid-wrap input, .intake-grid-wrap select { min-width: 7rem; }
.intake-completeness .badge { font-weight: 500; }
.intake-section-title { font-size: 0.95rem; font-weight: 600; color: var(--jld-primary); margin: 1.25rem 0 0.5rem; }
</style>

<div class="intake-workbook">
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="/crm">CRM</a></li>
            <li class="breadcrumb-item"><a href="/crm/intake">Technical intake</a></li>
            <li class="breadcrumb-item active" id="intakeBreadcrumb">Workbook</li>
        </ol>
    </nav>

    <div id="error-container" class="error-message mb-3"></div>
    <div id="intakeNotice" class="alert alert-success d-none" role="alert"></div>

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
            <h1 class="page-title mb-1" id="intakePartyName">Loading…</h1>
            <p class="page-subtitle mb-0">
                Site
                <select class="form-select form-select-sm d-inline-block ms-1" id="intakeSiteSelect" style="width: auto; min-width: 12rem;"></select>
                <button type="button" class="btn btn-sm btn-outline-primary ms-2" id="btnAddSite">Add plant / site</button>
            </p>
        </div>
        <div class="text-end">
            <div class="intake-completeness mb-1" id="intakeCompleteness"></div>
            <div class="small text-muted" id="intakeUpdated">–</div>
            <a href="#" class="btn btn-sm btn-outline-secondary mt-2" id="intakePartyLink">Company profile</a>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" id="intakeTabs" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-profile" type="button">Customer profile</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-raw" type="button">Raw materials</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-process" type="button">Process and quality</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-actions" type="button">Support actions</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-production" type="button">Production details</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-physical" type="button">Physical properties</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-chemical" type="button">Chemical analysis</button></li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="tab-profile">
            <div class="card crm-section-card">
                <div class="card-body" id="profileSheet">Loading…</div>
                <div class="card-footer text-end">
                    <button type="button" class="btn btn-primary" data-save-sheet="profile">Save customer profile</button>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="tab-raw">
            <div class="card crm-section-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>One row per material, grade and supplier. Monthly value = quantity × CFR price.</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="raw_materials">Add material</button>
                </div>
                <div class="card-body p-0">
                    <div class="intake-grid-wrap" id="rawSheet"></div>
                </div>
                <div class="card-footer text-end">
                    <button type="button" class="btn btn-primary" data-save-sheet="raw_materials">Save raw materials</button>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="tab-process">
            <div class="card crm-section-card">
                <div class="card-body" id="processSheet">Loading…</div>
                <div class="card-footer text-end">
                    <button type="button" class="btn btn-primary" data-save-sheet="process">Save process and quality</button>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="tab-actions">
            <div class="card crm-section-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Track each issue, trial and agreed action. Record customer acceptance before closure.</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="actions">Add action</button>
                </div>
                <div class="card-body p-0">
                    <div class="intake-grid-wrap" id="actionsSheet"></div>
                </div>
                <div class="card-footer text-end">
                    <button type="button" class="btn btn-primary" data-save-sheet="actions">Save support actions</button>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="tab-production">
            <div class="card crm-section-card">
                <div class="card-body p-0" id="productionSheet"></div>
                <div class="card-footer text-end">
                    <button type="button" class="btn btn-primary" data-save-sheet="production">Save production details</button>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="tab-physical">
            <div class="card crm-section-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>One row per material / lot / test. Enter percentages as 5.0 for 5%, not 0.05.</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="physical">Add test row</button>
                </div>
                <div class="card-body p-0">
                    <div class="intake-grid-wrap" id="physicalSheet"></div>
                </div>
                <div class="card-footer text-end">
                    <button type="button" class="btn btn-primary" data-save-sheet="physical">Save physical properties</button>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="tab-chemical">
            <div class="card crm-section-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Enter oxide and moisture values as percentage points. Record dry / as-received basis.</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="chemical">Add analysis row</button>
                </div>
                <div class="card-body p-0">
                    <div class="intake-grid-wrap" id="chemicalSheet"></div>
                </div>
                <div class="card-footer text-end">
                    <button type="button" class="btn btn-primary" data-save-sheet="chemical">Save chemical analysis</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.JLD_INTAKE_PARTY_ID = <?= $party_id ?>;
window.JLD_INTAKE_ID = <?= $intake_id ?>;
window.JLD_USER_ROLE = <?= json_encode($role) ?>;
</script>
<script src="/js/crm-tech-intake.js"></script>
