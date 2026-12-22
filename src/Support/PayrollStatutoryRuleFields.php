<?php

namespace App\Support;

/**
 * Human labels and validation for dated payroll statutory payloads.
 * Payroll screens do not show these fields; Administration uses them.
 */
class PayrollStatutoryRuleFields
{
    /**
     * @return array<string, array{title:string, fields:list<array{key:string,label:string,kind:string,suffix?:string}>}>
     */
    public static function catalog(): array
    {
        return [
            'pf' => [
                'title' => 'Provident Fund',
                'fields' => [
                    ['key' => 'employee_rate', 'label' => 'Employee rate', 'kind' => 'rate', 'suffix' => '%'],
                    ['key' => 'employer_rate', 'label' => 'Employer rate', 'kind' => 'rate', 'suffix' => '%'],
                    ['key' => 'eps_rate', 'label' => 'EPS rate', 'kind' => 'rate', 'suffix' => '%'],
                    ['key' => 'edli_rate', 'label' => 'EDLI rate', 'kind' => 'rate', 'suffix' => '%'],
                    ['key' => 'admin_rate', 'label' => 'Admin rate', 'kind' => 'rate', 'suffix' => '%'],
                    ['key' => 'wage_ceiling', 'label' => 'Wage ceiling', 'kind' => 'money', 'suffix' => '₹'],
                    ['key' => 'headcount_threshold', 'label' => 'Headcount threshold', 'kind' => 'number'],
                ],
            ],
            'esi' => [
                'title' => 'ESI',
                'fields' => [
                    ['key' => 'employee_rate', 'label' => 'Employee rate', 'kind' => 'rate', 'suffix' => '%'],
                    ['key' => 'employer_rate', 'label' => 'Employer rate', 'kind' => 'rate', 'suffix' => '%'],
                    ['key' => 'wage_ceiling', 'label' => 'Wage ceiling', 'kind' => 'money', 'suffix' => '₹'],
                    ['key' => 'pwd_wage_ceiling', 'label' => 'PwD wage ceiling', 'kind' => 'money', 'suffix' => '₹'],
                    ['key' => 'headcount_threshold', 'label' => 'Headcount threshold', 'kind' => 'number'],
                    ['key' => 'applies_to_mine_by_default', 'label' => 'ESI applies to mines by default', 'kind' => 'bool'],
                ],
            ],
            'gratuity' => [
                'title' => 'Gratuity',
                'fields' => [
                    ['key' => 'days_numerator', 'label' => 'Days paid per year', 'kind' => 'number'],
                    ['key' => 'days_denominator', 'label' => 'Wage day divisor', 'kind' => 'number'],
                    ['key' => 'permanent_years', 'label' => 'Permanent eligibility (years)', 'kind' => 'number'],
                    ['key' => 'fixed_term_years', 'label' => 'Fixed-term eligibility (years)', 'kind' => 'number'],
                    ['key' => 'headcount_threshold', 'label' => 'Headcount threshold', 'kind' => 'number'],
                ],
            ],
            'bonus' => [
                'title' => 'Statutory bonus',
                'fields' => [
                    ['key' => 'min_percent', 'label' => 'Minimum percent', 'kind' => 'percent', 'suffix' => '%'],
                    ['key' => 'max_percent', 'label' => 'Maximum percent', 'kind' => 'percent', 'suffix' => '%'],
                    ['key' => 'eligibility_ceiling', 'label' => 'Eligibility ceiling', 'kind' => 'money', 'suffix' => '₹'],
                    ['key' => 'calculation_ceiling', 'label' => 'Calculation ceiling', 'kind' => 'money', 'suffix' => '₹'],
                ],
            ],
            'code_wages' => [
                'title' => 'Code wages',
                'fields' => [
                    ['key' => 'included_share', 'label' => 'Included share of remuneration', 'kind' => 'rate', 'suffix' => '%'],
                ],
            ],
            'overtime' => [
                'title' => 'Overtime',
                'fields' => [
                    ['key' => 'multiplier', 'label' => 'Multiplier', 'kind' => 'number'],
                    ['key' => 'hours_per_day', 'label' => 'Hours per day', 'kind' => 'number'],
                    ['key' => 'days_divisor', 'label' => 'Days divisor', 'kind' => 'number'],
                ],
            ],
            'professional_tax' => [
                'title' => 'Professional tax',
                'fields' => [
                    ['key' => 'state', 'label' => 'State', 'kind' => 'text'],
                    ['key' => 'monthly_amount', 'label' => 'Monthly amount', 'kind' => 'money', 'suffix' => '₹'],
                    ['key' => 'levied', 'label' => 'Levied', 'kind' => 'bool'],
                ],
            ],
            'lwf' => [
                'title' => 'Labour Welfare Fund',
                'fields' => [
                    ['key' => 'state', 'label' => 'State', 'kind' => 'text'],
                    ['key' => 'employee_amount', 'label' => 'Employee amount', 'kind' => 'money', 'suffix' => '₹'],
                    ['key' => 'employer_amount', 'label' => 'Employer amount', 'kind' => 'money', 'suffix' => '₹'],
                    ['key' => 'levied', 'label' => 'Levied', 'kind' => 'bool'],
                ],
            ],
            'minimum_wage' => [
                'title' => 'Rajasthan minimum wage',
                'fields' => [
                    ['key' => 'state', 'label' => 'State', 'kind' => 'text'],
                    ['key' => 'mining', 'label' => 'Mining / quarrying floor', 'kind' => 'money', 'suffix' => '₹'],
                    ['key' => 'factory', 'label' => 'Factory floor', 'kind' => 'money', 'suffix' => '₹'],
                    ['key' => 'commercial', 'label' => 'Commercial floor', 'kind' => 'money', 'suffix' => '₹'],
                ],
            ],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::catalog());
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public static function normalize(string $ruleKey, array $payload): array
    {
        $catalog = self::catalog();
        if (!isset($catalog[$ruleKey])) {
            throw new \InvalidArgumentException('Unknown statutory rule.');
        }
        $out = [];
        foreach ($catalog[$ruleKey]['fields'] as $field) {
            $key = $field['key'];
            if (!array_key_exists($key, $payload)) {
                throw new \InvalidArgumentException($field['label'] . ' is required.');
            }
            $out[$key] = self::normalizeValue($field, $payload[$key]);
        }
        return $out;
    }

    public static function assertDate(string $value, string $label): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new \InvalidArgumentException($label . ' must be YYYY-MM-DD.');
        }
        return $value;
    }

    /**
     * @param array{key:string,label:string,kind:string} $field
     */
    private static function normalizeValue(array $field, mixed $value): mixed
    {
        $kind = $field['kind'];
        $label = $field['label'];
        if ($kind === 'bool') {
            return $value === true || $value === 1 || $value === '1' || $value === 'true';
        }
        if ($kind === 'text') {
            $text = strtoupper(trim((string)$value));
            if ($text === '') {
                throw new \InvalidArgumentException($label . ' is required.');
            }
            return $text;
        }
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException($label . ' must be a number.');
        }
        $number = (float)$value;
        if ($number < 0) {
            throw new \InvalidArgumentException($label . ' cannot be negative.');
        }
        if ($kind === 'rate' && $number > 1) {
            throw new \InvalidArgumentException($label . ' must be stored as a fraction, for example 0.12 for 12%.');
        }
        if ($kind === 'percent' && $number > 100) {
            throw new \InvalidArgumentException($label . ' cannot exceed 100.');
        }
        if ($kind === 'number' && $number <= 0 && in_array($field['key'], ['days_denominator', 'hours_per_day', 'days_divisor', 'multiplier'], true)) {
            throw new \InvalidArgumentException($label . ' must be greater than zero.');
        }
        if ($kind === 'number' && floor($number) === $number) {
            return (int)$number;
        }
        return $kind === 'money' || $kind === 'rate' || $kind === 'percent' || $kind === 'number'
            ? $number
            : $number;
    }
}
