<?php

namespace App\Repositories;

use App\Core\Database;
use App\Support\TableSchema;

class PayrollAttendanceRepository
{
    private Database $database;

    public function __construct()
    {
        $this->database = new Database();
    }

    /** @return array<int,array<string,mixed>> keyed by employee_id */
    public function mapForPeriod(int $companyId, int $year, int $month): array
    {
        if (!TableSchema::hasTable('payroll_attendance')) {
            return [];
        }
        $rows = $this->database->fetchAll(
            'SELECT * FROM payroll_attendance
             WHERE company_id = ? AND period_year = ? AND period_month = ?',
            [$companyId, $year, $month]
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['employee_id']] = $row;
        }
        return $map;
    }

    public function latestUpdatedAt(int $companyId, int $year, int $month): ?string
    {
        if (!TableSchema::hasTable('payroll_attendance')) {
            return null;
        }
        $row = $this->database->fetch(
            'SELECT MAX(updated_at) AS updated_at FROM payroll_attendance
             WHERE company_id = ? AND period_year = ? AND period_month = ?',
            [$companyId, $year, $month]
        );
        $value = $row['updated_at'] ?? null;
        return $value ? (string)$value : null;
    }

    /**
     * @param array{days_present:float,overtime_hours:float} $data
     */
    public function upsert(int $companyId, int $employeeId, int $year, int $month, array $data): void
    {
        $this->database->execute(
            'INSERT INTO payroll_attendance
                (company_id, employee_id, period_year, period_month, days_present, overtime_hours)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                days_present = VALUES(days_present),
                overtime_hours = VALUES(overtime_hours),
                company_id = VALUES(company_id)',
            [
                $companyId,
                $employeeId,
                $year,
                $month,
                $data['days_present'],
                $data['overtime_hours'],
            ]
        );
    }
}
