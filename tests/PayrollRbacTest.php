<?php

namespace Tests;

use App\Services\PayrollAuthorizationException;
use App\Services\PayrollException;
use App\Services\PayrollPolicy;
use App\Services\PayrollService;
use App\Support\CompanyContext;

class PayrollRbacTest extends DatabaseTestCase
{
    public function testAdminAndAccountsMayViewAndEdit(): void
    {
        $policy = new PayrollPolicy();
        $this->assertTrue($policy->can('admin', PayrollPolicy::VIEW));
        $this->assertTrue($policy->can('accounts', PayrollPolicy::EDIT));
        $this->assertTrue($policy->can('admin', PayrollPolicy::EDIT_RULES));
        $this->assertFalse($policy->can('accounts', PayrollPolicy::EDIT_RULES));
        $this->assertFalse($policy->can('entry', PayrollPolicy::VIEW));
        $this->assertFalse($policy->can('sales', PayrollPolicy::EDIT));
    }

    public function testSalesCannotListEmployees(): void
    {
        $companyId = $this->createCompany();
        $this->expectException(PayrollAuthorizationException::class);
        (new PayrollService())->listEmployees(['id' => 3, 'role' => 'sales'], $companyId);
    }

    public function testEmployeeDetailStaysInsideTheActiveCompany(): void
    {
        $companyA = $this->createCompany();
        $companyB = $this->createCompany();
        $accounts = ['id' => 1, 'role' => 'accounts'];
        CompanyContext::setActiveCompanyId($companyA);
        $employee = (new PayrollService())->createEmployee([
            'employee_code' => 'E900',
            'name' => 'Scoped Worker',
            'join_date' => '2020-01-15',
            'employment_type' => 'permanent',
            'salary' => [
                'effective_from' => '2020-01-15',
                'basic' => 18000,
                'hra' => 0,
                'other_allowances' => 0,
            ],
        ], $accounts, $companyA);

        CompanyContext::setActiveCompanyId($companyB);
        $this->expectException(PayrollException::class);
        $this->expectExceptionMessage('another company');
        (new PayrollService())->getEmployee((int)$employee['id'], $accounts);
    }

    public function testEntryCannotUpdateRules(): void
    {
        $this->expectException(PayrollAuthorizationException::class);
        (new PayrollService())->updateRule(1, ['payload' => []], ['id' => 4, 'role' => 'entry']);
    }

    public function testAccountsCannotListRules(): void
    {
        $this->expectException(PayrollAuthorizationException::class);
        (new PayrollService())->listRules(['id' => 5, 'role' => 'accounts']);
    }
}
