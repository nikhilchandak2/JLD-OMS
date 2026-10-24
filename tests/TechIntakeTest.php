<?php

namespace Tests;

use App\Services\TechIntakeAuthorizationException;
use App\Services\TechIntakeService;

class TechIntakeTest extends DatabaseTestCase
{
    private TechIntakeService $intake;
    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->intake = new TechIntakeService();
        $this->admin = $this->actor('admin');
    }

    public function testMarketingAndTechnicalCanOpenTheSameWorkbook(): void
    {
        $partyId = $this->createParty();
        $marketing = $this->actor('marketing');
        $technical = $this->actor('technical');

        $opened = $this->intake->ensureForParty($partyId, $marketing);
        self::assertSame('Main plant', $opened['intake']['site_label']);
        self::assertNotEmpty($opened['physical']);
        self::assertNotEmpty($opened['chemical']);

        $again = $this->intake->ensureForParty($partyId, $technical);
        self::assertSame($opened['intake']['id'], $again['intake']['id']);

        $this->intake->saveSheet((int)$opened['intake']['id'], 'profile', [
            'site_label' => 'Morbi line 2',
            'review_date' => '2026-10-23',
            'fields' => [
                'primary_support_objective' => 'Replace imported Na feldspar',
                'plant_site_address' => 'Morbi, Gujarat',
            ],
            'contacts' => [
                'technical' => [
                    'name' => 'Ravi Patel',
                    'role' => 'Plant technical head',
                    'email' => 'ravi@example.test',
                    'phone' => '9990001111',
                ],
            ],
        ], $marketing);

        $saved = $this->intake->workbook((int)$opened['intake']['id'], $technical);
        self::assertSame('Morbi line 2', $saved['intake']['site_label']);
        self::assertSame('Replace imported Na feldspar', $saved['profile_fields']['primary_support_objective']);
        self::assertSame('Ravi Patel', $saved['contacts']['technical']['name']);

        $contact = $this->database->fetch(
            "SELECT * FROM crm_contacts WHERE party_id = ? AND role = 'technical_head'",
            [$partyId]
        );
        self::assertNotNull($contact);
        self::assertSame('Ravi Patel', $contact['name']);
        self::assertSame('9990001111', $contact['phone']);
    }

    public function testRawMaterialMonthlyValueAndLabRowsPersist(): void
    {
        $workbook = $this->intake->ensureForParty($this->createParty(), $this->admin);
        $id = (int)$workbook['intake']['id'];

        $this->intake->saveSheet($id, 'raw_materials', [
            'rows' => [[
                'raw_material' => 'Na Feldspar',
                'qty_month' => 400,
                'qty_unit' => 'MT',
                'currency' => 'USD',
                'cfr_price' => 85.5,
                'destination_port' => 'Mundra',
            ]],
        ], $this->admin);

        $this->intake->saveSheet($id, 'process', [
            'fields' => ['process_flow' => 'Slip house → press → kiln'],
        ], $this->admin);

        $this->intake->saveSheet($id, 'production', [
            'params' => [
                'pressing_pressure' => ['actual_value' => '350 bar', 'target_value' => '340-360', 'notes' => ''],
            ],
        ], $this->admin);

        $this->intake->saveSheet($id, 'actions', [
            'rows' => [[
                'issue' => 'Shade variation on 600x600',
                'priority' => 'High',
                'status' => 'Open',
                'next_action' => 'Send trial lot',
            ]],
        ], $this->admin);

        $saved = $this->intake->workbook($id, $this->admin);
        self::assertCount(1, $saved['raw_materials']);
        self::assertSame('RM-001', $saved['raw_materials'][0]['material_code']);
        self::assertEquals(34200.0, (float)$saved['raw_materials'][0]['monthly_cfr_value']);
        self::assertSame('Slip house → press → kiln', $saved['process_fields']['process_flow']);
        $pressure = null;
        foreach ($saved['production'] as $row) {
            if ($row['param_key'] === 'pressing_pressure') {
                $pressure = $row;
            }
        }
        self::assertNotNull($pressure);
        self::assertSame('350 bar', $pressure['actual_value']);
        self::assertSame('ACT-001', $saved['actions'][0]['action_code']);
        self::assertSame('Shade variation on 600x600', $saved['actions'][0]['issue']);
        self::assertGreaterThan(0, $saved['completeness']['overall_pct']);
    }

    public function testDispatchCannotOpenIntake(): void
    {
        $this->expectException(TechIntakeAuthorizationException::class);
        $this->intake->ensureForParty($this->createParty(), $this->actor('dispatch'));
    }

    public function testSecondSiteGetsItsOwnWorkbook(): void
    {
        $partyId = $this->createParty();
        $first = $this->intake->ensureForParty($partyId, $this->admin);
        $second = $this->intake->ensureForParty($partyId, $this->admin, 'Export plant');
        self::assertNotSame($first['intake']['id'], $second['intake']['id']);
        self::assertSame('Export plant', $second['intake']['site_label']);
        self::assertCount(2, $second['intake']['sites']);
    }

    private function actor(string $role): array
    {
        $user = $this->createUser($role);

        return ['id' => $user['id'], 'role' => $role];
    }
}
