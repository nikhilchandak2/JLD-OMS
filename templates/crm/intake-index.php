<?php $role = $user['role'] ?? ''; ?>
<style>
.intake-page { max-width: 880px; }
.intake-search-bar { position: relative; }
.intake-search-bar i { position: absolute; left: 0.9rem; top: 50%; transform: translateY(-50%); color: var(--jld-gray); }
.intake-search-bar input { padding-left: 2.4rem; }
.intake-file-list { display: flex; flex-direction: column; gap: 0.5rem; }
.intake-file { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: 0.85rem 1rem; border: 1px solid var(--jld-border); border-radius: 0.75rem; background: #fff; text-decoration: none; color: inherit; }
.intake-file:hover { border-color: var(--jld-primary); color: inherit; }
.intake-file strong { display: block; }
.intake-file small { color: var(--jld-gray); }
#intakePartyResults .list-group-item { border-radius: 0.65rem; margin-bottom: 0.35rem; }
</style>
<div class="intake-page">
    <?php include __DIR__ . '/../partials/crm-nav.php'; ?>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1">
                    <li class="breadcrumb-item"><a href="<?= htmlspecialchars($crmHome) ?>">CRM</a></li>
                    <li class="breadcrumb-item active">Technical intake</li>
                </ol>
            </nav>
            <h1 class="page-title mb-1">Technical intake</h1>
            <p class="page-subtitle mb-0">One file per plant. Marketing fills the site and materials; technical fills the plant and lab.</p>
        </div>
    </div>

    <div id="error-container" class="error-message mb-3"></div>

    <div class="intake-search-bar mb-3">
        <i class="bi bi-search"></i>
        <input type="search" class="form-control" id="intakePartySearch" placeholder="Search a customer to open or start a plant file…" autocomplete="off">
    </div>
    <div class="list-group mb-3" id="intakePartyResults"></div>

    <h2 class="h6 mb-2 text-muted">Open plant files</h2>
    <div id="intakeListBody" class="intake-file-list">
        <div class="text-muted">Loading…</div>
    </div>
</div>

<script>
window.JLD_INTAKE_INDEX = true;
window.JLD_USER_ROLE = <?= json_encode($role) ?>;
</script>
<script src="/js/crm-tech-intake.js"></script>
