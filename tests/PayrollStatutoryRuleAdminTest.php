<?php

namespace Tests;

use App\Services\PayrollException;
use App\Services\PayrollService;
use App\Support\PayrollStatutoryDefaults;

class PayrollStatutoryRuleAdminTest extends DatabaseTestCase
{
    public function testAdminCanCorrectARuleThroughLabelledFields(): void
    {
        $admin = ['id' => 1, 'role' => 'admin'];
        $service = new PayrollService();
        $rules = $service->listRules($admin);
        $pf = null;
        foreach ($rules as $row) {
            if (($row['rule_key'] ?? '') === 'pf' && empty($row['effective_to'])) {
                $pf = $row;
                break;
            }
        }
        $this->assertNotNull($pf);
        $payload = $pf['payload'];
        $payload['wage_ceiling'] = 25000;
        $saved = $service->updateRule((int)$pf['id'], [
            'label' => $pf['label'],
            'effective_from' => $pf['effective_from'],
            'effective_to' => $pf['effective_to'],
            'notes' => 'Ceiling confirmed.',
            'payload' => $payload,
        ], $admin);
        $this->assertSame(25000.0, (float)$saved['payload']['wage_ceiling']);
        $this->assertSame('Ceiling confirmed.', $saved['notes']);
    }

    public function testNewDatedVersionClosesThePreviousOpenRule(): void
    {
        $admin = ['id' => 1, 'role' => 'admin'];
        $service = new PayrollService();
        $payload = PayrollStatutoryDefaults::forDate('2026-12-21')['esi'];
        $created = $service->createRule([
            'rule_key' => 'esi',
            'label' => 'ESI contributions revised',
            'effective_from' => '2027-01-01',
            'notes' => 'Example amendment.',
            'payload' => $payload,
        ], $admin);
        $this->assertSame('2027-01-01', $created['effective_from']);

        $previous = null;
        foreach ($service->listRules($admin) as $row) {
            if (($row['rule_key'] ?? '') === 'esi' && ($row['effective_from'] ?? '') < '2027-01-01') {
                $previous = $row;
            }
        }
        $this->assertNotNull($previous);
        $this->assertSame('2026-12-31', $previous['effective_to']);
    }

    public function testUnknownPayloadKeysAreRejected(): void
    {
        $admin = ['id' => 1, 'role' => 'admin'];
        $service = new PayrollService();
        $rules = $service->listRules($admin);
        $this->expectException(PayrollException::class);
        $service->updateRule((int)$rules[0]['id'], [
            'payload' => ['not_a_field' => 1],
        ], $admin);
    }
}
