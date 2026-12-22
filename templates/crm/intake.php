<?php
$party_id = (int)($party_id ?? 0);
$intake_id = (int)($intake_id ?? 0);
$role = $user['role'] ?? '';
?>
<style>
.intake-page { max-width: 1080px; }
.intake-head { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 1rem; align-items: end; margin-bottom: 1rem; padding-bottom: 0.85rem; border-bottom: 1px solid var(--jld-border); }
.intake-nav { display: flex; gap: 0.4rem; overflow-x: auto; padding: 0.25rem 0 0.5rem; margin-bottom: 1rem; position: sticky; top: 0; background: #fff; z-index: 6; }
.intake-nav button { border: 1px solid var(--jld-border); background: #fff; border-radius: 999px; padding: 0.35rem 0.85rem 0.4rem; white-space: nowrap; font-size: 0.875rem; color: var(--jld-primary); line-height: 1.15; }
.intake-nav button .who { display: block; font-size: 0.65rem; color: var(--jld-gray); font-weight: 400; }
.intake-nav button.active { background: var(--jld-primary); color: #fff; border-color: var(--jld-primary); }
.intake-nav button.active .who { color: rgba(255,255,255,0.8); }
.intake-screen { display: none; padding-bottom: 4.75rem; }
.intake-screen.active { display: block; }
.intake-block { margin-bottom: 1.15rem; }
.intake-block h2 { font-size: 0.92rem; font-weight: 700; color: var(--jld-primary); margin-bottom: 0.65rem; }
.intake-fields { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 0.7rem 0.9rem; }
.intake-item .intake-fields { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); }
.intake-field label { display: block; font-size: 0.75rem; font-weight: 600; margin-bottom: 0.18rem; color: #344054; }
.intake-field .form-control, .intake-field .form-select { min-height: 2.15rem; }
.intake-field.wide { grid-column: 1 / -1; }
.intake-item { border: 1px solid var(--jld-border); border-radius: 0.75rem; padding: 0.85rem 1rem; margin-bottom: 0.7rem; background: #fff; box-shadow: 0 1px 2px rgba(43, 35, 94, 0.04); }
.intake-item-head { display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; margin-bottom: 0.55rem; }
.intake-item-head strong { font-size: 0.9rem; }
.intake-subhead { grid-column: 1 / -1; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: var(--jld-gray); margin: 0.35rem 0 0; }
.intake-acc, .intake-more { grid-column: 1 / -1; border: 1px solid var(--jld-border); border-radius: 0.65rem; background: #fff; margin-bottom: 0.65rem; }
.intake-item .intake-more { margin: 0.15rem 0 0; }
.intake-acc > summary, .intake-more > summary { cursor: pointer; list-style: none; padding: 0.65rem 0.9rem; font-size: 0.88rem; font-weight: 650; color: var(--jld-primary); }
.intake-acc > summary::-webkit-details-marker, .intake-more > summary::-webkit-details-marker { display: none; }
.intake-acc > summary::after, .intake-more > summary::after { content: 'Show'; float: right; font-size: 0.72rem; font-weight: 500; color: var(--jld-gray); }
.intake-acc[open] > summary::after, .intake-more[open] > summary::after { content: 'Hide'; }
.intake-acc > .intake-fields, .intake-acc > .intake-prod-grid, .intake-more > .intake-fields { padding: 0 0.9rem 0.9rem; }
.intake-contact-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 0.75rem; }
.intake-contact-card { border: 1px solid var(--jld-border); border-radius: 0.75rem; padding: 0.8rem 0.9rem; background: #fff; }
.intake-contact-card > strong { display: block; font-size: 0.82rem; margin-bottom: 0.55rem; color: var(--jld-primary); }
.intake-oxides { grid-column: 1 / -1; display: grid; grid-template-columns: repeat(9, minmax(0, 1fr)); gap: 0.4rem; }
.intake-oxide label { display: block; font-size: 0.7rem; font-weight: 700; margin-bottom: 0.12rem; }
.intake-oxide .form-control { padding: 0.25rem 0.35rem; min-height: 2rem; }
.intake-prod-grid { display: grid; gap: 0.35rem; }
.intake-prod-head, .intake-prod-row { display: grid; grid-template-columns: minmax(11rem, 1.6fr) 1fr 1fr 1.2fr; gap: 0.45rem; align-items: center; }
.intake-prod-head { font-size: 0.72rem; font-weight: 650; color: var(--jld-gray); padding: 0 0.1rem; }
.intake-prod-row .pname { font-size: 0.84rem; }
.intake-prod-row .punit { color: var(--jld-gray); font-size: 0.72rem; }
.intake-sticky { position: fixed; left: 0; right: 0; bottom: 0; background: rgba(255,255,255,0.97); border-top: 1px solid var(--jld-border); padding: 0.65rem 1.25rem; z-index: 20; }
.intake-sticky-inner { max-width: 1080px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; }
@media (max-width: 900px) {
    .intake-head { grid-template-columns: 1fr; }
    .intake-oxides { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 768px) {
    .intake-prod-head, .intake-prod-row { grid-template-columns: minmax(8rem, 1.4fr) 1fr 1fr; }
    .intake-prod-head .pnotes, .intake-prod-row .pnotes { display: none; }
}
</style>

<div class="intake-page intake-workbook">
    <?php include __DIR__ . '/../partials/crm-nav.php'; ?>
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="<?= htmlspecialchars($crmHome) ?>">CRM</a></li>
            <li class="breadcrumb-item"><a href="/crm/intake">Technical intake</a></li>
            <li class="breadcrumb-item active" id="intakeBreadcrumb">Plant file</li>
        </ol>
    </nav>

    <div id="error-container" class="error-message mb-3"></div>
    <div id="intakeNotice" class="alert alert-success d-none py-2" role="alert"></div>

    <div class="intake-head">
        <div>
            <h1 class="page-title mb-1" id="intakePartyName">Loading…</h1>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <label class="small text-muted mb-0" for="intakeSiteSelect">Plant</label>
                <select class="form-select form-select-sm" id="intakeSiteSelect" style="width: auto; min-width: 11rem;"></select>
                <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddSite">Add plant</button>
                <a href="#" class="small" id="intakePartyLink">Company profile</a>
            </div>
        </div>
        <div class="text-md-end">
            <div class="fw-semibold" id="intakeCompleteness">–</div>
            <div class="small text-muted" id="intakeUpdated"></div>
        </div>
    </div>

    <div class="intake-nav" id="intakeNav">
        <button type="button" class="active" data-screen="site">Site <span class="who">Marketing</span></button>
        <button type="button" data-screen="materials">Materials <span class="who">Marketing</span></button>
        <button type="button" data-screen="plant">Plant <span class="who">Technical</span></button>
        <button type="button" data-screen="lab">Lab <span class="who">Technical</span></button>
        <button type="button" data-screen="actions">Follow-up <span class="who">Shared</span></button>
    </div>

    <div class="intake-screen active" data-screen="site">
        <div class="intake-block">
            <h2>Plant</h2>
            <div class="intake-fields" id="siteMetaFields"></div>
        </div>
        <div class="intake-block">
            <h2>Contacts</h2>
            <div class="intake-contacts" id="contactsSheet"></div>
        </div>
        <div id="profileSheet"></div>
    </div>

    <div class="intake-screen" data-screen="materials">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <p class="small text-muted mb-0">One card per grade and supplier. Monthly value is quantity × CFR price.</p>
            <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="raw_materials">Add material</button>
        </div>
        <div id="rawSheet"></div>
    </div>

    <div class="intake-screen" data-screen="plant">
        <div id="processSheet"></div>
        <div class="intake-block">
            <h2>Production details</h2>
            <div id="productionSheet"></div>
        </div>
    </div>

    <div class="intake-screen" data-screen="lab">
        <div class="intake-block">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="mb-0">Physical properties</h2>
                <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="physical">Add test</button>
            </div>
            <p class="small text-muted">Percentages as 5.0 for 5%. MOR in MPa.</p>
            <div id="physicalSheet"></div>
        </div>
        <div class="intake-block">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="mb-0">Chemical analysis</h2>
                <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="chemical">Add analysis</button>
            </div>
            <p class="small text-muted">Oxides as percentage points. Record dry or as-received basis.</p>
            <div id="chemicalSheet"></div>
        </div>
    </div>

    <div class="intake-screen" data-screen="actions">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <p class="small text-muted mb-0">Close only after the customer has accepted the result.</p>
            <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="actions">Add action</button>
        </div>
        <div id="actionsSheet"></div>
    </div>

    <div class="intake-sticky">
        <div class="intake-sticky-inner">
            <span class="small text-muted" id="intakeSaveHint">Site — marketing</span>
            <button type="button" class="btn btn-primary" id="btnSaveScreen">Save site</button>
        </div>
    </div>
</div>

<script>
window.JLD_INTAKE_PARTY_ID = <?= $party_id ?>;
window.JLD_INTAKE_ID = <?= $intake_id ?>;
window.JLD_USER_ROLE = <?= json_encode($role) ?>;
</script>
<script src="/js/crm-tech-intake.js"></script>
