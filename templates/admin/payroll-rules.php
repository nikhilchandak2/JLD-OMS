<?php include __DIR__ . '/../partials/admin-nav.php'; ?>
<div class="page-header">
    <h1 class="page-title"><i class="bi bi-sliders me-2"></i>Payroll rules</h1>
    <p class="page-subtitle mb-0">Dated PF, ESI, gratuity, bonus and wage rules used by every company. Change a rate only when a government notification changes it. A locked payroll month keeps the amounts already calculated.</p>
</div>
<div id="error-container" class="error-message"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>

<div class="alert alert-light border">
    To apply a new rate from a date, open that rule and choose <strong>Add new dated version</strong>. The previous open version is closed the day before.
</div>

<div id="payrollRulesAdmin">Loading…</div>
<script src="/js/payroll-rules-admin.js"></script>
