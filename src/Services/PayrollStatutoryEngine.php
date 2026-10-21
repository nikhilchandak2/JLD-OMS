<?php

namespace App\Services;

use App\Support\PayrollStatutoryDefaults;

/**
 * Pure statutory calculator for a single employee-month.
 * Date-aware PF ceiling, Code wages 50% rule, factory/mine/legal-form eligibility.
 */
class PayrollStatutoryEngine
{
    /** @var array<string, array<string,mixed>> */
    private array $rules;

    /**
     * @param array<string, array<string,mixed>> $rules
     */
    public function __construct(array $rules = [])
    {
        $this->rules = $rules;
    }

    public static function forDate(string $asOf): self
    {
        return new self(PayrollStatutoryDefaults::forDate($asOf));
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function calculate(array $input): array
    {
        $asOf = (string)($input['as_of'] ?? date('Y-m-d'));
        $rules = $this->rules !== [] ? $this->rules : PayrollStatutoryDefaults::forDate($asOf);

        $est = is_array($input['establishment'] ?? null) ? $input['establishment'] : [];
        $emp = is_array($input['employee'] ?? null) ? $input['employee'] : [];
        $salary = is_array($input['salary'] ?? null) ? $input['salary'] : [];
        $run = is_array($input['run'] ?? null) ? $input['run'] : [];

        $employmentType = (string)($emp['employment_type'] ?? 'permanent');
        $isOwner = $employmentType === 'excluded_owner';
        $reasons = [];

        if ($isOwner) {
            $reasons[] = 'Proprietors and partners are not employees. They are excluded from headcount, PF, ESI, gratuity and bonus.';
            return $this->emptyResult($reasons, true);
        }

        $calendarDays = max(1, (int)($run['calendar_days'] ?? 30));
        $lopDays = max(0.0, (float)($run['lop_days'] ?? 0));
        $paidDays = max(0.0, $calendarDays - $lopDays);
        $factor = $paidDays / $calendarDays;

        $basicFull = $this->money((float)($salary['basic'] ?? 0));
        $daResolved = $this->resolveDa($salary, $est, $rules);
        $daFull = $daResolved['amount'];
        if ($daFull > 0 && $daResolved['source'] !== 'employee') {
            $reasons[] = sprintf(
                'DA ₹%s applied from the establishment %s policy (latest government / company DA setting).',
                number_format($daFull, 2),
                $daResolved['source']
            );
        }
        $hraFull = $this->money((float)($salary['hra'] ?? 0));
        $conveyanceFull = $this->money((float)($salary['conveyance'] ?? 0));
        $retainingFull = $this->money((float)($salary['retaining_allowance'] ?? 0));
        $otherFull = $this->money((float)($salary['other_allowances'] ?? 0));

        $basic = $this->money($basicFull * $factor);
        $da = $this->money($daFull * $factor);
        $hra = $this->money($hraFull * $factor);
        $conveyance = $this->money($conveyanceFull * $factor);
        $retaining = $this->money($retainingFull * $factor);
        $other = $this->money($otherFull * $factor);

        $otHours = max(0.0, (float)($run['overtime_hours'] ?? 0));
        $codeWithoutOt = $this->codeWages($basic, $da, $retaining, $hra, $conveyance, $other, 0.0, 0.0, $rules);
        $overtimePay = $this->overtimePay($codeWithoutOt['wages'], $otHours, $rules);

        $code = $this->codeWages($basic, $da, $retaining, $hra, $conveyance, $other, $overtimePay, 0.0, $rules);
        $codeWages = $code['wages'];
        if ($code['add_back'] > 0) {
            $reasons[] = sprintf(
                'Code wages 50%% rule: ₹%s of excluded pay was added back (excluded share exceeded 50%% of remuneration).',
                number_format($code['add_back'], 2)
            );
        }

        $headcount = (int)($est['employee_count'] ?? $est['employee_count_snapshot'] ?? 0);
        $state = strtoupper((string)($est['state'] ?? 'RJ'));
        $estType = (string)($est['establishment_type'] ?? 'commercial');

        $pf = $this->pfBreakdown($codeWages, $emp, $est, $headcount, $rules, $reasons);
        $esi = $this->esiBreakdown($codeWages, $emp, $est, $headcount, $estType, $rules, $reasons);
        $gratuity = $this->gratuityBreakdown($codeWages, $emp, $est, $headcount, $asOf, $rules, $reasons);
        $bonus = $this->bonusBreakdown($codeWages, $est, $rules, $reasons);

        $pt = $this->professionalTax($state, $rules, $reasons);
        $lwf = $this->lwf($state, $rules, $reasons);

        $annualOnly = !empty($est['bonus_annual_only']);
        $bonusPaid = $annualOnly ? 0.0 : $bonus['amount'];
        $bonusAccrual = $bonus['amount'];
        if ($annualOnly && $bonusAccrual > 0) {
            $reasons[] = 'Bonus is accrued only (establishment pays annually). It is not in this month\'s net pay.';
        }

        $gross = $this->money($basic + $da + $hra + $conveyance + $retaining + $other + $overtimePay + $bonusPaid);
        $employeeDeductions = $this->money($pf['employee'] + $esi['employee'] + $pt + $lwf);
        $net = $this->money($gross - $employeeDeductions);
        $employerStat = $this->money($pf['employer'] + $pf['edli'] + $pf['admin'] + $esi['employer']);
        $employerCost = $this->money($gross + $employerStat + $gratuity['monthly'] + ($annualOnly ? $bonusAccrual : 0.0));

        $mwWarn = $this->minimumWageWarning($basicFull + $daFull, $est, $rules);
        if ($mwWarn !== null) {
            $reasons[] = $mwWarn;
        }

        return [
            'skipped' => false,
            'calendar_days' => $calendarDays,
            'lop_days' => $this->money($lopDays),
            'paid_days' => $this->money($paidDays),
            'basic' => $basic,
            'da' => $da,
            'hra' => $hra,
            'conveyance' => $conveyance,
            'retaining_allowance' => $retaining,
            'other_allowances' => $other,
            'overtime_hours' => $this->money($otHours),
            'overtime_pay' => $overtimePay,
            'bonus_paid' => $bonusPaid,
            'bonus_accrual' => $bonusAccrual,
            'gross_earnings' => $gross,
            'code_wages' => $codeWages,
            'code_wages_add_back' => $code['add_back'],
            'pf_employee' => $pf['employee'],
            'pf_employer' => $pf['employer'],
            'eps_employer' => $pf['eps'],
            'epf_employer' => $pf['epf'],
            'edli' => $pf['edli'],
            'pf_admin' => $pf['admin'],
            'esi_employee' => $esi['employee'],
            'esi_employer' => $esi['employer'],
            'professional_tax' => $pt,
            'lwf' => $lwf,
            'net_pay' => $net,
            'employer_cost' => $employerCost,
            'gratuity_accrual' => $gratuity['monthly'],
            'gratuity_eligible' => $gratuity['eligible'],
            'years_of_service' => $gratuity['years'],
            'pf_applicable' => $pf['applicable'],
            'esi_applicable' => $esi['applicable'],
            'gratuity_applicable' => $gratuity['applicable'],
            'minimum_wage_warning' => $mwWarn,
            'overtime_hint' => $estType === 'mine'
                ? 'Mines: record underground/surface OT hours separately in the hours box. Multiplier stays 2×.'
                : 'Factories: OT is 2× daily Code wages for hours entered on this run.',
            'reasons' => $reasons,
        ];
    }

    /**
     * @param array<string,mixed> $salary
     * @param array<string,mixed> $est
     * @param array<string, array<string,mixed>> $rules
     */
    /**
     * @return array{amount:float,source:string}
     */
    private function resolveDa(array $salary, array $est, array $rules): array
    {
        if (array_key_exists('da', $salary) && $salary['da'] !== null && $salary['da'] !== '') {
            return ['amount' => $this->money((float)$salary['da']), 'source' => 'employee'];
        }
        $mode = (string)($est['da_mode'] ?? 'percent');
        $basic = (float)($salary['basic'] ?? 0);
        if ($mode === 'fixed') {
            return ['amount' => $this->money((float)($est['da_amount'] ?? 0)), 'source' => 'fixed'];
        }
        if ($mode === 'min_wage') {
            $mw = $rules['minimum_wage'] ?? [];
            $industry = (string)($est['mw_industry'] ?? $est['establishment_type'] ?? 'commercial');
            if ($industry === 'mine') {
                $industry = 'mining';
            }
            return [
                'amount' => $this->money((float)($mw[$industry] ?? $mw['commercial'] ?? 0)),
                'source' => 'Rajasthan minimum-wage',
            ];
        }
        $percent = (float)($est['da_percent'] ?? 0);
        return [
            'amount' => $this->money($basic * $percent / 100),
            'source' => sprintf('%.2f%% of basic', $percent),
        ];
    }

    /**
     * @param array<string, array<string,mixed>> $rules
     * @return array{wages:float,add_back:float}
     */
    private function codeWages(
        float $basic,
        float $da,
        float $retaining,
        float $hra,
        float $conveyance,
        float $other,
        float $overtime,
        float $bonus,
        array $rules
    ): array {
        $included = $basic + $da + $retaining;
        $excluded = $hra + $conveyance + $other + $overtime + $bonus;
        $total = $included + $excluded;
        $share = (float)($rules['code_wages']['included_share'] ?? 0.5);
        $addBack = 0.0;
        if ($total > 0 && $excluded > $share * $total) {
            $addBack = $this->money($excluded - ($share * $total));
        }
        return [
            'wages' => $this->money($included + $addBack),
            'add_back' => $addBack,
        ];
    }

    /**
     * @param array<string, array<string,mixed>> $rules
     */
    private function overtimePay(float $codeWages, float $hours, array $rules): float
    {
        if ($hours <= 0 || $codeWages <= 0) {
            return 0.0;
        }
        $ot = $rules['overtime'] ?? [];
        $divisor = max(1.0, (float)($ot['days_divisor'] ?? 26));
        $hoursPerDay = max(1.0, (float)($ot['hours_per_day'] ?? 8));
        $multiplier = (float)($ot['multiplier'] ?? 2);
        $hourly = ($codeWages / $divisor) / $hoursPerDay;
        return $this->money($hourly * $multiplier * $hours);
    }

    /**
     * @param array<string,mixed> $emp
     * @param array<string,mixed> $est
     * @param array<string, array<string,mixed>> $rules
     * @param list<string> $reasons
     * @return array{applicable:bool,employee:float,employer:float,eps:float,epf:float,edli:float,admin:float}
     */
    private function pfBreakdown(float $codeWages, array $emp, array $est, int $headcount, array $rules, array &$reasons): array
    {
        $zero = ['applicable' => false, 'employee' => 0.0, 'employer' => 0.0, 'eps' => 0.0, 'epf' => 0.0, 'edli' => 0.0, 'admin' => 0.0];
        $pf = $rules['pf'] ?? [];
        $threshold = (int)($pf['headcount_threshold'] ?? 20);
        if ($this->flag($emp['pf_exempt'] ?? false)) {
            $reasons[] = 'PF skipped: employee is marked PF-exempt.';
            return $zero;
        }
        if (!$this->pfCovered($emp, $est, $headcount, $threshold)) {
            $reasons[] = "PF not applicable: establishment is below {$threshold} employees, has no PF code/UAN, and is not PF-registered.";
            return $zero;
        }

        $ceiling = (float)($pf['wage_ceiling'] ?? 25000);
        $onActuals = !empty($emp['pf_on_actuals']);
        $pfWages = $onActuals ? $codeWages : min($codeWages, $ceiling);
        $epsWages = min($codeWages, $ceiling);

        $empRate = (float)($pf['employee_rate'] ?? 0.12);
        $erRate = (float)($pf['employer_rate'] ?? 0.12);
        $epsRate = (float)($pf['eps_rate'] ?? 0.0833);
        $edliRate = (float)($pf['edli_rate'] ?? 0.005);
        $adminRate = (float)($pf['admin_rate'] ?? 0.005);

        $employee = $this->money($pfWages * $empRate);
        $eps = $this->money($epsWages * $epsRate);
        $employerTotal = $this->money($pfWages * $erRate);
        $epf = $this->money(max(0, $employerTotal - $eps));
        $edli = $this->money($epsWages * $edliRate);
        $admin = $this->money($epsWages * $adminRate);

        $reasons[] = $onActuals
            ? sprintf('PF on actuals at 12%% of Code wages ₹%s (EPS still capped at ₹%s).', number_format($codeWages, 2), number_format($ceiling, 0))
            : sprintf('PF 12%% on ₹%s (ceiling ₹%s).', number_format($pfWages, 2), number_format($ceiling, 0));

        return [
            'applicable' => true,
            'employee' => $employee,
            'employer' => $employerTotal,
            'eps' => $eps,
            'epf' => $epf,
            'edli' => $edli,
            'admin' => $admin,
        ];
    }

    /**
     * @param array<string,mixed> $emp
     * @param array<string,mixed> $est
     * @param array<string, array<string,mixed>> $rules
     * @param list<string> $reasons
     * @return array{applicable:bool,employee:float,employer:float}
     */
    private function esiBreakdown(
        float $codeWages,
        array $emp,
        array $est,
        int $headcount,
        string $estType,
        array $rules,
        array &$reasons
    ): array {
        $zero = ['applicable' => false, 'employee' => 0.0, 'employer' => 0.0];
        $esi = $rules['esi'] ?? [];
        $mineDefault = !empty($esi['applies_to_mine_by_default']);
        if ($estType === 'mine' && !$this->flag($est['esi_override'] ?? false) && !$mineDefault) {
            $reasons[] = 'ESI not applicable: mines are outside ESI unless the establishment override is on (office/HQ staff).';
            return $zero;
        }
        $threshold = (int)($esi['headcount_threshold'] ?? 10);
        if (!$this->esiCovered($emp, $est, $headcount, $estType, $threshold)) {
            $reasons[] = "ESI not applicable: establishment is below {$threshold} employees, has no ESI code/ESIC number, and is not ESI-registered.";
            return $zero;
        }

        $ceiling = !empty($emp['is_disabled'])
            ? (float)($esi['pwd_wage_ceiling'] ?? 25000)
            : (float)($esi['wage_ceiling'] ?? 21000);
        if ($codeWages > $ceiling) {
            $reasons[] = sprintf('ESI not applicable this month: Code wages ₹%s exceed the ₹%s ceiling.', number_format($codeWages, 2), number_format($ceiling, 0));
            return $zero;
        }

        $empRate = (float)($esi['employee_rate'] ?? 0.0075);
        $erRate = (float)($esi['employer_rate'] ?? 0.0325);
        $employee = $this->money($codeWages * $empRate);
        $employer = $this->money($codeWages * $erRate);
        $reasons[] = sprintf('ESI 0.75%% / 3.25%% on Code wages ₹%s (ceiling ₹%s).', number_format($codeWages, 2), number_format($ceiling, 0));

        return ['applicable' => true, 'employee' => $employee, 'employer' => $employer];
    }

    /**
     * @param array<string,mixed> $emp
     * @param array<string,mixed> $est
     * @param array<string, array<string,mixed>> $rules
     * @param list<string> $reasons
     * @return array{applicable:bool,eligible:bool,monthly:float,years:float}
     */
    private function gratuityBreakdown(
        float $codeWages,
        array $emp,
        array $est,
        int $headcount,
        string $asOf,
        array $rules,
        array &$reasons
    ): array {
        $g = $rules['gratuity'] ?? [];
        $threshold = (int)($g['headcount_threshold'] ?? 10);
        $applicable = $this->flag($est['gratuity_registered'] ?? false)
            || $headcount >= $threshold
            || in_array((string)($est['establishment_type'] ?? ''), ['factory', 'mine'], true);
        $join = (string)($emp['join_date'] ?? '');
        $years = $this->yearsOfService($join, $asOf);
        $type = (string)($emp['employment_type'] ?? 'permanent');
        $need = $type === 'fixed_term'
            ? (float)($g['fixed_term_years'] ?? 1)
            : (float)($g['permanent_years'] ?? 5);
        $eligible = $applicable && $years >= $need;
        $num = (float)($g['days_numerator'] ?? 15);
        $den = max(1.0, (float)($g['days_denominator'] ?? 26));
        $monthly = $applicable ? $this->money(($codeWages * $num / $den) / 12) : 0.0;

        if (!$applicable) {
            $reasons[] = "Gratuity not applicable: establishment is below {$threshold} employees.";
        } elseif ($eligible) {
            $reasons[] = sprintf(
                'Gratuity accruing at 15/26 of Code wages (%s, %.2f years). Monthly provision ₹%s.',
                $type === 'fixed_term' ? 'fixed-term, eligible after 1 year' : 'permanent, eligible after 5 years',
                $years,
                number_format($monthly, 2)
            );
        } else {
            $reasons[] = sprintf(
                'Gratuity provision ₹%s this month; payout eligibility at %.0f year(s) (service %.2f years).',
                number_format($monthly, 2),
                $need,
                $years
            );
        }

        return [
            'applicable' => $applicable,
            'eligible' => $eligible,
            'monthly' => $monthly,
            'years' => $years,
        ];
    }

    /**
     * @param array<string,mixed> $est
     * @param array<string, array<string,mixed>> $rules
     * @param list<string> $reasons
     * @return array{amount:float}
     */
    private function bonusBreakdown(float $codeWages, array $est, array $rules, array &$reasons): array
    {
        $b = $rules['bonus'] ?? [];
        $eligCeiling = (float)($b['eligibility_ceiling'] ?? 21000);
        if ($codeWages > $eligCeiling) {
            $reasons[] = sprintf('Bonus not payable: Code wages ₹%s exceed the ₹%s eligibility ceiling.', number_format($codeWages, 2), number_format($eligCeiling, 0));
            return ['amount' => 0.0];
        }
        $minPct = (float)($b['min_percent'] ?? 8.33);
        $maxPct = (float)($b['max_percent'] ?? 20);
        $wanted = (float)($est['bonus_percent'] ?? $minPct);
        $pct = min($maxPct, max($minPct, $wanted));
        $calcCeiling = (float)($b['calculation_ceiling'] ?? 7000);
        $base = min($codeWages, $calcCeiling);
        $amount = $this->money($base * $pct / 100);
        $reasons[] = sprintf(
            'Bonus %.2f%% on ₹%s (calculation ceiling ₹%s, capped at %.2f%%).',
            $pct,
            number_format($base, 2),
            number_format($calcCeiling, 0),
            $maxPct
        );
        return ['amount' => $amount];
    }

    /**
     * @param array<string, array<string,mixed>> $rules
     * @param list<string> $reasons
     */
    private function professionalTax(string $state, array $rules, array &$reasons): float
    {
        $pt = $rules['professional_tax'] ?? [];
        $amount = $this->money((float)($pt['monthly_amount'] ?? 0));
        if ($state === 'RJ' || empty($pt['levied'])) {
            $reasons[] = 'Rajasthan professional tax is not levied (no live rate notification). Deducted ₹0.';
            return 0.0;
        }
        return $amount;
    }

    /**
     * @param array<string, array<string,mixed>> $rules
     * @param list<string> $reasons
     */
    private function lwf(string $state, array $rules, array &$reasons): float
    {
        $lwf = $rules['lwf'] ?? [];
        if ($state === 'RJ' || empty($lwf['levied'])) {
            $reasons[] = 'Rajasthan has no Labour Welfare Fund deduction. Deducted ₹0.';
            return 0.0;
        }
        return $this->money((float)($lwf['employee_amount'] ?? 0));
    }

    /**
     * @param array<string,mixed> $est
     * @param array<string, array<string,mixed>> $rules
     */
    private function minimumWageWarning(float $basicPlusDa, array $est, array $rules): ?string
    {
        $mw = $rules['minimum_wage'] ?? [];
        $industry = (string)($est['mw_industry'] ?? $est['establishment_type'] ?? 'commercial');
        if ($industry === 'mine') {
            $industry = 'mining';
        }
        $floor = (float)($mw[$industry] ?? 0);
        if ($floor > 0 && $basicPlusDa + 0.004 < $floor) {
            return sprintf(
                'Minimum wage warning: Basic+DA ₹%s is below the Rajasthan %s schedule floor of ₹%s.',
                number_format($basicPlusDa, 2),
                $industry,
                number_format($floor, 0)
            );
        }
        return null;
    }

    private function yearsOfService(string $joinDate, string $asOf): float
    {
        if ($joinDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $joinDate)) {
            return 0.0;
        }
        try {
            $join = new \DateTimeImmutable($joinDate);
            $end = new \DateTimeImmutable($asOf);
        } catch (\Exception $e) {
            return 0.0;
        }
        if ($end < $join) {
            return 0.0;
        }
        $days = (int)$join->diff($end)->format('%a');
        return round($days / 365.25, 2);
    }

    /**
     * @param list<string> $reasons
     * @return array<string,mixed>
     */
    private function emptyResult(array $reasons, bool $skipped): array
    {
        return [
            'skipped' => $skipped,
            'calendar_days' => 0,
            'lop_days' => 0.0,
            'paid_days' => 0.0,
            'basic' => 0.0,
            'da' => 0.0,
            'hra' => 0.0,
            'conveyance' => 0.0,
            'retaining_allowance' => 0.0,
            'other_allowances' => 0.0,
            'overtime_hours' => 0.0,
            'overtime_pay' => 0.0,
            'bonus_paid' => 0.0,
            'bonus_accrual' => 0.0,
            'gross_earnings' => 0.0,
            'code_wages' => 0.0,
            'code_wages_add_back' => 0.0,
            'pf_employee' => 0.0,
            'pf_employer' => 0.0,
            'eps_employer' => 0.0,
            'epf_employer' => 0.0,
            'edli' => 0.0,
            'pf_admin' => 0.0,
            'esi_employee' => 0.0,
            'esi_employer' => 0.0,
            'professional_tax' => 0.0,
            'lwf' => 0.0,
            'net_pay' => 0.0,
            'employer_cost' => 0.0,
            'gratuity_accrual' => 0.0,
            'gratuity_eligible' => false,
            'years_of_service' => 0.0,
            'pf_applicable' => false,
            'esi_applicable' => false,
            'gratuity_applicable' => false,
            'minimum_wage_warning' => null,
            'overtime_hint' => '',
            'reasons' => $reasons,
        ];
    }

    private function pfCovered(array $emp, array $est, int $headcount, int $threshold): bool
    {
        if ($this->flag($est['pf_registered'] ?? false)) {
            return true;
        }
        if (trim((string)($est['pf_code'] ?? '')) !== '') {
            return true;
        }
        if (trim((string)($emp['uan'] ?? '')) !== '') {
            return true;
        }
        $type = (string)($est['establishment_type'] ?? '');
        if ($type === 'factory' || $type === 'mine') {
            return true;
        }
        return $headcount >= $threshold;
    }

    private function esiCovered(array $emp, array $est, int $headcount, string $estType, int $threshold): bool
    {
        if ($this->flag($est['esi_registered'] ?? false)) {
            return true;
        }
        if (trim((string)($est['esi_code'] ?? '')) !== '') {
            return true;
        }
        if (trim((string)($emp['esic_no'] ?? '')) !== '') {
            return true;
        }
        if ($estType === 'factory') {
            return true;
        }
        return $headcount >= $threshold;
    }

    private function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    private function money(float $value): float
    {
        return round($value, 2);
    }
}
