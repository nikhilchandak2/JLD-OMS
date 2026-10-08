<?php

namespace App\Services;

use App\Repositories\PayrollEmployeeRepository;
use App\Repositories\PayrollEstablishmentRepository;
use App\Repositories\PayrollRunRepository;
use App\Repositories\PayrollSalaryStructureRepository;
use App\Repositories\PayrollStatutoryRuleRepository;
use App\Support\CompanyContext;

class PayrollService
{
    private PayrollPolicy $policy;
    private PayrollEstablishmentRepository $establishments;
    private PayrollEmployeeRepository $employees;
    private PayrollSalaryStructureRepository $salaries;
    private PayrollStatutoryRuleRepository $rules;
    private PayrollRunRepository $runs;

    public function __construct()
    {
        $this->policy = new PayrollPolicy();
        $this->establishments = new PayrollEstablishmentRepository();
        $this->employees = new PayrollEmployeeRepository();
        $this->salaries = new PayrollSalaryStructureRepository();
        $this->rules = new PayrollStatutoryRuleRepository();
        $this->runs = new PayrollRunRepository();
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
        $est = $this->establishments->findByCompanyId($companyId);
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
            'can_edit_rules' => $this->policy->can($actor['role'] ?? null, PayrollPolicy::EDIT_RULES),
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
        if (!$row) {
            $row = $this->establishments->upsertForCompany($companyId, [
                'legal_form' => 'company',
                'establishment_type' => 'commercial',
                'state' => 'RJ',
            ]);
        }
        return $row;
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
        return $this->employees->listByCompany($companyId, false);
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
        $row['salary_structures'] = $this->salaries->listForEmployee($id);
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
        try {
            $employee = $this->employees->create($payload);
        } catch (\PDOException $e) {
            if (stripos($e->getMessage(), 'Duplicate') !== false) {
                throw new PayrollException('That employee code is already in use for this company.');
            }
            throw $e;
        }
        if (!empty($data['salary']) && is_array($data['salary'])) {
            $this->salaries->upsert((int)$employee['id'], $data['salary']);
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
            $this->salaries->upsert($id, $data['salary']);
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
        $this->salaries->upsert($employeeId, $data);
        return $this->getEmployee($employeeId, $actor);
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return list<array<string,mixed>>
     */
    public function listRules(array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::VIEW);
        return $this->rules->listAll();
    }

    /**
     * @param array<string,mixed> $data
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function updateRule(int $id, array $data, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT_RULES);
        try {
            $row = $this->rules->update($id, $data);
        } catch (\InvalidArgumentException $e) {
            throw new PayrollException($e->getMessage());
        }
        if (!$row) {
            throw new PayrollException('Rule not found.');
        }
        return $row;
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

    private function requireCompany(?int $companyId): int
    {
        $id = $companyId && $companyId > 0 ? $companyId : (int)(CompanyContext::getActiveCompanyId() ?? 0);
        if ($id <= 0) {
            throw new PayrollException('Select a company before using payroll.');
        }
        return $id;
    }
}
