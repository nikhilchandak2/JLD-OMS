<?php

namespace App\Services;

use App\Core\Database;
use App\Repositories\PayrollEmployeeRepository;
use App\Repositories\PayrollEstablishmentRepository;
use App\Repositories\PayrollRunRepository;
use App\Repositories\PayrollSalaryStructureRepository;
use App\Repositories\PayrollStatutoryRuleRepository;
use App\Support\CompanyContext;
use App\Support\PayrollCompanyProfile;
use App\Support\PayrollStatutoryDefaults;

class PayrollService
{
    private PayrollPolicy $policy;
    private PayrollEstablishmentRepository $establishments;
    private PayrollEmployeeRepository $employees;
    private PayrollSalaryStructureRepository $salaries;
    private PayrollStatutoryRuleRepository $rules;
    private PayrollRunRepository $runs;
    private Database $database;

    public function __construct()
    {
        $this->policy = new PayrollPolicy();
        $this->establishments = new PayrollEstablishmentRepository();
        $this->employees = new PayrollEmployeeRepository();
        $this->salaries = new PayrollSalaryStructureRepository();
        $this->rules = new PayrollStatutoryRuleRepository();
        $this->runs = new PayrollRunRepository();
        $this->database = new Database();
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function dashboard(array $actor, ?int $companyId = null): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::VIEW);
        $companyId = $this->requireCompany($companyId);
        $asOf = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
        $year = (int)substr($asOf, 0, 4);
        $month = (int)substr($asOf, 5, 2);
        $est = $this->getEstablishment($actor, $companyId);
        $headcount = $this->employees->countCovered($companyId, $asOf);
        $run = $this->runs->findByPeriod($companyId, $year, $month);
        $due = $this->dueDates($year, $month);

        return [
            'company_id' => $companyId,
            'as_of' => $asOf,
            'establishment' => $est,
            'headcount' => $headcount,
            'current_run' => $run,
            'due_dates' => $due,
        ];
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function getEstablishment(array $actor, ?int $companyId = null): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::VIEW);
        $companyId = $this->requireCompany($companyId);
        $row = $this->establishments->findByCompanyId($companyId);
        if ($row) {
            return $row;
        }
        $derived = PayrollCompanyProfile::establishmentDefaultsForCompany($companyId);
        if ($derived) {
            return $derived;
        }
        return [
            'company_id' => $companyId,
            'legal_form' => null,
            'establishment_type' => null,
            'state' => 'RJ',
            'derived' => false,
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function saveEstablishment(array $data, array $actor, ?int $companyId = null): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT);
        $companyId = $this->requireCompany($companyId);
        $legal = (string)($data['legal_form'] ?? '');
        if (!in_array($legal, ['proprietorship', 'partnership', 'company'], true)) {
            throw new PayrollException('legal_form must be proprietorship, partnership, or company.');
        }
        $type = (string)($data['establishment_type'] ?? '');
        if (!in_array($type, ['commercial', 'factory', 'mine'], true)) {
            throw new PayrollException('establishment_type must be commercial, factory, or mine.');
        }
        $daMode = (string)($data['da_mode'] ?? 'percent');
        if (!in_array($daMode, ['percent', 'fixed', 'min_wage'], true)) {
            throw new PayrollException('da_mode must be percent, fixed, or min_wage.');
        }
        if (trim((string)($data['pf_code'] ?? '')) !== '') {
            $data['pf_registered'] = true;
        }
        if (trim((string)($data['esi_code'] ?? '')) !== '') {
            $data['esi_registered'] = true;
        }
        return $this->establishments->upsertForCompany($companyId, $data);
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return list<array<string,mixed>>
     */
    public function listEmployees(array $actor, ?int $companyId = null): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::VIEW);
        $companyId = $this->requireCompany($companyId);
        $rows = $this->employees->listByCompany($companyId, false);
        $asOf = $this->currentPeriodEnd();
        $est = $this->establishments->findByCompanyId($companyId)
            ?? PayrollCompanyProfile::establishmentDefaultsForCompany($companyId);
        $engine = $this->engineForDate($asOf);
        $headcount = $this->employees->countCovered($companyId, $asOf);
        foreach ($rows as &$row) {
            $salary = $this->salaries->currentAsOf((int)$row['id'], $asOf);
            $row['current_salary'] = $salary;
            $row['statutory_preview'] = $salary
                ? $this->previewFromEngine($engine, $est, $row, $salary, $asOf, $headcount)
                : null;
        }
        unset($row);
        return $rows;
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function getEmployee(int $id, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::VIEW);
        $row = $this->employees->findById($id);
        if (!$row) {
            throw new PayrollException('Employee not found.');
        }
        $this->assertActiveCompany((int)$row['company_id']);
        $row['salary_structures'] = $this->salaries->listForEmployee($id);
        $asOf = $this->currentPeriodEnd();
        $salary = $this->salaries->currentAsOf($id, $asOf);
        $est = $this->establishments->findByCompanyId((int)$row['company_id'])
            ?? PayrollCompanyProfile::establishmentDefaultsForCompany((int)$row['company_id']);
        $headcount = $this->employees->countCovered((int)$row['company_id'], $asOf);
        $row['statutory_preview'] = $salary
            ? $this->previewFromEngine($this->engineForDate($asOf), $est, $row, $salary, $asOf, $headcount)
            : null;
        return $row;
    }

    /**
     * @param array<string,mixed> $data
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function createEmployee(array $data, array $actor, ?int $companyId = null): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT);
        $companyId = $this->requireCompany($companyId);
        $payload = $this->normaliseEmployee($data, $companyId);
        $salary = $this->requireSalary($data['salary'] ?? null);
        $this->database->beginTransaction();
        try {
            try {
                $employee = $this->employees->create($payload);
            } catch (\PDOException $e) {
                if (stripos($e->getMessage(), 'Duplicate') !== false) {
                    throw new PayrollException('That employee code is already in use for this company.');
                }
                throw $e;
            }
            $salary['effective_from'] = $salary['effective_from'] ?? $payload['join_date'];
            $this->salaries->upsert((int)$employee['id'], $salary);
            $this->database->commit();
        } catch (\Throwable $e) {
            $this->database->rollback();
            throw $e;
        }
        return $this->getEmployee((int)$employee['id'], $actor);
    }

    /**
     * @param array<string,mixed> $data
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function updateEmployee(int $id, array $data, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT);
        $existing = $this->employees->findById($id);
        if (!$existing) {
            throw new PayrollException('Employee not found.');
        }
        $this->assertActiveCompany((int)$existing['company_id']);
        $payload = $this->normaliseEmployee(array_merge($existing, $data), (int)$existing['company_id']);
        try {
            $this->employees->update($id, $payload);
        } catch (\PDOException $e) {
            if (stripos($e->getMessage(), 'Duplicate') !== false) {
                throw new PayrollException('That employee code is already in use for this company.');
            }
            throw $e;
        }
        if (!empty($data['salary']) && is_array($data['salary'])) {
            $this->salaries->upsert($id, $this->requireSalary($data['salary']));
        }
        return $this->getEmployee($id, $actor);
    }

    /**
     * @param array<string,mixed> $data
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function saveSalary(int $employeeId, array $data, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT);
        $existing = $this->employees->findById($employeeId);
        if (!$existing) {
            throw new PayrollException('Employee not found.');
        }
        $this->assertActiveCompany((int)$existing['company_id']);
        $this->salaries->upsert($employeeId, $this->requireSalary($data));
        return $this->getEmployee($employeeId, $actor);
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return list<array<string,mixed>>
     */
    public function listRules(array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT_RULES);
        return $this->rules->listAll();
    }

    /**
     * @return array<string, array{title:string, fields:list<array{key:string,label:string,kind:string,suffix?:string}>}>
     */
    public function ruleFields(array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT_RULES);
        return \App\Support\PayrollStatutoryRuleFields::catalog();
    }

    /**
     * @param array<string,mixed> $data
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function updateRule(int $id, array $data, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT_RULES);
        $existing = $this->rules->findById($id);
        if (!$existing) {
            throw new PayrollException('Rule not found.');
        }
        try {
            $payload = $this->normalizedRulePayload((string)$existing['rule_key'], $data['payload'] ?? $existing['payload']);
            $from = \App\Support\PayrollStatutoryRuleFields::assertDate(
                (string)($data['effective_from'] ?? $existing['effective_from']),
                'Effective from'
            );
            $toRaw = array_key_exists('effective_to', $data) ? $data['effective_to'] : ($existing['effective_to'] ?? null);
            $to = ($toRaw === null || $toRaw === '')
                ? null
                : \App\Support\PayrollStatutoryRuleFields::assertDate((string)$toRaw, 'Effective to');
            $this->assertRuleDates((string)$existing['rule_key'], $from, $to, $id);
            $row = $this->rules->update($id, [
                'label' => trim((string)($data['label'] ?? $existing['label'])),
                'effective_from' => $from,
                'effective_to' => $to,
                'payload' => $payload,
                'notes' => $data['notes'] ?? $existing['notes'],
            ]);
        } catch (\InvalidArgumentException $e) {
            throw new PayrollException($e->getMessage());
        }
        if (!$row) {
            throw new PayrollException('Rule not found.');
        }
        return $row;
    }

    /**
     * @param array<string,mixed> $data
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function createRule(array $data, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT_RULES);
        $this->database->beginTransaction();
        try {
            $ruleKey = (string)($data['rule_key'] ?? '');
            $payload = $this->normalizedRulePayload($ruleKey, $data['payload'] ?? []);
            $from = \App\Support\PayrollStatutoryRuleFields::assertDate((string)($data['effective_from'] ?? ''), 'Effective from');
            $toRaw = $data['effective_to'] ?? null;
            $to = ($toRaw === null || $toRaw === '')
                ? null
                : \App\Support\PayrollStatutoryRuleFields::assertDate((string)$toRaw, 'Effective to');
            $label = trim((string)($data['label'] ?? ''));
            if ($label === '') {
                $label = \App\Support\PayrollStatutoryRuleFields::catalog()[$ruleKey]['title'] ?? $ruleKey;
            }
            $this->closePreviousRule($ruleKey, $from);
            $this->assertRuleDates($ruleKey, $from, $to, null);
            $created = $this->rules->create([
                'rule_key' => $ruleKey,
                'label' => $label,
                'effective_from' => $from,
                'effective_to' => $to,
                'payload' => $payload,
                'notes' => $data['notes'] ?? null,
            ]);
            $this->database->commit();
            return $created;
        } catch (\InvalidArgumentException $e) {
            $this->database->rollback();
            throw new PayrollException($e->getMessage());
        } catch (\Throwable $e) {
            $this->database->rollback();
            throw $e;
        }
    }

    /**
     * @param mixed $payload
     * @return array<string,mixed>
     */
    private function normalizedRulePayload(string $ruleKey, mixed $payload): array
    {
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            $payload = is_array($decoded) ? $decoded : null;
        }
        if (!is_array($payload)) {
            throw new \InvalidArgumentException('Enter the rule amounts in the form fields.');
        }
        return \App\Support\PayrollStatutoryRuleFields::normalize($ruleKey, $payload);
    }

    private function assertRuleDates(string $ruleKey, string $from, ?string $to, ?int $ignoreId): void
    {
        if ($to !== null && $to < $from) {
            throw new \InvalidArgumentException('Effective to cannot be before effective from.');
        }
        foreach ($this->rules->listByKey($ruleKey) as $row) {
            if ($ignoreId !== null && (int)$row['id'] === $ignoreId) {
                continue;
            }
            $otherFrom = (string)$row['effective_from'];
            $otherTo = $row['effective_to'] !== null && $row['effective_to'] !== '' ? (string)$row['effective_to'] : null;
            $endsAfterOtherStarts = $to === null || $to >= $otherFrom;
            $otherEndsAfterThisStarts = $otherTo === null || $otherTo >= $from;
            if ($endsAfterOtherStarts && $otherEndsAfterThisStarts) {
                throw new \InvalidArgumentException('That date range overlaps another ' . $ruleKey . ' rule.');
            }
        }
    }

    private function closePreviousRule(string $ruleKey, string $from): void
    {
        $previousEnd = (new \DateTimeImmutable($from))->modify('-1 day')->format('Y-m-d');
        foreach ($this->rules->listByKey($ruleKey) as $row) {
            $open = $row['effective_to'] === null || $row['effective_to'] === '';
            if ($open && (string)$row['effective_from'] < $from) {
                $this->rules->update((int)$row['id'], [
                    'effective_to' => $previousEnd,
                    'payload' => $row['payload'],
                ]);
            }
        }
    }

    /**
     * @return array{pf:string,esi:string}
     */
    public function dueDates(int $year, int $month): array
    {
        $next = (new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->modify('first day of next month');
        $day = $next->format('Y-m-15');
        return [
            'pf' => $day,
            'esi' => $day,
            'label' => 'PF and ESI challans are due by the 15th of the following month.',
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function normaliseEmployee(array $data, int $companyId): array
    {
        $code = trim((string)($data['employee_code'] ?? ''));
        $name = trim((string)($data['name'] ?? ''));
        $join = trim((string)($data['join_date'] ?? ''));
        if ($code === '' || $name === '' || $join === '') {
            throw new PayrollException('employee_code, name, and join_date are required.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $join)) {
            throw new PayrollException('join_date must be YYYY-MM-DD.');
        }
        $type = (string)($data['employment_type'] ?? 'permanent');
        if (!in_array($type, ['permanent', 'fixed_term', 'excluded_owner'], true)) {
            throw new PayrollException('employment_type must be permanent, fixed_term, or excluded_owner.');
        }
        $data['company_id'] = $companyId;
        $data['employee_code'] = $code;
        $data['name'] = $name;
        $data['join_date'] = $join;
        $data['employment_type'] = $type;
        return $data;
    }

    /**
     * @param mixed $salary
     * @return array<string,mixed>
     */
    private function requireSalary(mixed $salary): array
    {
        if (!is_array($salary)) {
            throw new PayrollException(
                'Enter the monthly salary you are paying this employee. DA, PF, ESI and the rest are calculated from that amount and the latest government rules.'
            );
        }
        $salary['basic'] = $this->parseMoney($salary['basic'] ?? $salary['monthly_salary'] ?? 0);
        $salary['hra'] = $this->parseMoney($salary['hra'] ?? 0);
        $salary['conveyance'] = $this->parseMoney($salary['conveyance'] ?? 0);
        $salary['retaining_allowance'] = $this->parseMoney($salary['retaining_allowance'] ?? 0);
        $salary['other_allowances'] = $this->parseMoney($salary['other_allowances'] ?? 0);
        if (array_key_exists('da', $salary) && $salary['da'] !== null && $salary['da'] !== '') {
            $salary['da'] = $this->parseMoney($salary['da']);
        } else {
            $salary['da'] = null;
        }
        if ($salary['basic'] <= 0) {
            throw new PayrollException(
                'Enter the monthly salary (Basic) you are paying. The payroll run then calculates DA, PF, ESI, gratuity and bonus from the latest government rules.'
            );
        }
        return $salary;
    }

    private function parseMoney(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (is_int($value) || is_float($value)) {
            return round((float)$value, 2);
        }
        $text = trim(str_replace([',', ' ', '₹'], '', (string)$value));
        if ($text === '' || !is_numeric($text)) {
            return 0.0;
        }
        return round((float)$text, 2);
    }

    private function currentPeriodEnd(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kolkata')))
            ->modify('last day of this month')
            ->format('Y-m-d');
    }

    private function engineForDate(string $asOf): PayrollStatutoryEngine
    {
        $dbRules = $this->rules->payloadsForDate($asOf);
        $rules = $dbRules !== [] ? $dbRules : PayrollStatutoryDefaults::forDate($asOf);
        return new PayrollStatutoryEngine($rules);
    }

    /**
     * @param array<string,mixed>|null $est
     * @param array<string,mixed> $employee
     * @param array<string,mixed> $salary
     * @return array<string,mixed>
     */
    private function previewFromEngine(
        PayrollStatutoryEngine $engine,
        ?array $est,
        array $employee,
        array $salary,
        string $asOf,
        int $headcount
    ): array {
        $establishment = $est ?? PayrollStatutoryDefaults::establishmentDefaults();
        $establishment['employee_count'] = $headcount;
        $result = $engine->calculate([
            'as_of' => $asOf,
            'establishment' => $establishment,
            'employee' => $employee,
            'salary' => [
                'basic' => $salary['basic'] ?? 0,
                'da' => $salary['da'] ?? null,
                'hra' => $salary['hra'] ?? 0,
                'conveyance' => $salary['conveyance'] ?? 0,
                'retaining_allowance' => $salary['retaining_allowance'] ?? 0,
                'other_allowances' => $salary['other_allowances'] ?? 0,
            ],
            'run' => [
                'overtime_hours' => 0,
                'lop_days' => 0,
                'calendar_days' => (int)(new \DateTimeImmutable($asOf))->format('j'),
            ],
        ]);
        return [
            'as_of' => $asOf,
            'basic' => $result['basic'],
            'da' => $result['da'],
            'gross_earnings' => $result['gross_earnings'],
            'pf_employee' => $result['pf_employee'],
            'esi_employee' => $result['esi_employee'],
            'net_pay' => $result['net_pay'],
            'code_wages' => $result['code_wages'],
            'reasons' => $result['reasons'],
        ];
    }

    private function assertActiveCompany(int $companyId): void
    {
        if ($companyId !== $this->requireCompany(null)) {
            throw new PayrollException('This payroll record belongs to another company. Switch company and try again.');
        }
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
