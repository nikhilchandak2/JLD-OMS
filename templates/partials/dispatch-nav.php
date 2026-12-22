<?php
$dispatchLinks = require __DIR__ . '/dispatch-links.php';
$dispatchPath = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
$dispatchPrimary = match (true) {
    in_array($dispatchPath, ['/dispatch/daily', '/dispatch/invoices', '/dispatch/uploads'], true) => '/dispatch/daily',
    $dispatchPath === '/dispatch/reject-transfers' => '/dispatch/history',
    default => $dispatchPath,
};
$dispatchRole = $user['role'] ?? '';
$canDispatchLists = in_array($dispatchRole, ['admin', 'dispatch', 'order_processing', 'entry'], true);
$busyPages = [
    '/dispatch/daily' => "Today's Busy",
    '/dispatch/invoices' => 'All invoices',
    '/dispatch/uploads' => 'Upload history',
];
$historyPages = [
    '/dispatch/history' => 'Past trucks',
    '/dispatch/reject-transfers' => 'Rejected trucks',
];
?>
<?php if (count($dispatchLinks) > 1): ?>
<nav class="dispatch-tabs" aria-label="Dispatch pages">
    <?php foreach ($dispatchLinks as $path => $label): ?>
        <a href="<?= $path ?>" <?= $dispatchPrimary === $path ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<?php if ($canDispatchLists && isset($busyPages[$dispatchPath])): ?>
<nav class="dispatch-tabs" aria-label="Busy invoice pages">
    <?php foreach ($busyPages as $path => $label): ?>
        <a href="<?= $path ?>" <?= $dispatchPath === $path ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php elseif ($canDispatchLists && isset($historyPages[$dispatchPath])): ?>
<nav class="dispatch-tabs" aria-label="History pages">
    <?php foreach ($historyPages as $path => $label): ?>
        <a href="<?= $path ?>" <?= $dispatchPath === $path ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
