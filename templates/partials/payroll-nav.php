<?php
$payrollLinks = require __DIR__ . '/payroll-links.php';
$payrollPath = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/') ?: '/';
$payrollCurrent = match (true) {
    str_starts_with($payrollPath, '/payroll/employees') => '/payroll/employees',
    str_starts_with($payrollPath, '/payroll/attendance') => '/payroll/attendance',
    str_starts_with($payrollPath, '/payroll/runs') => '/payroll/runs',
    str_starts_with($payrollPath, '/payroll/establishments') => '/payroll/establishments',
    default => '/payroll',
};
?>
<?php if (count($payrollLinks) > 1): ?>
<nav class="dispatch-tabs payroll-tabs" aria-label="Payroll pages">
    <?php foreach ($payrollLinks as $path => $label): ?>
        <a href="<?= $path ?>" <?= $payrollCurrent === $path ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
