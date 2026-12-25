<?php

namespace App\Services;

use App\Core\Database;

class CrmWorkspaceIdentity
{
    private Database $db;

    public function __construct()
    {
        $this->db = new Database();
    }

    public function canOpenCrm(?string $role): bool
    {
        return in_array($role, ['admin', 'crm', 'entry', 'sales', 'marketing', 'technical'], true);
    }

    public function homeForRole(?string $role): string
    {
        return match ($role) {
            'admin' => '/dashboard',
            'accounts' => '/admin/outstanding',
            'dispatch' => '/dispatch',
            'operator' => '/vehicles',
            default => '/orders',
        };
    }

    /** @return list<array<string,mixed>> */
    public function omsUsers(): array
    {
        return $this->db->fetchAll(
            'SELECT u.id, u.email, u.name, u.is_active, r.name AS role_name
             FROM users u
             JOIN roles r ON r.id = u.role_id
             ORDER BY u.id'
        );
    }

    public function mapRole(string $omsRole): ?string
    {
        return match ($omsRole) {
            'admin' => 'Administrator',
            'crm' => 'Management',
            'sales', 'entry', 'marketing' => 'Sales',
            'technical' => 'Technical',
            default => null,
        };
    }

    public function sync(array $state): array
    {
        $byEmail = [];
        foreach ($state['users'] as $member) {
            $email = strtolower((string)($member['email'] ?? ''));
            if ($email !== '') {
                $byEmail[$email] = $member;
            }
        }
        $users = [];
        foreach ($this->omsUsers() as $oms) {
            $role = $this->mapRole((string)$oms['role_name']);
            if ($role === null) {
                continue;
            }
            $email = strtolower((string)$oms['email']);
            $existing = $byEmail[$email] ?? null;
            $users[] = [
                'id' => $existing['id'] ?? ('oms-' . $oms['id']),
                'email' => $email,
                'name' => (string)$oms['name'],
                'role' => $existing['role'] ?? $role,
                'active' => !empty($oms['is_active']) && (($existing['active'] ?? true) !== false),
                'area' => $existing['area'] ?? ($role === 'Administrator' || $role === 'Management' ? '' : 'Gujarat'),
                'manager' => $existing['manager'] ?? '',
                'phone' => $existing['phone'] ?? '',
                'omsUserId' => (int)$oms['id'],
            ];
            unset($byEmail[$email]);
        }
        foreach ($byEmail as $leftover) {
            $users[] = $leftover;
        }
        $state['users'] = $users;
        if (empty($state['settings']['areas'])) {
            $state['settings']['areas'] = ['Gujarat', 'North India', 'Bangladesh', 'Saudi Arabia'];
        }
        return $state;
    }

    public function memberForSession(array $state, array $omsUser): ?array
    {
        $email = strtolower((string)($omsUser['email'] ?? ''));
        foreach ($state['users'] as $member) {
            if (!empty($member['active']) && strtolower((string)($member['email'] ?? '')) === $email) {
                return $member;
            }
        }
        return null;
    }

    public function attachOrderFeed(array $state): array
    {
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
        $rows = $this->db->fetchAll(
            'SELECT LOWER(TRIM(p.name)) AS party_name, MAX(o.order_date) AS last_order
             FROM orders o
             JOIN parties p ON p.id = o.party_id
             GROUP BY LOWER(TRIM(p.name))'
        );
        $byName = [];
        foreach ($rows as $row) {
            $byName[$row['party_name']] = $row['last_order'];
        }
        $accounts = [];
        foreach ($state['records'] as $record) {
            if (($record['kind'] ?? '') !== 'customer') {
                continue;
            }
            $key = strtolower(trim((string)($record['title'] ?? '')));
            $accounts[$record['id']] = [
                'matched' => isset($byName[$key]),
                'lastOrder' => $byName[$key] ?? null,
            ];
        }
        $state['orderFeed'] = [
            'complete' => true,
            'verifiedAt' => gmdate('c'),
            'validThrough' => $today,
            'accounts' => $accounts,
        ];
        return $state;
    }
}
