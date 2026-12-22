<?php

namespace App\Services;

use App\Repositories\PayrollAttendanceRepository;
use App\Repositories\PayrollEmployeeRepository;
use App\Repositories\PayrollRunRepository;
use App\Support\CompanyContext;

class PayrollAttendanceService
{
    private PayrollPolicy $policy;
    private PayrollAttendanceRepository $attendance;
    private PayrollEmployeeRepository $employees;
    private PayrollRunRepository $runs;

    public function __construct()
    {
        $this->policy = new PayrollPolicy();
        $this->attendance = new PayrollAttendanceRepository();
        $this->employees = new PayrollEmployeeRepository();
        $this->runs = new PayrollRunRepository();
    }

    /**
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function sheet(array $actor, int $year, int $month, ?int $companyId = null): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::VIEW);
        $companyId = $this->requireCompany($companyId);
        [$year, $month, $periodStart, $periodEnd, $calendarDays] = $this->period($year, $month);
        $saved = $this->attendance->mapForPeriod($companyId, $year, $month);
        $run = $this->runs->findByPeriod($companyId, $year, $month);
        $locked = ($run['status'] ?? '') === 'locked';
        $rows = [];
        foreach ($this->employees->activeForPeriod($companyId, $periodStart, $periodEnd) as $employee) {
            $id = (int)$employee['id'];
            $present = isset($saved[$id]) ? (float)$saved[$id]['days_present'] : (float)$calendarDays;
            $ot = isset($saved[$id]) ? (float)$saved[$id]['overtime_hours'] : 0.0;
            $rows[] = [
                'employee_id' => $id,
                'employee_code' => $employee['employee_code'],
                'name' => $employee['name'],
                'days_present' => $present,
                'overtime_hours' => $ot,
                'lop_days' => max(0.0, round($calendarDays - $present, 2)),
                'saved' => isset($saved[$id]),
            ];
        }

        return [
            'company_id' => $companyId,
            'period_year' => $year,
            'period_month' => $month,
            'calendar_days' => $calendarDays,
            'locked' => $locked,
            'run_status' => $run['status'] ?? null,
            'employees' => $rows,
        ];
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array{id:int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function save(array $actor, int $year, int $month, array $rows, ?int $companyId = null): array
    {
        $this->policy->assertCan($actor['role'] ?? null, PayrollPolicy::EDIT);
        $companyId = $this->requireCompany($companyId);
        [$year, $month, $periodStart, $periodEnd, $calendarDays] = $this->period($year, $month);
        $run = $this->runs->findByPeriod($companyId, $year, $month);
        if (($run['status'] ?? '') === 'locked') {
            throw new PayrollException('This month is locked. Attendance cannot be changed.');
        }

        $allowed = [];
        foreach ($this->employees->activeForPeriod($companyId, $periodStart, $periodEnd) as $employee) {
            $allowed[(int)$employee['id']] = true;
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $employeeId = (int)($row['employee_id'] ?? 0);
            if ($employeeId <= 0 || empty($allowed[$employeeId])) {
                throw new PayrollException('Attendance can only be saved for employees on this company payroll.');
            }
            $present = (float)($row['days_present'] ?? $calendarDays);
            $ot = (float)($row['overtime_hours'] ?? 0);
            if ($present < 0 || $present > $calendarDays) {
                throw new PayrollException('Days present must be between 0 and ' . $calendarDays . '.');
            }
            if ($ot < 0) {
                throw new PayrollException('Overtime hours cannot be negative.');
            }
            $this->attendance->upsert($companyId, $employeeId, $year, $month, [
                'days_present' => round($present, 2),
                'overtime_hours' => round($ot, 2),
            ]);
        }

        return $this->sheet($actor, $year, $month, $companyId);
    }

    /**
     * @return array<int,array{overtime_hours:float,lop_days:float}>
     */
    public function inputsForPeriod(int $companyId, int $year, int $month, int $calendarDays): array
    {
        $saved = $this->attendance->mapForPeriod($companyId, $year, $month);
        $inputs = [];
        foreach ($saved as $employeeId => $row) {
            $present = (float)$row['days_present'];
            $inputs[(int)$employeeId] = [
                'overtime_hours' => (float)$row['overtime_hours'],
                'lop_days' => max(0.0, round($calendarDays - $present, 2)),
            ];
        }
        return $inputs;
    }

    public function changedAfter(?string $processedAt, int $companyId, int $year, int $month): bool
    {
        if ($processedAt === null || $processedAt === '') {
            return false;
        }
        $updated = $this->attendance->latestUpdatedAt($companyId, $year, $month);
        return $updated !== null && $updated > $processedAt;
    }

    /** @return array{0:int,1:int,2:string,3:string,4:int} */
    private function period(int $year, int $month): array
    {
        if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12) {
            throw new PayrollException('Provide a valid payroll year and month.');
        }
        $periodStart = sprintf('%04d-%02d-01', $year, $month);
        $end = new \DateTimeImmutable($periodStart);
        $periodEnd = $end->modify('last day of this month')->format('Y-m-d');
        return [$year, $month, $periodStart, $periodEnd, (int)$end->modify('last day of this month')->format('j')];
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
