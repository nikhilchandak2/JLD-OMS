<?php

namespace App\Repositories;

use App\Core\Database;

class PayrollRunLineRepository
{
    private Database $database;

    public function __construct()
    {
        $this->database = new Database();
    }

    /** @return list<array<string,mixed>> */
    public function listForRun(int $runId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT l.*, e.name AS employee_name, e.employee_code, e.designation, e.uan, e.esic_no
             FROM payroll_run_lines l
             INNER JOIN payroll_employees e ON e.id = l.employee_id
             WHERE l.run_id = ?
             ORDER BY e.name ASC',
            [$runId]
        );
        return array_map([$this, 'decode'], $rows);
    }

    public function findForEmployee(int $runId, int $employeeId): ?array
    {
        $row = $this->database->fetch(
            'SELECT l.*, e.name AS employee_name, e.employee_code, e.designation, e.uan, e.esic_no, e.pan
             FROM payroll_run_lines l
             INNER JOIN payroll_employees e ON e.id = l.employee_id
             WHERE l.run_id = ? AND l.employee_id = ?',
            [$runId, $employeeId]
        );
        return $row ? $this->decode($row) : null;
    }

    /** @return array<int, array<string,mixed>> */
    public function inputsByEmployee(int $runId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT employee_id, overtime_hours, lop_days FROM payroll_run_lines WHERE run_id = ?',
            [$runId]
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['employee_id']] = $row;
        }
        return $map;
    }

    public function deleteForRun(int $runId): void
    {
        $this->database->execute('DELETE FROM payroll_run_lines WHERE run_id = ?', [$runId]);
    }

    /**
     * @param array<string,mixed> $line
     */
    public function insert(int $runId, int $employeeId, array $line): void
    {
        $this->database->execute(
            'INSERT INTO payroll_run_lines (
                run_id, employee_id, overtime_hours, lop_days, paid_days, calendar_days,
                basic, da, hra, conveyance, retaining_allowance, other_allowances,
                overtime_pay, bonus_paid, gross_earnings, code_wages,
                pf_employee, pf_employer, eps_employer, edli, pf_admin,
                esi_employee, esi_employer, professional_tax, lwf, other_deductions,
                net_pay, employer_cost, gratuity_accrual, bonus_accrual,
                reasons_json, breakdown_json
             ) VALUES (
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?
             )',
            [
                $runId,
                $employeeId,
                (float)($line['overtime_hours'] ?? 0),
                (float)($line['lop_days'] ?? 0),
                (float)($line['paid_days'] ?? 0),
                (int)($line['calendar_days'] ?? 30),
                (float)($line['basic'] ?? 0),
                (float)($line['da'] ?? 0),
                (float)($line['hra'] ?? 0),
                (float)($line['conveyance'] ?? 0),
                (float)($line['retaining_allowance'] ?? 0),
                (float)($line['other_allowances'] ?? 0),
                (float)($line['overtime_pay'] ?? 0),
                (float)($line['bonus_paid'] ?? 0),
                (float)($line['gross_earnings'] ?? 0),
                (float)($line['code_wages'] ?? 0),
                (float)($line['pf_employee'] ?? 0),
                (float)($line['pf_employer'] ?? 0),
                (float)($line['eps_employer'] ?? 0),
                (float)($line['edli'] ?? 0),
                (float)($line['pf_admin'] ?? 0),
                (float)($line['esi_employee'] ?? 0),
                (float)($line['esi_employer'] ?? 0),
                (float)($line['professional_tax'] ?? 0),
                (float)($line['lwf'] ?? 0),
                (float)($line['other_deductions'] ?? 0),
                (float)($line['net_pay'] ?? 0),
                (float)($line['employer_cost'] ?? 0),
                (float)($line['gratuity_accrual'] ?? 0),
                (float)($line['bonus_accrual'] ?? 0),
                json_encode($line['reasons'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($line, JSON_UNESCAPED_UNICODE),
            ]
        );
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function decode(array $row): array
    {
        foreach (['reasons_json', 'breakdown_json'] as $key) {
            if (isset($row[$key]) && is_string($row[$key])) {
                $decoded = json_decode($row[$key], true);
                $row[$key] = is_array($decoded) ? $decoded : [];
            }
        }
        return $row;
    }
}
