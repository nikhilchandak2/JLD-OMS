<div class="page-header">
    <h1 class="page-title"><i class="bi bi-journal-text me-2"></i>Statutory rules</h1>
    <p class="page-subtitle mb-0">Dated Labour Code rates. Payroll runs freeze the rule that applied on the last day of the month. <?= !empty($can_edit_rules) ? 'Admin can edit payloads.' : 'Accounts can view; only Admin can edit rates.' ?></p>
</div>
<?php include __DIR__ . '/_nav.php'; ?>
<div id="error-container" class="error-message"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>

<div id="rulesList" class="d-flex flex-column gap-3">Loading…</div>
<script>
window.PAYROLL_PAGE = 'rules';
window.PAYROLL_CAN_EDIT_RULES = <?= !empty($can_edit_rules) ? 'true' : 'false' ?>;
</script>
<script src="/js/payroll.js"></script>
