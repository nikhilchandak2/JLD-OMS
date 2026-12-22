<?php
// The sidebar and local tabs must reflect the same WebController page permissions.
$crmRole = $user['role'] ?? '';
$crmLinks = [];
$dashboard = in_array($crmRole, ['admin', 'crm', 'entry', 'sales', 'marketing'], true);
$pipeline = in_array($crmRole, ['admin', 'crm', 'entry', 'sales', 'marketing', 'technical'], true);
if ($crmRole === 'technical') {
    $crmLinks = [
        '/crm/intake' => 'Technical intake',
        '/crm/technical-queue' => 'Technical queue',
        '/visit-requests' => 'Visit requests',
    ];
} elseif ($crmRole === 'dispatch') {
    $crmLinks = [
        '/crm/forecasts/actuals' => 'Forecast vs actual',
    ];
} else {
    if ($dashboard) {
        $crmLinks['/crm'] = 'CRM dashboard';
    }
    if ($pipeline) {
        $crmLinks += [
            '/crm/deals' => 'Deals',
            '/crm/pipeline' => 'Pipeline',
            '/crm/visits/new' => 'Log visit',
            '/crm/visits/overdue' => 'Overdue follow-ups',
            '/crm/dormancy' => 'Dormant accounts',
            '/crm/forecasts' => 'Monthly forecast',
        ];
        if (in_array($crmRole, ['admin', 'crm', 'sales', 'entry'], true)) {
            $ordered = [];
            foreach ($crmLinks as $path => $label) {
                $ordered[$path] = $label;
                if ($path === '/crm') {
                    $ordered['/crm/deals/new'] = 'New enquiry';
                }
            }
            if (!isset($ordered['/crm/deals/new'])) {
                $ordered = ['/crm/deals/new' => 'New enquiry'] + $ordered;
            }
            $crmLinks = $ordered;
        }
    }
    if (in_array($crmRole, ['admin', 'technical', 'marketing', 'crm'], true)) {
        $crmLinks['/visit-requests'] = 'Visit requests';
    }
    if ($pipeline) {
        $crmLinks['/crm/intake'] = 'Technical intake';
        $crmLinks['/crm/technical-queue'] = 'Technical queue';
    }
}
if (in_array($crmRole, ['admin', 'crm'], true)) {
    $crmLinks['/crm/escalations'] = 'Escalation inbox';
}
$accountsSection = in_array($crmRole, ['admin', 'accounts'], true);
if (!$accountsSection && (new \App\Services\DataFeedPolicy())->can($crmRole, \App\Services\DataFeedPolicy::VIEW)) {
    $crmLinks['/data-feeds'] = 'Data feeds';
}
return $crmLinks;
