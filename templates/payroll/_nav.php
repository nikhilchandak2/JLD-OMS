<?php
$payrollPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-sm <?= $payrollPath === '/payroll' ? 'btn-primary' : 'btn-outline-primary' ?>" href="/payroll">Overview</a>
    <a class="btn btn-sm <?= strpos($payrollPath, '/payroll/employees') === 0 ? 'btn-primary' : 'btn-outline-primary' ?>" href="/payroll/employees">Employees</a>
    <a class="btn btn-sm <?= strpos($payrollPath, '/payroll/runs') === 0 ? 'btn-primary' : 'btn-outline-primary' ?>" href="/payroll/runs">Monthly runs</a>
    <a class="btn btn-sm <?= strpos($payrollPath, '/payroll/establishments') === 0 ? 'btn-primary' : 'btn-outline-primary' ?>" href="/payroll/establishments">Establishments</a>
    <a class="btn btn-sm <?= strpos($payrollPath, '/payroll/rules') === 0 ? 'btn-primary' : 'btn-outline-primary' ?>" href="/payroll/rules">Statutory rules</a>
</div>
