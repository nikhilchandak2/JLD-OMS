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

    /** Emails of non-human service accounts that should never appear in Sales Workspace member lists. */
    private const EXCLUDED_SYSTEM_EMAILS = [
        'system@jldminerals.com',
        'system@example.com',
    ];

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

    public function mapCrmRoleToOms(string $crmRole): string
    {
        return match ($crmRole) {
            'Administrator' => 'admin',
            'Management' => 'crm',
            'Technical' => 'technical',
            default => 'sales',
        };
    }

    /**
     * Ensures an individual added or updated in CRM → Administration → Members exists in OMS `users`
     * so they can sign in immediately with Google Workspace (@jldminerals.com).
     */
    public function syncMemberToOms(array $values, ?string $actorEmail = null): void
    {
        $email = strtolower(trim((string)($values['email'] ?? '')));
        $name = trim((string)($values['name'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') {
            return;
        }
        if (in_array($email, self::EXCLUDED_SYSTEM_EMAILS, true)) {
            return;
        }

        $crmRole = trim((string)($values['role'] ?? 'Sales'));
        $omsRoleName = $this->mapCrmRoleToOms($crmRole);
        $roleRow = $this->db->fetch('SELECT id FROM roles WHERE name = ? LIMIT 1', [$omsRoleName]);
        if (!$roleRow) {
            $roleRow = $this->db->fetch('SELECT id FROM roles WHERE name = ? LIMIT 1', ['sales']);
        }
        if (!$roleRow) {
            return;
        }
        $roleId = (int)$roleRow['id'];

        $existing = $this->db->fetch('SELECT id, name, role_id, is_active FROM users WHERE LOWER(email) = ? LIMIT 1', [$email]);
        if (!$existing) {
            // Random unguessable password hash: user signs in with Google (or admin sets a password in /admin/users).
            $randomHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
            $active = array_key_exists('active', $values) ? ((bool)$values['active'] ? 1 : 0) : 1;
            $this->db->execute(
                'INSERT INTO users (email, password_hash, name, role_id, is_active) VALUES (?, ?, ?, ?, ?)',
                [$email, $randomHash, $name, $roleId, $active]
            );
            return;
        }

        // Update name and role on existing OMS user (never let an admin accidentally deactivate themselves here).
        $isSelf = $actorEmail !== null && strtolower(trim($actorEmail)) === $email;
        $updates = ['name = ?'];
        $params = [$name];
        if (!$isSelf) {
            $updates[] = 'role_id = ?';
            $params[] = $roleId;
        }
        $params[] = (int)$existing['id'];
        $this->db->execute('UPDATE users SET ' . implode(', ', $updates) . ' WHERE id = ?', $params);
    }

    public function sync(array $state): array
    {
        $byEmail = [];
        foreach ($state['users'] as $member) {
            $email = strtolower((string)($member['email'] ?? ''));
            if ($email !== '' && !in_array($email, self::EXCLUDED_SYSTEM_EMAILS, true)) {
                $byEmail[$email] = $member;
            }
        }
        $users = [];
        foreach ($this->omsUsers() as $oms) {
            $email = strtolower((string)$oms['email']);
            if (in_array($email, self::EXCLUDED_SYSTEM_EMAILS, true)) {
                continue;
            }
            $role = $this->mapRole((string)$oms['role_name']);
            if ($role === null) {
                continue;
            }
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
