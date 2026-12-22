<?php
$crmLinks = require __DIR__ . '/crm-links.php';
$crmRole = $user['role'] ?? '';
$crmHome = $crmRole === 'dispatch'
    ? '/dispatch'
    : (in_array($crmRole, ['admin', 'crm', 'entry', 'sales', 'marketing'], true) ? '/crm' : '/crm/intake');
$crmPath = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/') ?: '/';
$crmCurrent = match (true) {
    str_starts_with($crmPath, '/crm/deals/new') => '/crm/deals/new',
    str_starts_with($crmPath, '/crm/deals') => '/crm/deals',
    str_starts_with($crmPath, '/crm/forecasts') => '/crm/forecasts',
    str_starts_with($crmPath, '/crm/intake') || preg_match('~^/crm/parties/\d+/intake$~', $crmPath) === 1 => '/crm/intake',
    str_starts_with($crmPath, '/data-feeds') => '/data-feeds',
    str_starts_with($crmPath, '/visit-requests') => '/visit-requests',
    default => $crmPath,
};
?>
<?php if (count($crmLinks) > 1): ?>
<nav class="dispatch-tabs crm-tabs" aria-label="CRM pages">
    <?php foreach ($crmLinks as $path => $label): ?>
        <a href="<?= $path ?>" <?= $crmCurrent === $path ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
