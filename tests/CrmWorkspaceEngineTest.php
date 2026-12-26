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

    public function testDealStageSyncAndAutomaticColdAfter30DaysInactivity(): void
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

        $cust = $engine->apply($state, $admin, [
            'values' => [
                'kind' => 'customer',
                'title' => 'Morbi Clay Works',
                'country' => 'India',
                'area' => 'Gujarat',
                'status' => 'Prospect',
            ],
        ], '2026-01-01T08:00:00.000Z');
        $custId = $cust['id'];

        // Manual "Cold" selection on an activity must be rejected
        $rejected = false;
        try {
            $engine->apply($cust['state'], $admin, [
                'values' => [
                    'kind' => 'activity',
                    'customer' => $custId,
                    'activityType' => 'Call',
                    'interaction' => '2026-01-05T10:00',
                    'title' => 'Initial call',
                    'outcome' => 'Cold',
                ],
            ], '2026-01-05T10:00:00.000Z');
        } catch (\Throwable $e) {
            $rejected = true;
        }
        self::assertTrue($rejected, 'Manually selecting Cold as activity Deal Stage must be rejected.');

        // Selecting a valid Deal Stage syncs to the customer
        $act = $engine->apply($cust['state'], $admin, [
            'values' => [
                'kind' => 'activity',
                'customer' => $custId,
                'activityType' => 'Visit',
                'interaction' => '2026-01-05T10:00',
                'title' => 'Delivered lab sample',
                'outcome' => 'Sampling in process',
            ],
        ], '2026-01-05T10:00:00.000Z');

        $findCust = static function (array $s, string $id): ?array {
            foreach ($s['records'] as $r) {
                if (($r['id'] ?? '') === $id) {
                    return $r;
                }
            }
            return null;
        };
        self::assertSame('Sampling in process', $findCust($act['state'], $custId)['dealStage'] ?? null);

        // At 29 days of inactivity (2026-02-03), customer must NOT be Cold yet
        $day29 = $engine->scheduledWork($act['state'], '2026-02-03T12:00:00.000Z');
        self::assertSame('Sampling in process', $findCust($day29['state'], $custId)['dealStage'] ?? null);

        // At 30 days of inactivity (2026-02-04), customer is automatically marked Cold
        $day30 = $engine->scheduledWork($day29['state'], '2026-02-04T12:00:00.000Z');
        self::assertSame('Cold', $findCust($day30['state'], $custId)['dealStage'] ?? null);

        // Logging a fresh activity reactivates the customer out of Cold
        $revived = $engine->apply($day30['state'], $admin, [
            'values' => [
                'kind' => 'activity',
                'customer' => $custId,
                'activityType' => 'Call',
                'interaction' => '2026-02-10T11:00',
                'title' => 'Re-engaged for trial',
                'outcome' => 'Trials ongoing',
            ],
        ], '2026-02-10T11:00:00.000Z');
        self::assertSame('Trials ongoing', $findCust($revived['state'], $custId)['dealStage'] ?? null);
    }

    public function testLoggingActivityAutomaticallyCompletesDueTasksAndLinksBothWays(): void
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

        $findRec = static function (array $s, string $id): ?array {
            foreach ($s['records'] as $r) {
                if (($r['id'] ?? '') === $id) {
                    return $r;
                }
            }
            return null;
        };

        $cust = $engine->apply($state, $admin, [
            'values' => [
                'kind' => 'customer',
                'title' => 'Auto Link Ceramics',
                'country' => 'India',
                'area' => 'Gujarat',
                'status' => 'Prospect',
            ],
        ], '2026-03-01T08:00:00.000Z');
        $custId = $cust['id'];

        $dueTask = $engine->apply($cust['state'], $admin, [
            'values' => [
                'kind' => 'task',
                'customer' => $custId,
                'owner' => 'admin-1',
                'title' => 'Today follow-up call',
                'due' => '2026-03-10',
                'status' => 'Open',
            ],
        ], '2026-03-05T08:00:00.000Z');
        $dueTaskId = $dueTask['id'];

        $futureTask = $engine->apply($dueTask['state'], $admin, [
            'values' => [
                'kind' => 'task',
                'customer' => $custId,
                'owner' => 'admin-1',
                'title' => 'Next month check-in',
                'due' => '2026-03-25',
                'status' => 'Open',
            ],
        ], '2026-03-05T08:00:00.000Z');
        $futureTaskId = $futureTask['id'];

        // 1. Logging an activity via top "+ Log activity" (no explicit completeTasks) auto-completes due/today tasks
        $act1 = $engine->apply($futureTask['state'], $admin, [
            'values' => [
                'kind' => 'activity',
                'customer' => $custId,
                'activityType' => 'Call',
                'interaction' => '2026-03-10T14:00',
                'title' => 'Discussed clay specs',
                'outcome' => 'Contacted',
            ],
        ], '2026-03-10T14:00:00.000Z');

        self::assertSame('Completed', $findRec($act1['state'], $dueTaskId)['status'] ?? null);
        self::assertSame($act1['id'], $findRec($act1['state'], $dueTaskId)['completionActivity'] ?? null);
        self::assertSame('Open', $findRec($act1['state'], $futureTaskId)['status'] ?? null);
        self::assertSame([$dueTaskId], $findRec($act1['state'], $act1['id'])['completedTasks'] ?? null);

        // 2. Explicitly completing a selected future task via unified Log Activity modal
        $act2 = $engine->apply($act1['state'], $admin, [
            'values' => [
                'kind' => 'activity',
                'customer' => $custId,
                'activityType' => 'Visit',
                'interaction' => '2026-03-12T11:00',
                'title' => 'Completed early visit',
                'outcome' => 'Sampling in process',
            ],
            'completeTasks' => [$futureTaskId],
        ], '2026-03-12T11:00:00.000Z');

        self::assertSame('Completed', $findRec($act2['state'], $futureTaskId)['status'] ?? null);
        self::assertSame($act2['id'], $findRec($act2['state'], $futureTaskId)['completionActivity'] ?? null);
    }
}
