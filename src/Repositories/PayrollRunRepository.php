<?php

namespace App\Repositories;

use App\Core\Database;
use App\Support\TableSchema;

class PayrollRunRepository
{
    private Database $database;

    public function __construct()
    {
        $this->database = new Database();
    }

    /** @return list<array<string,mixed>> */
    public function listByCompany(int $companyId): array
    {
        if (!TableSchema::hasTable('payroll_runs')) {
            return [];
        }
        return $this->database->fetchAll(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM payroll_run_lines l WHERE l.run_id = r.id) AS line_count,
                    (SELECT COALESCE(SUM(l.net_pay), 0) FROM payroll_run_lines l WHERE l.run_id = r.id) AS net_total
             FROM payroll_runs r
             WHERE r.company_id = ?
             ORDER BY r.period_year DESC, r.period_month DESC',
            [$companyId]
        );
    }

    public function findById(int $id): ?array
    {
        $row = $this->database->fetch('SELECT * FROM payroll_runs WHERE id = ?', [$id]);
        return $row ?: null;
    }

    public function findByPeriod(int $companyId, int $year, int $month): ?array
    {
        $row = $this->database->fetch(
            'SELECT * FROM payroll_runs WHERE company_id = ? AND period_year = ? AND period_month = ?',
            [$companyId, $year, $month]
        );
        return $row ?: null;
    }

    public function create(int $companyId, int $year, int $month, ?string $notes = null): array
    {
        $this->database->execute(
            'INSERT INTO payroll_runs (company_id, period_year, period_month, status, notes)
             VALUES (?, ?, ?, \'draft\', ?)',
            [$companyId, $year, $month, $notes]
        );
        $created = $this->findById((int)$this->database->lastInsertId());
        return $created ?? [];
    }

    public function setStatus(int $id, string $status, ?int $userId): void
    {
        if ($status === 'processed') {
            $this->database->execute(
                'UPDATE payroll_runs SET status = ?, processed_at = NOW(), processed_by = ? WHERE id = ?',
                [$status, $userId, $id]
            );
            return;
        }
        if ($status === 'locked') {
            $this->database->execute(
                'UPDATE payroll_runs SET status = ?, locked_at = NOW(), locked_by = ? WHERE id = ?',
                [$status, $userId, $id]
            );
            return;
        }
        $this->database->execute(
            'UPDATE payroll_runs SET status = ? WHERE id = ?',
            [$status, $id]
        );
    }
}
