<?php

namespace App\Services;

use App\Core\Database;
use App\Repositories\CompanyRepository;
use App\Repositories\PayrollEmployeeRepository;
use App\Repositories\PayrollEstablishmentRepository;
use App\Repositories\PayrollRunLineRepository;
use App\Repositories\PayrollRunRepository;
use App\Repositories\PayrollSalaryStructureRepository;
use App\Repositories\PayrollStatutoryRuleRepository;
use App\Support\CompanyContext;
use App\Support\PayrollCompanyProfile;
use App\Support\PayrollStatutoryDefaults;

class PayrollRunService
{
    private PayrollPolicy $policy;
    private PayrollRunRepository $runs;
    private PayrollRunLineRepository $lines;
    private PayrollEmployeeRepository $employees;
    private PayrollEstablishmentRepository $establishments;
    private PayrollSalaryStructureRepository $salaries;
    private PayrollStatutoryRuleRepository $rules;
    private PayrollAttendanceService $attendance;
    private Database $database;

    public function __construct()
    {
        $this->policy = new PayrollPolicy();
        $this->runs = new PayrollRunRepository();
        $this->lines = new PayrollRunLineRepository();
        $this->employees = new PayrollEmployeeRepository();
        $this->establishments = new PayrollEstablishmentRepository();
        $this->salaries = new PayrollSalaryStructureRepository();
        $this->rules = new PayrollStatutoryRuleRepository();
        $this->database = new Database();
        $this->attendance = new PayrollAttendanceService();
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return list<array<string,mixed>>
     */
    public function listRuns(array $actor, ?int $companyId = null): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::VIEW);
        return $this->runs->listByCompany($this->requireCompany($companyId));
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function createRun(int $year, int $month, array $actor, ?int $companyId = null, ?string $notes = null): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT);
        $companyId = $this->requireCompany($companyId);
        if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12) {
            throw new PayrollException('Provide a valid payroll year and month.');
        }
        if ($this->runs->findByPeriod($companyId, $year, $month)) {
            throw new PayrollException('A payroll run already exists for that month.');
        }
        $this->ensureEstablishment($companyId);
        $periodStart = sprintf('%04d-%02d-01', $year, $month);
        $periodEnd = (new \DateTimeImmutable($periodStart))->modify('last day of this month')->format('Y-m-d');
        $this->assertEmployeesReady($companyId, $periodStart, $periodEnd);
        $run = $this->runs->create($companyId, $year, $month, $notes);
        return $this->processRun((int)$run['id'], [], $actor);
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function getRun(int $id, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::VIEW);
        $run = $this->runs->findById($id);
        if (!$run) {
            throw new PayrollException('Payroll run not found.');
        }
        $this->assertActiveCompany((int)$run['company_id']);
        $run['lines'] = $this->lines->listForRun($id);
        $run['totals'] = $this->totals($run['lines']);
        $est = $this->establishments->findByCompanyId((int)$run['company_id']) ?? [];
        $run['overtime_hint'] = (($est['establishment_type'] ?? '') === 'mine')
            ? 'Mines: record underground/surface OT hours on Attendance. Multiplier is 2× daily Code wages.'
            : 'Factories: OT hours come from Attendance. Multiplier is 2× daily Code wages.';
        $run['attendance_stale'] = $this->attendance->changedAfter(
            isset($run['processed_at']) ? (string)$run['processed_at'] : null,
            (int)$run['company_id'],
            (int)$run['period_year'],
            (int)$run['period_month']
        );
        return $run;
    }

    /**
     * @param list<array<string,mixed>> $lineInputs
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function processRun(int $id, array $lineInputs, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT);
        $run = $this->runs->findById($id);
        if (!$run) {
            throw new PayrollException('Payroll run not found.');
        }
        $this->assertActiveCompany((int)$run['company_id']);
        if (($run['status'] ?? '') === 'locked') {
            throw new PayrollException('This run is locked and cannot be reprocessed.');
        }

        $companyId = (int)$run['company_id'];
        $year = (int)$run['period_year'];
        $month = (int)$run['period_month'];
        $periodStart = sprintf('%04d-%02d-01', $year, $month);
        $periodEnd = (new \DateTimeImmutable($periodStart))->modify('last day of this month')->format('Y-m-d');
        $calendarDays = (int)(new \DateTimeImmutable($periodEnd))->format('j');

        $est = $this->ensureEstablishment($companyId);
        $employees = $this->assertEmployeesReady($companyId, $periodStart, $periodEnd);
        $headcount = $this->employees->countCovered($companyId, $periodEnd);
        $est = $this->applyStatutoryCoverage($companyId, $est, $headcount);
        $est['employee_count'] = $headcount;
        $est['employee_count_snapshot'] = $headcount;

        $inputMap = $this->attendance->inputsForPeriod($companyId, $year, $month, $calendarDays);
        $dbRules = $this->rules->payloadsForDate($periodEnd);
        $rules = $dbRules !== [] ? $dbRules : PayrollStatutoryDefaults::forDate($periodEnd);
        $engine = new PayrollStatutoryEngine($rules);

        $this->database->beginTransaction();
        try {
            $this->lines->deleteForRun($id);
            foreach ($employees as $employee) {
                $salary = $this->salaries->currentAsOf((int)$employee['id'], $periodEnd);
                if (!$salary) {
                    throw new PayrollException(
                        'No salary structure for ' . (string)$employee['name'] . ' as of ' . $periodEnd . '.'
                    );
                }
                $inputs = $inputMap[(int)$employee['id']] ?? ['overtime_hours' => 0, 'lop_days' => 0];
                $result = $engine->calculate([
                    'as_of' => $periodEnd,
                    'establishment' => $est,
                    'employee' => $employee,
                    'salary' => [
                        'basic' => $salary['basic'],
                        'da' => $salary['da'],
                        'hra' => $salary['hra'],
                        'conveyance' => $salary['conveyance'],
                        'retaining_allowance' => $salary['retaining_allowance'],
                        'other_allowances' => $salary['other_allowances'],
                    ],
                    'run' => [
                        'overtime_hours' => (float)($inputs['overtime_hours'] ?? 0),
                        'lop_days' => (float)($inputs['lop_days'] ?? 0),
                        'calendar_days' => $calendarDays,
                    ],
                ]);
                if (!empty($result['skipped'])) {
                    continue;
                }
                $this->lines->insert($id, (int)$employee['id'], $result);
            }
            $this->runs->setStatus($id, 'processed', (int)($actor['id'] ?? 0));
            $this->establishments->updateHeadcount($companyId, $headcount);
            $this->database->commit();
        } catch (\Throwable $e) {
            $this->database->rollback();
            throw $e;
        }

        return $this->getRun($id, $actor);
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function lockRun(int $id, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT);
        $run = $this->runs->findById($id);
        if (!$run) {
            throw new PayrollException('Payroll run not found.');
        }
        $this->assertActiveCompany((int)$run['company_id']);
        if (($run['status'] ?? '') !== 'processed') {
            throw new PayrollException('Process the run before locking it.');
        }
        if ($this->attendance->changedAfter(
            isset($run['processed_at']) ? (string)$run['processed_at'] : null,
            (int)$run['company_id'],
            (int)$run['period_year'],
            (int)$run['period_month']
        )) {
            throw new PayrollException('Attendance changed after the last calculation. Recalculate, then lock.');
        }
        $this->runs->setStatus($id, 'locked', (int)($actor['id'] ?? 0));
        return $this->getRun($id, $actor);
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function getPayslip(int $runId, int $employeeId, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::VIEW);
        $run = $this->runs->findById($runId);
        if (!$run) {
            throw new PayrollException('Payroll run not found.');
        }
        $this->assertActiveCompany((int)$run['company_id']);
        $line = $this->lines->findForEmployee($runId, $employeeId);
        if (!$line) {
            throw new PayrollException('Payslip not found for that employee.');
        }
        $est = $this->establishments->findByCompanyId((int)$run['company_id']);
        return [
            'run' => $run,
            'establishment' => $est,
            'line' => $line,
        ];
    }

    /**
     * @param list<array<string,mixed>> $lineInputs
     * @return array<int, array<string,mixed>>
     */
    private function mergeInputs(int $runId, array $lineInputs): array
    {
        $map = $this->lines->inputsByEmployee($runId);
        foreach ($lineInputs as $row) {
            if (!is_array($row)) {
                continue;
            }
            $empId = (int)($row['employee_id'] ?? 0);
            if ($empId <= 0) {
                continue;
            }
            $map[$empId] = [
                'overtime_hours' => (float)($row['overtime_hours'] ?? 0),
                'lop_days' => (float)($row['lop_days'] ?? 0),
            ];
        }
        return $map;
    }

    /**
     * @param list<array<string,mixed>> $lines
     * @return array<string,float>
     */
    private function totals(array $lines): array
    {
        $keys = ['gross_earnings', 'pf_employee', 'esi_employee', 'net_pay', 'employer_cost', 'gratuity_accrual', 'bonus_accrual'];
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = 0.0;
        }
        foreach ($lines as $line) {
            foreach ($keys as $key) {
                $out[$key] += (float)($line[$key] ?? 0);
            }
        }
        foreach ($out as $k => $v) {
            $out[$k] = round($v, 2);
        }
        $out['employee_count'] = count($lines);
        return $out;
    }

    /**
     * @return array<string,mixed>
     */
    private function assertActiveCompany(int $companyId): void
    {
        $active = (int)(CompanyContext::getActiveCompanyId() ?? 0);
        if ($active <= 0) {
            throw new PayrollException('Select a company before using payroll.');
        }
        if ($companyId !== $active) {
            throw new PayrollException('This payroll record belongs to another company. Switch company and try again.');
        }
    }

    private function ensureEstablishment(int $companyId): array
    {
        $row = $this->establishments->findByCompanyId($companyId);
        if ($row) {
            return $row;
        }
        $profile = PayrollCompanyProfile::establishmentDefaultsForCompany($companyId);
        if ($profile) {
            return $this->establishments->upsertForCompany($companyId, $profile);
        }
        throw new PayrollException('Confirm this company legal form and establishment type once under Establishments.');
    }

    /**
     * @param array<string,mixed> $est
     * @return array<string,mixed>
     */
    private function applyStatutoryCoverage(int $companyId, array $est, int $headcount): array
    {
        if (trim((string)($est['pf_code'] ?? '')) !== '') {
            $est['pf_registered'] = 1;
        }
        if (trim((string)($est['esi_code'] ?? '')) !== '') {
            $est['esi_registered'] = 1;
        }
        if ($headcount >= 20) {
            $est['pf_registered'] = 1;
        }
        if ($headcount >= 10) {
            $est['gratuity_registered'] = 1;
            if (($est['establishment_type'] ?? '') !== 'mine') {
                $est['esi_registered'] = 1;
            }
        }
        $type = (string)($est['establishment_type'] ?? '');
        if ($type === 'factory' || $type === 'mine') {
            $est['pf_registered'] = 1;
            $est['gratuity_registered'] = 1;
        }
        if ($type === 'factory') {
            $est['esi_registered'] = 1;
        }
        $this->establishments->upsertForCompany($companyId, $est);
        return $this->establishments->findByCompanyId($companyId) ?? $est;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function assertEmployeesReady(int $companyId, string $periodStart, string $periodEnd): array
    {
        $employees = $this->employees->activeForPeriod($companyId, $periodStart, $periodEnd);
        if ($employees === []) {
            throw new PayrollException($this->emptyRunMessage($companyId, $periodStart, $periodEnd));
        }
        $missing = [];
        foreach ($employees as $employee) {
            $salary = $this->salaries->currentAsOf((int)$employee['id'], $periodEnd);
            $basic = (float)($salary['basic'] ?? 0);
            if (!$salary || $basic <= 0) {
                $missing[] = (string)$employee['name'];
            }
        }
        if ($missing !== []) {
            throw new PayrollException(
                'Enter the monthly salary you are paying for: ' . implode(', ', $missing)
                . '. Once salary is saved, the run calculates DA, PF, ESI, gratuity and bonus from the latest government rules.'
            );
        }
        return $employees;
    }

    private function emptyRunMessage(int $companyId, string $periodStart, string $periodEnd): string
    {
        $label = $this->companyName($companyId);
        $period = (new \DateTimeImmutable($periodStart))->format('F Y');
        $all = $this->employees->listByCompany($companyId, false);
        if ($all === []) {
            return "No employees are saved for {$label}. Add employees with the salary you pay them, then create this {$period} run again.";
        }
        $reasons = [];
        foreach ($all as $employee) {
            $name = (string)$employee['name'];
            $join = substr((string)($employee['join_date'] ?? ''), 0, 10);
            $exit = substr((string)($employee['exit_date'] ?? ''), 0, 10);
            if (($employee['status'] ?? '') !== 'active') {
                $reasons[] = "{$name} is inactive";
            } elseif (($employee['employment_type'] ?? '') === 'excluded_owner') {
                $reasons[] = "{$name} is marked excluded owner";
            } elseif ($join !== '' && $join > $periodEnd) {
                $reasons[] = "{$name} joined on {$join}, after {$period}";
            } elseif ($exit !== '' && $exit < $periodStart) {
                $reasons[] = "{$name} exited on {$exit}, before {$period}";
            }
        }
        $detail = $reasons !== [] ? ' ' . implode('. ', $reasons) . '.' : '';
        return "No employees fall in {$period} for {$label}.{$detail} Check the company switcher, join dates, and that a salary structure is saved.";
    }

    private function companyName(int $companyId): string
    {
        $company = (new CompanyRepository())->findById($companyId);
        $name = is_object($company) ? (string)($company->name ?? '') : '';
        return $name !== '' ? $name : 'this company';
    }

    private function requireCompany(?int $companyId): int
    {
        $id = $companyId && $companyId > 0 ? $companyId : (int)(CompanyContext::getActiveCompanyId() ?? 0);
        if ($id <= 0) {
            throw new PayrollException('Select a company before using payroll.');
        }
        return $id;
    }
}
