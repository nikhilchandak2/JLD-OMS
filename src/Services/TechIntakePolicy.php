<?php

namespace App\Services;

/**
 * Marketing and technical share the full intake workbook. Sales / CRM / admin
 * keep the same access so an account owner can fill a site visit on the road.
 */
class TechIntakePolicy
{
    public const VIEW = 'view_tech_intake';
    public const EDIT = 'edit_tech_intake';

    /** @var array<string,string[]> */
    private const CAPABILITIES = [
        self::VIEW => ['admin', 'crm', 'sales', 'marketing', 'technical', 'entry'],
        self::EDIT => ['admin', 'crm', 'sales', 'marketing', 'technical', 'entry'],
    ];

    public function can(?string $role, string $capability): bool
    {
        if ($role === null || $role === '') {
            return false;
        }

        return in_array($role, self::CAPABILITIES[$capability] ?? [], true);
    }

    public function assertCan(?string $role, string $capability): void
    {
        if (!$this->can($role, $capability)) {
            throw new TechIntakeAuthorizationException(
                "Role '" . ($role ?? 'none') . "' is not permitted to {$capability}."
            );
        }
    }
}
