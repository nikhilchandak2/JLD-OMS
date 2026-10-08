<?php

namespace App\Services;

class PayrollPolicy
{
    public const VIEW = 'view_payroll';
    public const EDIT = 'edit_payroll';
    public const EDIT_RULES = 'edit_payroll_rules';

    /** @var array<string,string[]> */
    private const CAPABILITIES = [
        self::VIEW => ['admin', 'accounts'],
        self::EDIT => ['admin', 'accounts'],
        self::EDIT_RULES => ['admin'],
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
            throw new PayrollAuthorizationException(
                "Role '" . ($role ?? 'none') . "' is not permitted to {$capability}."
            );
        }
    }
}
