<?php

namespace App\Repositories;

use App\Core\Database;

class PayrollSalaryStructureRepository
{
    private Database $database;

    public function __construct()
    {
        $this->database = new Database();
    }

    /** @return list<array<string,mixed>> */
    public function listForEmployee(int $employeeId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM payroll_salary_structures WHERE employee_id = ? ORDER BY effective_from DESC',
            [$employeeId]
        );
        return array_map([$this, 'decode'], $rows);
    }

    public function currentAsOf(int $employeeId, string $asOf): ?array
    {
        $row = $this->database->fetch(
            'SELECT * FROM payroll_salary_structures
             WHERE employee_id = ? AND effective_from <= ?
             ORDER BY effective_from DESC
             LIMIT 1',
            [$employeeId, $asOf]
        );
        return $row ? $this->decode($row) : null;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function upsert(int $employeeId, array $data): array
    {
        $from = (string)($data['effective_from'] ?? date('Y-m-d'));
        $json = $data['other_allowances_json'] ?? null;
        if (is_array($json)) {
            $json = json_encode($json, JSON_UNESCAPED_UNICODE);
        }
        $existing = $this->database->fetch(
            'SELECT id FROM payroll_salary_structures WHERE employee_id = ? AND effective_from = ?',
            [$employeeId, $from]
        );
        $da = array_key_exists('da', $data) && $data['da'] !== null && $data['da'] !== ''
            ? (float)$data['da']
            : null;

        if ($existing) {
            $this->database->execute(
                'UPDATE payroll_salary_structures SET
                    basic = ?, da = ?, hra = ?, conveyance = ?, retaining_allowance = ?,
                    other_allowances = ?, other_allowances_json = ?
                 WHERE id = ?',
                [
                    (float)($data['basic'] ?? 0),
                    $da,
                    (float)($data['hra'] ?? 0),
                    (float)($data['conveyance'] ?? 0),
                    (float)($data['retaining_allowance'] ?? 0),
                    (float)($data['other_allowances'] ?? 0),
                    $json,
                    (int)$existing['id'],
                ]
            );
            $id = (int)$existing['id'];
        } else {
            $this->database->execute(
                'INSERT INTO payroll_salary_structures (
                    employee_id, effective_from, basic, da, hra, conveyance,
                    retaining_allowance, other_allowances, other_allowances_json
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $employeeId,
                    $from,
                    (float)($data['basic'] ?? 0),
                    $da,
                    (float)($data['hra'] ?? 0),
                    (float)($data['conveyance'] ?? 0),
                    (float)($data['retaining_allowance'] ?? 0),
                    (float)($data['other_allowances'] ?? 0),
                    $json,
                ]
            );
            $id = (int)$this->database->lastInsertId();
        }
        $row = $this->database->fetch('SELECT * FROM payroll_salary_structures WHERE id = ?', [$id]);
        return $row ? $this->decode($row) : [];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function decode(array $row): array
    {
        if (isset($row['other_allowances_json']) && is_string($row['other_allowances_json'])) {
            $decoded = json_decode($row['other_allowances_json'], true);
            $row['other_allowances_json'] = is_array($decoded) ? $decoded : null;
        }
        return $row;
    }
}
