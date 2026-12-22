<?php

namespace Tests;

use App\Controllers\WebController;
use App\Repositories\BusyDailyInvoiceRepository;
use App\Services\BusyIntegrationService;
use App\Services\DispatchTransferService;
use App\Services\OrderService;
use App\Support\CompanyContext;

class BusyInvoiceMatchingTest extends DatabaseTestCase
{
    private int $actor;
    private int $a;
    private int $b;
    private array $invoice;
    private BusyIntegrationService $busy;
    private BusyDailyInvoiceRepository $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = $this->createUser()['id'];
        $this->a = $this->createCompany();
        $this->b = $this->createCompany();
        $order = (new OrderService())->createOrder([
            'company_id' => $this->b, 'party_id' => $this->createParty(100000),
            'product_id' => $this->createProduct(), 'created_by' => $this->actor,
            'order_date' => '2026-10-01', 'order_qty_trucks' => 3, 'skip_credit_gate' => true,
        ]);
        $this->invoice = [
            'invoice_no' => $this->uniqueSuffix(), 'invoice_date' => '2026-10-02',
            'party_name' => $order->partyName, 'product_name' => $order->productName,
            'order_no' => $order->orderNo, 'quantity' => 1, 'product_rate' => 100,
            'loading_weight_tons' => 40,
        ];
        $this->busy = new BusyIntegrationService();
        $this->ledger = new BusyDailyInvoiceRepository();
    }

    public function testForeignMatchesStayOpenOnBatchRepeatRemapAndAutoOrder(): void
    {
        CompanyContext::setActiveCompanyId($this->b);
        // Make the party eligible for auto-creation without changing the live configuration.
        (new \ReflectionProperty($this->busy, 'autoOrderPartyPatterns'))
            ->setValue($this->busy, [$this->invoice['party_name'] => '']);
        $implicit = $this->invoice;
        unset($implicit['order_no']);
        $implicit['invoice_no'] = $this->uniqueSuffix();
        foreach ([1, 2] as $attempt) {
            $batch = $this->busy->processInvoicesBatch([$this->invoice, $implicit], $this->actor, $this->a);
            self::assertSame(2, $batch['unmapped']);
            self::assertSame(0, $batch['auto_orders_created']);
        }
        $result = $this->busy->remapUnmappedInvoices(['company_id' => $this->a], $this->actor);
        self::assertSame(2, $result['still_unmapped']);
        self::assertSame(0, $result['auto_orders_created']);
        foreach ([$implicit, $this->invoice] as $invoice) {
            $stored = $this->ledger->findByInvoiceNo($invoice['invoice_no']);
            self::assertEquals($this->a, $stored['company_id']);
            self::assertSame('unmapped', $stored['mapping_status']);
            self::assertNull($stored['order_id']);
            self::assertNull($stored['dispatch_id']);
            self::assertStringContainsString('Accounts review', $stored['error_message']);
            self::assertSame([], $this->dispatches($invoice['invoice_no']));
        }
    }

    public function testHandoffsOnlyShowHeldInvoicesToAccountsAndAdminForTheActiveCompany(): void
    {
        $this->busy->processInvoice($this->invoice, $this->actor, $this->a);
        $no = $this->invoice['invoice_no'];
        $before = $this->ledger->findByInvoiceNo($no);
        $session = $_SESSION;
        $uri = $_SERVER['REQUEST_URI'] ?? null;
        try {
            $_SERVER['REQUEST_URI'] = '/dispatch/handoffs';
            foreach ([['accounts', $this->a, true], ['admin', $this->a, true],
                      ['accounts', $this->b, false], ['sales', $this->a, false]] as [$role, $company, $visible]) {
                $_SESSION = ['user_role' => $role, 'user_id' => $this->actor,
                    'user_name' => 'Test', 'user_email' => 'test@example.test'];
                CompanyContext::setActiveCompanyId($company);
                ob_start();
                try {
                    (new WebController())->dispatchHandoffs();
                } finally {
                    $html = ob_get_clean();
                }
                self::assertSame($visible, str_contains($html, '<td>' . $no . '</td>'));
                self::assertSame($visible, str_contains($html, 'Busy invoices awaiting Accounts review'));
            }
        } finally {
            $_SESSION = $session;
            if ($uri === null) {
                unset($_SERVER['REQUEST_URI']);
            } else {
                $_SERVER['REQUEST_URI'] = $uri;
            }
        }
        self::assertSame($before, $this->ledger->findByInvoiceNo($no));
    }

    public function testExistingInvoiceCannotBeReassignedOrErasedByAnotherUpload(): void
    {
        $first = $this->busy->processInvoice($this->invoice, $this->actor, $this->b);
        self::assertSame('mapped', $first['mapping_status']);
        $again = $this->busy->processInvoice($this->invoice, $this->actor, $this->b);
        self::assertSame($first['dispatch_id'], $again['dispatch_id']);
        $no = $this->invoice['invoice_no'];
        $before = $this->ledger->findByInvoiceNo($no);
        $this->invoice['product_rate'] = 123;
        $result = $this->busy->processInvoicesBatch([$this->invoice], $this->actor, $this->a);
        self::assertSame(1, $result['failed']);
        self::assertStringContainsString('Accounts review', $result['details'][0]['error']);
        self::assertSame($before, $this->ledger->findByInvoiceNo($no));
        self::assertEquals([['product_rate' => 100, 'status' => 'active']], $this->dispatches($no));
    }

    public function testRejectedDispatchCannotBeUpdatedOrReportedAsMappedOnReimport(): void
    {
        $first = $this->busy->processInvoice($this->invoice, $this->actor, $this->b);
        (new DispatchTransferService())->handleRejection($first['dispatch_id'], [
            'action' => 'replacement', 'reason' => 'Test rejection', 'issue_credit_note' => false,
        ], $this->actor);
        $this->invoice['product_rate'] = 123;
        $repeat = $this->busy->processInvoice($this->invoice, $this->actor, $this->b);
        self::assertSame('unmapped', $repeat['mapping_status']);
        self::assertStringContainsString('inactive dispatch', $repeat['error']);
        $result = $this->busy->remapUnmappedInvoices(['company_id' => $this->b], $this->actor);
        self::assertSame(1, $result['still_unmapped']);
        self::assertEquals([['product_rate' => 100, 'status' => 'rejected']], $this->dispatches($this->invoice['invoice_no']));
    }

    public function testManualMapLinksAnUnmappedInvoiceToTheChosenOrder(): void
    {
        CompanyContext::setActiveCompanyId($this->b);
        $invoice = $this->invoice;
        unset($invoice['order_no']);
        $invoice['invoice_no'] = $this->uniqueSuffix();
        $invoice['party_name'] = 'Busy spelling that does not auto-match';
        $unmapped = $this->busy->processInvoice($invoice, $this->actor, $this->b);
        self::assertSame('unmapped', $unmapped['mapping_status']);
        $stored = $this->ledger->findByInvoiceNo($invoice['invoice_no']);
        $order = (new \App\Repositories\OrderRepository())->findByOrderNo($this->invoice['order_no']);
        self::assertNotNull($order);

        try {
            $this->busy->mapInvoiceToOrder((int)$stored['id'], (int)$order->id, $this->actor, false, $this->b);
            self::fail('A party mismatch must be confirmed before mapping.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Confirm the mismatch', $e->getMessage());
        }

        $mapped = $this->busy->mapInvoiceToOrder((int)$stored['id'], (int)$order->id, $this->actor, true, $this->b);
        self::assertSame('mapped', $mapped['mapping_status']);
        self::assertSame((int)$order->id, (int)$mapped['order_id']);
        $after = $this->ledger->findByInvoiceNo($invoice['invoice_no']);
        self::assertSame('mapped', $after['mapping_status']);
        self::assertSame((int)$order->id, (int)$after['order_id']);
        self::assertEquals([['product_rate' => 100, 'status' => 'active']], $this->dispatches($invoice['invoice_no']));

        $this->expectException(\InvalidArgumentException::class);
        $this->busy->mapInvoiceToOrder((int)$stored['id'], (int)$order->id, $this->actor, true, $this->b);
    }

    public function testManualMapRefusesAnotherCompanyAndABlockedOrder(): void
    {
        CompanyContext::setActiveCompanyId($this->a);
        $invoice = $this->invoice;
        unset($invoice['order_no']);
        $invoice['invoice_no'] = $this->uniqueSuffix();
        $this->busy->processInvoice($invoice, $this->actor, $this->a);
        $stored = $this->ledger->findByInvoiceNo($invoice['invoice_no']);
        $foreign = (new \App\Repositories\OrderRepository())->findByOrderNo($this->invoice['order_no']);
        self::assertNotNull($foreign);
        try {
            $this->busy->mapInvoiceToOrder((int)$stored['id'], (int)$foreign->id, $this->actor, true, $this->a);
            self::fail('Manual map must stay inside the invoice company.');
        } catch (\DomainException $e) {
            self::assertStringContainsString('another company', $e->getMessage());
        }

        $held = (new OrderService())->createOrder([
            'company_id' => $this->a, 'party_id' => $this->createParty(100000),
            'product_id' => $this->createProduct(), 'created_by' => $this->actor,
            'order_date' => '2026-10-01', 'order_qty_trucks' => 2, 'skip_credit_gate' => true,
        ]);
        $this->database->execute("UPDATE orders SET credit_gate_status = 'blocked' WHERE id = ?", [$held->id]);
        try {
            $this->busy->mapInvoiceToOrder((int)$stored['id'], (int)$held->id, $this->actor, true, $this->a);
            self::fail('A blocked order must stay unmapped.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('waiting for Director approval', $e->getMessage());
        }

        $waiting = (new OrderService())->createOrder([
            'company_id' => $this->a, 'party_id' => $this->createParty(100000),
            'product_id' => $this->createProduct(), 'created_by' => $this->actor,
            'order_date' => '2026-10-01', 'order_qty_trucks' => 2, 'skip_credit_gate' => true,
        ]);
        $this->database->execute("UPDATE orders SET credit_gate_status = 'pending_director' WHERE id = ?", [$waiting->id]);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('waiting for Director approval');
        $this->busy->mapInvoiceToOrder((int)$stored['id'], (int)$waiting->id, $this->actor, true, $this->a);
    }

    public function testUploadMapsTheEarliestMatchingOrderThenLeavesLeftoversUnmapped(): void
    {
        CompanyContext::setActiveCompanyId($this->a);
        $partyId = $this->createParty(100000);
        $productId = $this->createProduct();
        $orders = new OrderService();
        $later = $orders->createOrder([
            'company_id' => $this->a, 'party_id' => $partyId, 'product_id' => $productId,
            'created_by' => $this->actor, 'order_date' => '2026-10-03', 'order_qty_trucks' => 1,
            'skip_credit_gate' => true,
        ]);
        $earlier = $orders->createOrder([
            'company_id' => $this->a, 'party_id' => $partyId, 'product_id' => $productId,
            'created_by' => $this->actor, 'order_date' => '2026-10-01', 'order_qty_trucks' => 1,
            'skip_credit_gate' => true,
        ]);
        $invoice = [
            'invoice_no' => $this->uniqueSuffix(), 'invoice_date' => '2026-10-04',
            'party_name' => $earlier->partyName, 'product_name' => $earlier->productName,
            'quantity' => 1, 'product_rate' => 100, 'loading_weight_tons' => 40,
        ];

        $first = $this->busy->processInvoice($invoice, $this->actor, $this->a);
        self::assertSame('mapped', $first['mapping_status']);
        self::assertSame((int)$earlier->id, (int)$first['order_id']);

        $invoice['invoice_no'] = $this->uniqueSuffix();
        $second = $this->busy->processInvoice($invoice, $this->actor, $this->a);
        self::assertSame('mapped', $second['mapping_status']);
        self::assertSame((int)$later->id, (int)$second['order_id']);

        $invoice['invoice_no'] = $this->uniqueSuffix();
        $left = $this->busy->processInvoice($invoice, $this->actor, $this->a);
        self::assertSame('unmapped', $left['mapping_status']);
        self::assertNull($this->ledger->findByInvoiceNo($invoice['invoice_no'])['order_id']);
    }

    public function testUploadLeavesInvoiceUnmappedWhenTheEarliestMatchIsWaitingForDirector(): void
    {
        CompanyContext::setActiveCompanyId($this->a);
        $partyId = $this->createParty(100000);
        $productId = $this->createProduct();
        $orders = new OrderService();
        $later = $orders->createOrder([
            'company_id' => $this->a, 'party_id' => $partyId, 'product_id' => $productId,
            'created_by' => $this->actor, 'order_date' => '2026-10-03', 'order_qty_trucks' => 1,
            'skip_credit_gate' => true,
        ]);
        $earlier = $orders->createOrder([
            'company_id' => $this->a, 'party_id' => $partyId, 'product_id' => $productId,
            'created_by' => $this->actor, 'order_date' => '2026-10-01', 'order_qty_trucks' => 1,
            'skip_credit_gate' => true,
        ]);
        $this->database->execute("UPDATE orders SET credit_gate_status = 'pending_director' WHERE id = ?", [$earlier->id]);
        $invoice = [
            'invoice_no' => $this->uniqueSuffix(), 'invoice_date' => '2026-10-04',
            'party_name' => $earlier->partyName, 'product_name' => $earlier->productName,
            'quantity' => 1, 'product_rate' => 100, 'loading_weight_tons' => 40,
        ];

        $result = $this->busy->processInvoice($invoice, $this->actor, $this->a);
        self::assertSame('unmapped', $result['mapping_status']);
        self::assertStringContainsString('waiting for Director approval', $result['error']);
        self::assertSame([], $this->dispatches($invoice['invoice_no']));
        self::assertNull($this->ledger->findByInvoiceNo($invoice['invoice_no'])['order_id']);
        self::assertSame(0, (new \App\Repositories\OrderRepository())->findById((int)$later->id)?->totalDispatched);
    }

    private function dispatches(string $invoiceNo): array
    {
        return $this->database->fetchAll('SELECT product_rate, status FROM dispatches WHERE busy_invoice_no = ?', [$invoiceNo]);
    }
}
