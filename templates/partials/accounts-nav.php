<?php
$accountsLinks = require __DIR__ . '/accounts-links.php';
$accountsPath = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/') ?: '/';
$accountsCurrent = match (true) {
    str_starts_with($accountsPath, '/admin/credit-approvals') => '/admin/credit-approvals',
    str_starts_with($accountsPath, '/data-feeds') => '/data-feeds',
    default => $accountsPath,
};
?>
<?php if (count($accountsLinks) > 1): ?>
<nav class="dispatch-tabs accounts-tabs" aria-label="Accounts pages">
    <?php foreach ($accountsLinks as $path => $label): ?>
        <a href="<?= $path ?>" <?= $accountsCurrent === $path ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
