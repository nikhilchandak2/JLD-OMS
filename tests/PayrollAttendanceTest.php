<?php

namespace Tests;

use App\Services\PayrollAttendanceService;
use App\Services\PayrollException;
use App\Services\PayrollRunService;
use App\Services\PayrollService;
use App\Support\CompanyContext;

class PayrollAttendanceTest extends DatabaseTestCase
{
    public function testRunUsesAttendanceForOvertimeAndLossOfPay(): void
    {
        $companyId = $this->createCompany();
        CompanyContext::setActiveCompanyId($companyId);
        $accounts = ['id' => 1, 'role' => 'accounts'];
        $payroll = new PayrollService();
        $payroll->saveEstablishment([
            'legal_form' => 'company',
            'establishment_type' => 'factory',
            'state' => 'RJ',
            'pf_registered' => true,
            'esi_registered' => true,
            'gratuity_registered' => true,
            'da_mode' => 'percent',
            'da_percent' => 0,
            'bonus_percent' => 8.33,
            'bonus_annual_only' => true,
        ], $accounts, $companyId);
        $employee = $payroll->createEmployee([
            'employee_code' => 'E220',
            'name' => 'Attendance Worker',
            'join_date' => '2020-01-15',
            'employment_type' => 'permanent',
            'salary' => [
                'effective_from' => '2020-01-15',
                'basic' => 18000,
                'hra' => 2000,
            ],
        ], $accounts, $companyId);

        (new PayrollAttendanceService())->save($accounts, 2026, 10, [
            [
                'employee_id' => (int)$employee['id'],
                'days_present' => 29,
                'overtime_hours' => 6,
            ],
        ], $companyId);

        $run = (new PayrollRunService())->createRun(2026, 10, $accounts, $companyId);
        $line = $run['lines'][0];
        $this->assertEquals(6.0, (float)$line['overtime_hours']);
        $this->assertEquals(2.0, (float)$line['lop_days']);
        $this->assertGreaterThan(0, (float)$line['overtime_pay']);
        $this->assertGreaterThan(0, (float)$line['pf_employee']);
    }

    public function testLockedMonthRejectsAttendanceEdits(): void
    {
        $companyId = $this->createCompany();
        CompanyContext::setActiveCompanyId($companyId);
        $accounts = ['id' => 1, 'role' => 'accounts'];
        $payroll = new PayrollService();
        $payroll->saveEstablishment([
            'legal_form' => 'company',
            'establishment_type' => 'factory',
            'state' => 'RJ',
        ], $accounts, $companyId);
        $employee = $payroll->createEmployee([
            'employee_code' => 'E221',
            'name' => 'Locked Worker',
            'join_date' => '2020-01-15',
            'employment_type' => 'permanent',
            'salary' => [
                'effective_from' => '2020-01-15',
                'basic' => 16000,
                'hra' => 0,
            ],
        ], $accounts, $companyId);
        $runs = new PayrollRunService();
        $run = $runs->createRun(2026, 10, $accounts, $companyId);
        $runs->lockRun((int)$run['id'], $accounts);

        $this->expectException(PayrollException::class);
        $this->expectExceptionMessage('locked');
        (new PayrollAttendanceService())->save($accounts, 2026, 10, [
            ['employee_id' => (int)$employee['id'], 'days_present' => 30, 'overtime_hours' => 1],
        ], $companyId);
    }
}
