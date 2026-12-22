<?php

namespace App\Support;

use App\Repositories\CompanyRepository;

/**
 * Known JLD legal entities already have a legal form and establishment type.
 * Payroll uses that profile so PF, ESI, gratuity and DA rules can run without
 * asking Accounts to re-enter the company identity.
 */
class PayrollCompanyProfile
{
    /**
     * @return array{legal_form:string,establishment_type:string,mw_industry:string}|null
     */
    public static function forCompanyId(int $companyId): ?array
    {
        $company = (new CompanyRepository())->findById($companyId);
        if ($company === null) {
            return null;
        }
        $code = strtoupper((string)($company->code ?? ''));
        $name = strtoupper((string)($company->name ?? ''));

        if ($code === 'JAICHAND_LAL_DAGA' || str_contains($name, 'JAICHAND')) {
            return [
                'legal_form' => 'proprietorship',
                'establishment_type' => 'commercial',
                'mw_industry' => 'commercial',
            ];
        }
        if ($code === 'JL_DAGA_MINES_MINERALS' || str_contains($name, 'MINES')) {
            return [
                'legal_form' => 'partnership',
                'establishment_type' => 'mine',
                'mw_industry' => 'mining',
            ];
        }
        if ($code === 'JLD_MINERALS_PRIVATE_LIMITED' || str_contains($name, 'JLD MINERALS')) {
            return [
                'legal_form' => 'company',
                'establishment_type' => 'factory',
                'mw_industry' => 'factory',
            ];
        }

        return null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function establishmentDefaultsForCompany(int $companyId): ?array
    {
        $profile = self::forCompanyId($companyId);
        if ($profile === null) {
            return null;
        }
        $defaults = PayrollStatutoryDefaults::establishmentDefaults(
            $profile['legal_form'],
            $profile['establishment_type']
        );
        $defaults['mw_industry'] = $profile['mw_industry'];
        $defaults['company_id'] = $companyId;
        $defaults['derived'] = true;
        return $defaults;
    }
}
