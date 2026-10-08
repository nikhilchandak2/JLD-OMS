<?php

namespace Tests;

use App\Services\PayrollAuthorizationException;
use App\Services\PayrollPolicy;
use App\Services\PayrollService;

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

    public function testEntryCannotUpdateRules(): void
    {
        $this->expectException(PayrollAuthorizationException::class);
        (new PayrollService())->updateRule(1, ['payload' => []], ['id' => 4, 'role' => 'entry']);
    }
}
