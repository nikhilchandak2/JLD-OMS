<?php

namespace Tests;

use App\Services\CrmWorkspaceEngine;
use PHPUnit\Framework\TestCase;

class CrmWorkspaceEngineTest extends TestCase
{
    public function testZipRulesCreateCustomerAndOpportunity(): void
    {
        $engine = new CrmWorkspaceEngine();
        if (CrmWorkspaceEngine::nodeBinary() === null) {
            self::markTestSkipped('Node.js is required for the CRM workspace engine.');
        }
        $state = $engine->emptyState();
        $admin = [
            'id' => 'admin-1',
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'role' => 'Administrator',
            'active' => true,
            'area' => '',
        ];
        $state['users'] = [$admin];
        $created = $engine->apply($state, $admin, [
            'values' => [
                'kind' => 'customer',
                'title' => 'Test Ceramics',
                'country' => 'India',
                'area' => 'Gujarat',
                'status' => 'Prospect',
            ],
        ]);
        self::assertNotEmpty($created['id']);
        $customer = null;
        foreach ($created['state']['records'] as $record) {
            if ($record['id'] === $created['id']) {
                $customer = $record;
            }
        }
        self::assertSame('customer', $customer['kind'] ?? null);
        $opp = $engine->apply($created['state'], $admin, [
            'values' => [
                'kind' => 'opportunity',
                'title' => 'Plant qualification',
                'customer' => $created['id'],
                'stage' => 'New lead',
            ],
        ]);
        $view = $engine->view($opp['state'], $admin);
        self::assertNotEmpty($view['records']);
        self::assertContains('New lead', $view['settings']['stages']);
    }
}
