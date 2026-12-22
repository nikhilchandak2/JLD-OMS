<?php
$fleetLinks = require __DIR__ . '/fleet-links.php';
$fleetPath = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/') ?: '/';
$fleetCurrent = match (true) {
    str_starts_with($fleetPath, '/tracking') => '/tracking',
    str_starts_with($fleetPath, '/trips') => '/trips',
    default => $fleetPath,
};
?>
<?php if (count($fleetLinks) > 1): ?>
<nav class="dispatch-tabs fleet-tabs" aria-label="Fleet pages">
    <?php foreach ($fleetLinks as $path => $label): ?>
        <a href="<?= $path ?>" <?= $fleetCurrent === $path ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
