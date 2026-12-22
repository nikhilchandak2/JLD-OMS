<?php

namespace Tests;

use App\Repositories\BusyDailyInvoiceRepository;
use App\Services\BusyIntegrationService;
use App\Services\DispatchService;
use App\Services\OrderService;

class BusyInvoiceReadTest extends DatabaseTestCase
{
    public function testInvoiceViewsPreserveLinksAndClassifyMissingOrdersWithoutWrites(): void
    {
        $a = $this->createCompany();
        $b = $this->createCompany();
        $actor = $this->createUser()['id'];
        $order = (new OrderService())->createOrder([
            'company_id' => $b, 'order_date' => '2026-10-01', 'created_by' => $actor,
            'party_id' => $this->createParty(100000), 'product_id' => $this->createProduct(),
            'order_qty_trucks' => 3,
        ]);
        $truck = (new DispatchService())->createDispatch([
            'order_id' => $order->id, 'dispatched_by' => $actor, 'dispatch_date' => '2026-10-02',
            'dispatch_qty_trucks' => 1, 'product_rate' => 100,
            'busy_invoice_no' => $this->uniqueSuffix(),
        ]);
        $repo = new BusyDailyInvoiceRepository();
        $service = new BusyIntegrationService();
        $ids = [];
        foreach (['linked' => 'mapped', 'orphan' => 'mapped', 'failed' => 'error', 'new' => 'unmapped'] as $key => $status) {
            $linked = in_array($key, ['linked', 'failed'], true);
            $ids[$key] = $repo->upsert([
                'invoice_no' => $this->uniqueSuffix(), 'invoice_date' => '2026-10-02',
                'party_name' => 'Test Party', 'company_id' => $b, 'mapping_status' => $status,
                'order_id' => $linked ? $order->id : null, 'dispatch_id' => $linked ? $truck->id : null,
                'error_message' => $key === 'failed' ? 'Import failed' : null,
            ]);
        }

        $snapshot = fn() => $this->database->fetchAll(
            'SELECT * FROM busy_daily_invoices WHERE company_id = ? ORDER BY id', [$b]
        );
        $before = $snapshot();
        foreach (['', 'open', 'open'] as $filter) {
            $page = $service->listDailyInvoices(['company_id' => $a, 'mapping_status' => $filter]);
            self::assertSame(0, $page['total']);
            self::assertSame($before, $snapshot());
        }
        $scope = ['company_id' => $b];
        $summary = $service->listDailyInvoices($scope)['summary'];
        self::assertSame(1, $summary['mapped']);
        self::assertSame(2, $summary['unmapped']);
        self::assertSame(1, $summary['errors']);
        self::assertSame(3, $summary['not_mapped']);
        foreach (['mapped' => 1, 'unmapped' => 2, 'error' => 1, 'open' => 3] as $filter => $count) {
            $page = $service->listDailyInvoices($scope + ['mapping_status' => $filter]);
            self::assertCount($count, $page['rows']);
            if ($filter !== 'open') {
                self::assertSame([$filter], array_values(array_unique(array_column($page['rows'], 'mapping_status'))));
            }
        }
        self::assertSame([$ids['orphan'], $ids['failed'], $ids['new']], array_column($repo->findRemapCandidates($scope), 'id'));
        $service->remapUnmappedInvoices(['company_id' => $a], $actor);
        self::assertSame($before, $snapshot());
        $repo->ensureStillUnmapped($ids['linked'], 'Do not overwrite a completed match');
        self::assertSame($before, $snapshot());
    }
}
