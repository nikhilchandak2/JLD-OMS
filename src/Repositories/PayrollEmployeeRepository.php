<?php

namespace App\Repositories;

use App\Core\Database;
use App\Support\TableSchema;

class PayrollEmployeeRepository
{
    private Database $database;

    public function __construct()
    {
        $this->database = new Database();
    }

    /** @return list<array<string,mixed>> */
    public function listByCompany(int $companyId, bool $activeOnly = false): array
    {
        if (!TableSchema::hasTable('payroll_employees')) {
            return [];
        }
        $sql = 'SELECT * FROM payroll_employees WHERE company_id = ?';
        $params = [$companyId];
        if ($activeOnly) {
            $sql .= " AND status = 'active'";
        }
        $sql .= ' ORDER BY name ASC';
        return $this->database->fetchAll($sql, $params);
    }

    public function countCovered(int $companyId, string $asOf): int
    {
        if (!TableSchema::hasTable('payroll_employees')) {
            return 0;
        }
        $row = $this->database->fetch(
            "SELECT COUNT(*) AS c FROM payroll_employees
             WHERE company_id = ?
               AND employment_type <> 'excluded_owner'
               AND status = 'active'
               AND DATE(join_date) <= ?
               AND (exit_date IS NULL OR DATE(exit_date) >= ?)",
            [$companyId, $asOf, $asOf]
        );
        return (int)($row['c'] ?? 0);
    }

    /** @return list<array<string,mixed>> */
    public function activeForPeriod(int $companyId, string $periodStart, string $periodEnd): array
    {
        return $this->database->fetchAll(
            "SELECT * FROM payroll_employees
             WHERE company_id = ?
               AND status = 'active'
               AND employment_type <> 'excluded_owner'
               AND DATE(join_date) <= ?
               AND (exit_date IS NULL OR DATE(exit_date) >= ?)
             ORDER BY name ASC",
            [$companyId, $periodEnd, $periodStart]
        );
    }

    public function findById(int $id): ?array
    {
        $row = $this->database->fetch('SELECT * FROM payroll_employees WHERE id = ?', [$id]);
        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): array
    {
        $this->database->execute(
            'INSERT INTO payroll_employees (
                company_id, employee_code, name, designation, uan, esic_no, pan,
                join_date, exit_date, employment_type, is_disabled, pf_on_actuals, pf_exempt,
                bank_account, ifsc, status
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int)$data['company_id'],
                (string)$data['employee_code'],
                (string)$data['name'],
                $this->nullableString($data['designation'] ?? null),
                $this->nullableString($data['uan'] ?? null),
                $this->nullableString($data['esic_no'] ?? null),
                $this->nullableString($data['pan'] ?? null),
                (string)$data['join_date'],
                $this->nullableString($data['exit_date'] ?? null),
                (string)($data['employment_type'] ?? 'permanent'),
                !empty($data['is_disabled']) ? 1 : 0,
                !empty($data['pf_on_actuals']) ? 1 : 0,
                !empty($data['pf_exempt']) ? 1 : 0,
                $this->nullableString($data['bank_account'] ?? null),
                $this->nullableString($data['ifsc'] ?? null),
                (string)($data['status'] ?? 'active'),
            ]
        );
        $created = $this->findById((int)$this->database->lastInsertId());
        return $created ?? [];
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, array $data): ?array
    {
        $existing = $this->findById($id);
        if (!$existing) {
            return null;
        }
        $this->database->execute(
            'UPDATE payroll_employees SET
                employee_code = ?, name = ?, designation = ?, uan = ?, esic_no = ?, pan = ?,
                join_date = ?, exit_date = ?, employment_type = ?, is_disabled = ?,
                pf_on_actuals = ?, pf_exempt = ?, bank_account = ?, ifsc = ?, status = ?
             WHERE id = ?',
            [
                (string)($data['employee_code'] ?? $existing['employee_code']),
                (string)($data['name'] ?? $existing['name']),
                $this->nullableString($data['designation'] ?? $existing['designation']),
                $this->nullableString($data['uan'] ?? $existing['uan']),
                $this->nullableString($data['esic_no'] ?? $existing['esic_no']),
                $this->nullableString($data['pan'] ?? $existing['pan']),
                (string)($data['join_date'] ?? $existing['join_date']),
                $this->nullableString($data['exit_date'] ?? $existing['exit_date'] ?? null),
                (string)($data['employment_type'] ?? $existing['employment_type']),
                array_key_exists('is_disabled', $data) ? (!empty($data['is_disabled']) ? 1 : 0) : (int)$existing['is_disabled'],
                array_key_exists('pf_on_actuals', $data) ? (!empty($data['pf_on_actuals']) ? 1 : 0) : (int)$existing['pf_on_actuals'],
                array_key_exists('pf_exempt', $data) ? (!empty($data['pf_exempt']) ? 1 : 0) : (int)$existing['pf_exempt'],
                $this->nullableString($data['bank_account'] ?? $existing['bank_account']),
                $this->nullableString($data['ifsc'] ?? $existing['ifsc']),
                (string)($data['status'] ?? $existing['status']),
                $id,
            ]
        );
        return $this->findById($id);
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string)$value);
        return $text === '' ? null : $text;
    }
}
