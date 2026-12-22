<?php
// The sidebar and local tabs must reflect the same WebController page permissions.
$reportsRole = $user['role'] ?? '';
$reportsLinks = [];
if (in_array($reportsRole, ['admin', 'view'], true)) {
    $reportsLinks['/reports'] = 'Party-wise report';
}
if (in_array($reportsRole, ['admin', 'view', 'order_processing', 'dispatch', 'entry'], true)) {
    $reportsLinks['/reports/daily-dispatch'] = 'Daily dispatch report';
}
if (in_array($reportsRole, ['admin', 'entry', 'view'], true)) {
    $reportsLinks += [
        '/orders/analytics' => 'Orders & dispatches',
        '/analytics/pending' => 'Pending orders',
        '/analytics/parties' => 'Party activity',
    ];
}
return $reportsLinks;
