<?php
$reportsLinks = require __DIR__ . '/reports-links.php';
$reportsPath = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/') ?: '/';
$reportsCurrent = match (true) {
    in_array($reportsPath, ['/analytics/orders', '/analytics/dispatches'], true) => '/orders/analytics',
    str_starts_with($reportsPath, '/reports/daily-dispatch') => '/reports/daily-dispatch',
    default => $reportsPath,
};
?>
<?php if (count($reportsLinks) > 1): ?>
<nav class="dispatch-tabs reports-tabs" aria-label="Report pages">
    <?php foreach ($reportsLinks as $path => $label): ?>
        <a href="<?= $path ?>" <?= $reportsCurrent === $path ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
