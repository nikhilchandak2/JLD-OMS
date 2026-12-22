<?php
// The sidebar and local tabs must reflect the same WebController page permissions.
$payrollRole = $user['role'] ?? '';
if (!in_array($payrollRole, ['admin', 'accounts'], true)) {
    return [];
}
return [
    '/payroll' => 'Payroll overview',
    '/payroll/employees' => 'Employees',
    '/payroll/attendance' => 'Attendance',
    '/payroll/runs' => 'Monthly runs',
    '/payroll/establishments' => 'Establishments',
];
