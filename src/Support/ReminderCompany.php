<?php

namespace App\Support;

/**
 * BusyPayBot reminder jobs use script keys, not OMS company ids.
 * J L daga Mines has no reminder bot.
 */
class ReminderCompany
{
    public const KEYS = ['jld_minerals', 'jaichand'];

    /** @return list<array{id:string,label:string}> */
    public static function choices(): array
    {
        return [
            ['id' => 'jld_minerals', 'label' => 'JLD Minerals Private Limited'],
            ['id' => 'jaichand', 'label' => 'Jaichand Lal Daga'],
        ];
    }

    public static function isValid(string $company): bool
    {
        return in_array($company, self::KEYS, true);
    }

    /** @param array{id?:int,name?:string,code?:string}|null $company */
    public static function fromCompany(?array $company): ?string
    {
        if (!$company) {
            return null;
        }

        $code = strtoupper((string)($company['code'] ?? ''));
        $name = strtoupper((string)($company['name'] ?? ''));
        if (str_contains($code, 'JAICHAND') || str_contains($name, 'JAICHAND')) {
            return 'jaichand';
        }
        if (str_contains($code, 'JLD_MINERALS') || str_contains($name, 'JLD MINERALS')) {
            return 'jld_minerals';
        }

        return null;
    }

    public static function fromActiveCompany(): ?string
    {
        return self::fromCompany(CompanyContext::getActiveCompany());
    }
}
