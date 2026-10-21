<?php

namespace App\Support;

/**
 * Dated statutory payloads used both to seed payroll_statutory_rules and as
 * the engine fallback when the database has no row for a key.
 */
class PayrollStatutoryDefaults
{
    /**
     * @return list<array{rule_key:string,label:string,effective_from:string,effective_to:?string,payload:array<string,mixed>,notes:string}>
     */
    public static function rows(): array
    {
        return [
            [
                'rule_key' => 'pf',
                'label' => 'EPF / EPS / EDLI (pre-ceiling revision)',
                'effective_from' => '2020-01-01',
                'effective_to' => '2026-09-16',
                'payload' => [
                    'employee_rate' => 0.12,
                    'employer_rate' => 0.12,
                    'eps_rate' => 0.0833,
                    'edli_rate' => 0.005,
                    'admin_rate' => 0.005,
                    'wage_ceiling' => 15000,
                    'headcount_threshold' => 20,
                ],
                'notes' => 'EPFO wage ceiling ₹15,000 until 16 Sep 2026.',
            ],
            [
                'rule_key' => 'pf',
                'label' => 'EPF / EPS / EDLI (Code on Social Security)',
                'effective_from' => '2026-09-17',
                'effective_to' => null,
                'payload' => [
                    'employee_rate' => 0.12,
                    'employer_rate' => 0.12,
                    'eps_rate' => 0.0833,
                    'edli_rate' => 0.005,
                    'admin_rate' => 0.005,
                    'wage_ceiling' => 25000,
                    'headcount_threshold' => 20,
                ],
                'notes' => 'S.O. 5109(E): statutory wage ceiling ₹25,000 from 17 Sep 2026. Non-coal mines use EPF, not CMPF.',
            ],
            [
                'rule_key' => 'esi',
                'label' => 'ESI contributions',
                'effective_from' => '2019-07-01',
                'effective_to' => null,
                'payload' => [
                    'employee_rate' => 0.0075,
                    'employer_rate' => 0.0325,
                    'wage_ceiling' => 21000,
                    'pwd_wage_ceiling' => 25000,
                    'headcount_threshold' => 10,
                    'applies_to_mine_by_default' => false,
                ],
                'notes' => 'Factories and notified commercial units at 10+ employees. Mines off unless esi_override is set.',
            ],
            [
                'rule_key' => 'gratuity',
                'label' => 'Gratuity (Code on Social Security)',
                'effective_from' => '2025-11-21',
                'effective_to' => null,
                'payload' => [
                    'days_numerator' => 15,
                    'days_denominator' => 26,
                    'permanent_years' => 5,
                    'fixed_term_years' => 1,
                    'headcount_threshold' => 10,
                ],
                'notes' => '15/26 of Code wages per year. Fixed-term employees accrue after one year.',
            ],
            [
                'rule_key' => 'bonus',
                'label' => 'Statutory bonus (Code on Wages)',
                'effective_from' => '2025-11-21',
                'effective_to' => null,
                'payload' => [
                    'min_percent' => 8.33,
                    'max_percent' => 20,
                    'eligibility_ceiling' => 21000,
                    'calculation_ceiling' => 7000,
                ],
                'notes' => 'Bonus thresholds re-notified 25 Aug 2026, retrospective from 21 Nov 2025.',
            ],
            [
                'rule_key' => 'code_wages',
                'label' => 'Code wages 50% rule',
                'effective_from' => '2025-11-21',
                'effective_to' => null,
                'payload' => [
                    'included_share' => 0.5,
                ],
                'notes' => 'If excluded components exceed 50% of remuneration, the excess is added back to wages.',
            ],
            [
                'rule_key' => 'overtime',
                'label' => 'Overtime (OSH Code)',
                'effective_from' => '2025-11-21',
                'effective_to' => null,
                'payload' => [
                    'multiplier' => 2,
                    'hours_per_day' => 8,
                    'days_divisor' => 26,
                ],
                'notes' => '2× daily Code wages. Mine vs factory only changes the hours hint, not the multiplier.',
            ],
            [
                'rule_key' => 'professional_tax',
                'label' => 'Rajasthan professional tax',
                'effective_from' => '2000-05-09',
                'effective_to' => null,
                'payload' => [
                    'state' => 'RJ',
                    'monthly_amount' => 0,
                    'levied' => false,
                ],
                'notes' => 'Rajasthan PT Act 2000 has no live rate notification. Deduct ₹0.',
            ],
            [
                'rule_key' => 'lwf',
                'label' => 'Rajasthan labour welfare fund',
                'effective_from' => '2020-01-01',
                'effective_to' => null,
                'payload' => [
                    'state' => 'RJ',
                    'employee_amount' => 0,
                    'employer_amount' => 0,
                    'levied' => false,
                ],
                'notes' => 'Rajasthan does not operate an LWF deduction of the Maharashtra/Karnataka kind.',
            ],
            [
                'rule_key' => 'minimum_wage',
                'label' => 'Rajasthan minimum wages (monthly Basic+DA)',
                'effective_from' => '2026-01-01',
                'effective_to' => null,
                'payload' => [
                    'state' => 'RJ',
                    'mining' => 9000,
                    'factory' => 8500,
                    'commercial' => 8000,
                ],
                'notes' => 'Warning threshold only. Edit when the Rajasthan schedule is revised.',
            ],
        ];
    }

    /**
     * @return array<string, array<string,mixed>>
     */
    public static function forDate(string $asOf): array
    {
        $picked = [];
        foreach (self::rows() as $row) {
            if ($row['effective_from'] > $asOf) {
                continue;
            }
            if ($row['effective_to'] !== null && $row['effective_to'] < $asOf) {
                continue;
            }
            $picked[$row['rule_key']] = $row['payload'];
        }
        return $picked;
    }

    /**
     * Defaults for a new establishment so a saved factory/mine/office actually
     * calculates PF, ESI and gratuity instead of silently skipping them.
     *
     * @return array<string,mixed>
     */
    public static function establishmentDefaults(string $legalForm = 'company', string $type = 'commercial'): array
    {
        $type = in_array($type, ['commercial', 'factory', 'mine'], true) ? $type : 'commercial';
        $legalForm = in_array($legalForm, ['proprietorship', 'partnership', 'company'], true) ? $legalForm : 'company';
        $mine = $type === 'mine';
        return [
            'legal_form' => $legalForm,
            'establishment_type' => $type,
            'state' => 'RJ',
            'pf_registered' => 1,
            'esi_registered' => $mine ? 0 : 1,
            'gratuity_registered' => 1,
            'esi_override' => 0,
            'da_mode' => 'percent',
            'da_percent' => 0,
            'da_amount' => 0,
            'mw_industry' => $mine ? 'mining' : $type,
            'bonus_percent' => 8.33,
            'bonus_annual_only' => 0,
        ];
    }
}
