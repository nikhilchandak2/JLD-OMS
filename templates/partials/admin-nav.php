<?php
$adminLinks = require __DIR__ . '/admin-links.php';
$adminPath = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/') ?: '/';
$adminCurrent = match (true) {
    str_starts_with($adminPath, '/admin/parties') => '/admin/parties',
    str_starts_with($adminPath, '/admin/products') => '/admin/products',
    str_starts_with($adminPath, '/admin/payroll-rules') => '/admin/payroll-rules',
    default => $adminPath,
};
?>
<?php if (count($adminLinks) > 1): ?>
<nav class="dispatch-tabs admin-tabs" aria-label="Administration pages">
    <?php foreach ($adminLinks as $path => $label): ?>
        <a href="<?= $path ?>" <?= $adminCurrent === $path ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
