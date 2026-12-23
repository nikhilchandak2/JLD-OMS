<?php
$accountsRole = $user['role'] ?? '';
$accountsLinks = [];
if (in_array($accountsRole, ['admin', 'accounts'], true)) {
    $accountsLinks['/admin/outstanding'] = 'Outstanding';
    if ($accountsRole === 'admin') {
        $accountsLinks['/admin/credit-approvals'] = 'Credit approvals';
    }
    $accountsLinks += [
        '/admin/reminders' => 'Reminders',
        '/admin/reminders/reports' => 'Delivery reports',
        '/admin/tds' => 'TDS',
        '/admin/bills/import' => 'Import bills (Busy)',
        '/export' => 'Export documents',
    ];
}
if ((new \App\Services\DataFeedPolicy())->can($accountsRole, \App\Services\DataFeedPolicy::VIEW)) {
    $accountsLinks['/data-feeds'] = 'Data feeds';
}
return $accountsLinks;
