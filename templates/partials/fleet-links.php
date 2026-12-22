<?php
// The sidebar and local tabs must reflect the same WebController page permissions.
$fleetRole = $user['role'] ?? '';
if (!in_array($fleetRole, ['admin', 'operator'], true)) {
    return [];
}
return [
    '/vehicles' => 'Vehicles',
    '/tracking' => 'Live tracking',
    '/trips' => 'Trips',
    '/dumper-assignment' => 'Dumper assignment',
    '/geofences' => 'Geofences',
    '/fuel' => 'Fuel management',
];
