<?php
// Sidebar shows the daily Dispatch work. Invoice and reject lists stay on their own pages.
$dispatchRole = $user['role'] ?? '';
$dispatchLinks = [];
if (in_array($dispatchRole, ['admin', 'dispatch', 'order_processing'], true)) {
    $dispatchLinks['/dispatch'] = 'Queue';
}
if (in_array($dispatchRole, ['admin', 'dispatch', 'order_processing', 'entry'], true)) {
    $dispatchLinks['/dispatch/history'] = 'History';
}
if (in_array($dispatchRole, ['admin', 'accounts'], true)) {
    $dispatchLinks['/dispatch/handoffs'] = 'Invoice review';
}
if (in_array($dispatchRole, ['admin', 'dispatch', 'order_processing', 'entry'], true)) {
    $dispatchLinks['/dispatch/daily'] = 'Busy invoices';
}
return $dispatchLinks;
