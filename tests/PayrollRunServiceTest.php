<?php

namespace Tests;

use App\Services\PayrollAuthorizationException;
use App\Services\PayrollException;
use App\Services\PayrollRunService;
use App\Services\PayrollService;
use App\Support\CompanyContext;

class PayrollRunServiceTest extends DatabaseTestCase
{
    public function testProcessFreezesLinesAndLockBlocksReprocess(): void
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
            'employee_code' => 'E001',
            'name' => 'Test Worker',
            'join_date' => '2020-01-15',
            'employment_type' => 'permanent',
            'salary' => [
                'effective_from' => '2020-01-15',
                'basic' => 18000,
                'hra' => 2000,
                'other_allowances' => 0,
            ],
        ], $accounts, $companyId);

        $runs = new PayrollRunService();
        $run = $runs->createRun(2026, 10, $accounts, $companyId);
        $this->assertSame('processed', $run['status']);
        $this->assertCount(1, $run['lines']);
        $this->assertGreaterThan(0, (float)$run['lines'][0]['pf_employee']);
        $this->assertGreaterThan(0, (float)$run['lines'][0]['net_pay']);

        (new \App\Services\PayrollAttendanceService())->save($accounts, 2026, 10, [
            ['employee_id' => (int)$employee['id'], 'days_present' => 31, 'overtime_hours' => 4],
        ], $companyId);
        $processed = $runs->processRun((int)$run['id'], [], $accounts);

        $this->assertSame('processed', $processed['status']);
        $this->assertCount(1, $processed['lines']);
        $line = $processed['lines'][0];
        $this->assertGreaterThan(0, (float)$line['net_pay']);
        $this->assertGreaterThan(0, (float)$line['pf_employee']);
        $this->assertNotEmpty($line['reasons_json']);
        $this->assertEquals(4.0, (float)$line['overtime_hours']);

        $locked = $runs->lockRun((int)$run['id'], $accounts);
        $this->assertSame('locked', $locked['status']);

        $this->expectException(PayrollException::class);
        $this->expectExceptionMessage('locked');
        $runs->processRun((int)$run['id'], [], $accounts);
    }

    public function testDashboardShowsEstablishmentWithoutASeparateSetupVisit(): void
    {
        $companyId = $this->createCompany();
        CompanyContext::setActiveCompanyId($companyId);
        $accounts = ['id' => 1, 'role' => 'accounts'];

        $dashboard = (new PayrollService())->dashboard($accounts, $companyId);

        $this->assertIsArray($dashboard['establishment']);
        $this->assertSame($companyId, (int)$dashboard['establishment']['company_id']);
        $this->assertSame(0, (int)$dashboard['headcount']);
        $saved = $this->database->fetch(
            'SELECT id FROM payroll_establishments WHERE company_id = ?',
            [$companyId]
        );
        $this->assertNull($saved);
    }

    public function testCreateRunRequiresEmployeesWithSalary(): void
    {
        $companyId = $this->createCompany();
        CompanyContext::setActiveCompanyId($companyId);
        $accounts = ['id' => 1, 'role' => 'accounts'];
        (new PayrollService())->saveEstablishment([
            'legal_form' => 'company',
            'establishment_type' => 'factory',
            'state' => 'RJ',
            'pf_registered' => true,
            'esi_registered' => true,
            'gratuity_registered' => true,
        ], $accounts, $companyId);

        $this->expectException(PayrollException::class);
        $this->expectExceptionMessage('No employees');
        (new PayrollRunService())->createRun(2026, 10, $accounts, $companyId);
    }

    public function testDaAndPfAreCalculatedFromEstablishmentPolicy(): void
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
            'da_percent' => 20,
            'bonus_percent' => 8.33,
            'bonus_annual_only' => true,
        ], $accounts, $companyId);

        $payroll->createEmployee([
            'employee_code' => 'E010',
            'name' => 'DA Worker',
            'join_date' => '2020-01-15',
            'employment_type' => 'permanent',
            'salary' => [
                'effective_from' => '2020-01-15',
                'basic' => 15000,
                'hra' => 0,
            ],
        ], $accounts, $companyId);

        $run = (new PayrollRunService())->createRun(2026, 10, $accounts, $companyId);
        $line = $run['lines'][0];
        $this->assertEquals(3000.0, (float)$line['da']);
        $this->assertGreaterThan(0, (float)$line['pf_employee']);
        $this->assertGreaterThan(0, (float)$line['esi_employee']);
    }

    public function testEntryRoleCannotCreateARun(): void
    {
        $companyId = $this->createCompany();
        $runs = new PayrollRunService();

        $this->expectException(PayrollAuthorizationException::class);
        $runs->createRun(2026, 10, ['id' => 9, 'role' => 'entry'], $companyId);
    }
}
