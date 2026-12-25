<?php
// Sales workspace from the zip CRM. Forecast vs actual stays for dispatch planning.
$crmRole = $user['role'] ?? '';
$crmLinks = [];
if (in_array($crmRole, ['admin', 'crm', 'entry', 'sales', 'marketing', 'technical'], true)) {
    $crmLinks['/crm'] = 'Sales workspace';
    $crmLinks['/crm-app'] = 'Android app';
}
if ($crmRole === 'technical') {
    $crmLinks['/visit-requests'] = 'Visit requests';
} elseif ($crmRole === 'dispatch') {
    $crmLinks['/crm/forecasts/actuals'] = 'Forecast vs actual';
} else {
    if (in_array($crmRole, ['admin', 'crm', 'sales', 'entry'], true)) {
        $crmLinks['/crm/forecasts/actuals'] = 'Forecast vs actual';
    }
    if (in_array($crmRole, ['admin', 'technical', 'marketing', 'crm'], true)) {
        $crmLinks['/visit-requests'] = 'Visit requests';
    }
}
$accountsSection = in_array($crmRole, ['admin', 'accounts'], true);
if (!$accountsSection && (new \App\Services\DataFeedPolicy())->can($crmRole, \App\Services\DataFeedPolicy::VIEW)) {
    $crmLinks['/data-feeds'] = 'Data feeds';
}
return $crmLinks;
