<?php
// The sidebar and local tabs must reflect the same WebController page permissions.
$adminRole = $user['role'] ?? '';
$adminLinks = [];
if (in_array($adminRole, ['entry', 'admin', 'accounts', 'crm', 'sales', 'marketing'], true)) {
    $adminLinks['/admin/parties'] = 'Parties';
}
if (in_array($adminRole, ['entry', 'admin', 'accounts'], true)) {
    $adminLinks['/admin/products'] = 'Products';
}
if ($adminRole === 'admin') {
    $adminLinks['/admin/users'] = 'Users';
    $adminLinks['/admin/payroll-rules'] = 'Payroll rules';
    $adminLinks['/admin/busy-integration'] = 'Busy integration';
}
return $adminLinks;
