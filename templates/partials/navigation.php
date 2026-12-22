<?php
// Page visibility only. Controllers and API policies still enforce access.
$role = $user['role'] ?? '';
$admin = $role === 'admin';
$accounts = $admin || $role === 'accounts';
$sectionLinks = [];
$sectionIcons = [
    'Home' => 'grid', 'Orders' => 'clipboard-check', 'Dispatch' => 'truck',
    'CRM & Sales' => 'people', 'Accounts' => 'wallet2', 'Fleet' => 'geo-alt',
    'Payroll' => 'cash-stack', 'Reports' => 'bar-chart', 'Administration' => 'gear',
    'Master data' => 'collection',
];
if ($admin) {
    $sectionLinks['Home'] = ['/dashboard' => 'Dashboard'];
}
if (in_array($role, ['admin', 'entry', 'order_processing', 'dispatch', 'sales', 'view', 'crm'], true)) {
    $sectionLinks['Orders']['/orders'] = 'All orders';
    if (in_array($role, ['admin', 'entry', 'order_processing', 'sales', 'crm'], true)) {
        $sectionLinks['Orders']['/orders/new'] = 'New order';
    }
}
$dispatchLinks = require __DIR__ . '/dispatch-links.php';
if ($dispatchLinks) {
    $sectionLinks['Dispatch'] = $dispatchLinks;
}
$crmLinks = require __DIR__ . '/crm-links.php';
if ($crmLinks) {
    $sectionLinks['CRM & Sales'] = $crmLinks;
}
if ($accounts) {
    $sectionLinks['Accounts'] = [
        '/admin/outstanding' => 'Outstanding',
        '/admin/reminders' => 'Reminders', '/admin/tds' => 'TDS',
        '/admin/bills/import' => 'Import bills (Busy)', '/export' => 'Export documents',
    ];
    if ($admin) {
        $sectionLinks['Accounts']['/admin/credit-approvals'] = 'Credit approvals';
    }
}
if ($accounts && (new \App\Services\DataFeedPolicy())->can($role, \App\Services\DataFeedPolicy::VIEW)) {
    $sectionLinks['Accounts']['/data-feeds'] = 'Data feeds';
}
$fleetLinks = require __DIR__ . '/fleet-links.php';
if ($fleetLinks) {
    $sectionLinks['Fleet'] = $fleetLinks;
}
$payrollLinks = require __DIR__ . '/payroll-links.php';
if ($payrollLinks) {
    $sectionLinks['Payroll'] = $payrollLinks;
}
$reportsLinks = require __DIR__ . '/reports-links.php';
if ($reportsLinks) {
    $sectionLinks['Reports'] = $reportsLinks;
}
$adminLinks = require __DIR__ . '/admin-links.php';
if ($adminLinks) {
    $sectionLinks[$admin ? 'Administration' : 'Master data'] = $adminLinks;
}

$reqPath = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/dashboard';
$showCompanySwitcher = preg_match('~^/(dashboard|orders|analytics|dispatch|reports|payroll|admin|data-feeds|export|crm|visit-requests)(/|$)~', $reqPath);
$menuPath = match (true) {
    preg_match('~^/crm/parties/\d+/intake$~', $reqPath) === 1 => '/crm/intake',
    preg_match('~^/crm/parties/\d+~', $reqPath) === 1 => '/crm-party',
    in_array($reqPath, ['/analytics/orders', '/analytics/dispatches'], true) => '/orders/analytics',
    in_array($reqPath, ['/dispatch/invoices', '/dispatch/uploads'], true) => '/dispatch/daily',
    $reqPath === '/dispatch/reject-transfers' => '/dispatch/history',
    default => $reqPath,
};
// Match the most specific link, e.g. /orders/new over /orders, or /payroll/runs for run details.
$currentLink = '';
$currentSection = '';
foreach ($sectionLinks as $section => $links) {
    foreach ($links as $url => $label) {
        if (strlen($url) > strlen($currentLink) && ($menuPath === $url || str_starts_with($menuPath, $url . '/'))) {
            $currentLink = $url;
            $currentSection = $section;
        }
    }
}
if ($currentSection === '' && (str_starts_with($reqPath, '/crm') || str_starts_with($reqPath, '/visit-requests'))) {
    $currentSection = 'CRM & Sales';
}
?>
<?php if (!$isFuelApp): ?>
<a class="visually-hidden-focusable oms-skip" href="#omsMain">Skip to content</a>
<aside class="offcanvas-xl offcanvas-start oms-sidebar" id="appMainNav" tabindex="-1" aria-label="Main navigation">
    <div class="oms-brand">
        <span class="oms-mark">JLD</span>
        <span>JLD Minerals<small>Operations</small></span>
        <button type="button" class="btn-close d-xl-none ms-auto" data-bs-dismiss="offcanvas"
                data-bs-target="#appMainNav" aria-label="Close navigation"></button>
    </div>
    <nav class="oms-menu" aria-label="Workspace">
        <?php foreach ($sectionLinks as $section => $links): ?>
            <?php if (count($links) === 1): ?>
                <a href="<?= array_key_first($links) ?>" <?= $currentSection === $section ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-<?= $sectionIcons[$section] ?>" aria-hidden="true"></i><?= htmlspecialchars(reset($links)) ?>
                </a>
            <?php else: ?>
                <details <?= $currentSection === $section ? 'open' : '' ?>>
                    <summary>
                        <i class="bi bi-<?= $sectionIcons[$section] ?>" aria-hidden="true"></i><?= htmlspecialchars($section) ?>
                        <i class="bi bi-chevron-down ms-auto" aria-hidden="true"></i>
                    </summary>
                    <?php foreach ($links as $url => $label): ?>
                        <a href="<?= $url ?>" <?= $url === $currentLink ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
                    <?php endforeach; ?>
                </details>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
</aside>
<?php endif; ?>
<header class="app-topbar">
    <?php if (!$isFuelApp): ?>
        <button type="button" class="oms-toggle d-xl-none" data-bs-toggle="offcanvas" data-bs-target="#appMainNav"
                aria-controls="appMainNav" aria-label="Open navigation"><i class="bi bi-list" aria-hidden="true"></i></button>
        <button type="button" class="oms-toggle d-none d-xl-inline-flex" id="omsToggle" aria-controls="appMainNav"
                aria-expanded="true" aria-label="Toggle sidebar"><i class="bi bi-layout-sidebar" aria-hidden="true"></i></button>
        <span class="oms-section"><?= htmlspecialchars($currentSection === 'Home' ? 'Overview' : ($currentSection ?: 'JLD Minerals')) ?></span>
    <?php endif; ?>
    <div class="app-topbar-actions ms-auto">
        <?php if (!empty($companies_list) && $showCompanySwitcher): ?>
        <div class="dropdown">
            <button class="oms-company dropdown-toggle" type="button" data-bs-toggle="dropdown" id="companySwitcherBtn"
                    aria-expanded="false" title="Switch company">
                <i class="bi bi-building" aria-hidden="true"></i>
                <span class="text-truncate"><?= htmlspecialchars($active_company['name'] ?? 'Select company') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end" id="companySwitcherMenu">
                <?php foreach ($companies_list as $co): ?>
                <?php $selected = (int)($active_company['id'] ?? 0) === (int)$co['id']; ?>
                <li>
                    <button class="dropdown-item company-switch-item <?= $selected ? 'active' : '' ?>"
                            type="button" data-company-id="<?= (int)$co['id'] ?>"
                            <?= $selected ? 'aria-current="true" disabled' : 'onclick="switchCompany(' . (int)$co['id'] . ')"' ?>>
                        <?= htmlspecialchars($co['name'] ?? '') ?>
                        <?php if ($selected): ?><i class="bi bi-check-lg float-end"></i><?php endif; ?>
                    </button>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        <div class="dropdown">
            <button type="button" class="oms-user dropdown-toggle" data-bs-toggle="dropdown" id="headerUserMenu"
                    aria-label="User menu" aria-expanded="false">
                <i class="bi bi-person-circle" aria-hidden="true"></i>
                <span class="d-none d-md-inline text-truncate"><?= htmlspecialchars($user['name'] ?? '') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><span class="dropdown-item-text"><?= htmlspecialchars($user['name'] ?? '') ?></span></li>
                <li><span class="dropdown-item-text small text-muted"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $role))) ?></span></li>
                <li><hr class="dropdown-divider"></li>
                <li><button type="button" class="dropdown-item" onclick="logout()"><i class="bi bi-box-arrow-right me-1"></i> Log out</button></li>
            </ul>
        </div>
    </div>
</header>
