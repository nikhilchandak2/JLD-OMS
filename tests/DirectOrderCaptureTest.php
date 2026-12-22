<?php

namespace Tests;

use App\Services\CreditGateException;
use App\Services\CreditGateService;
use App\Services\OrderService;

class DirectOrderCaptureTest extends CreditGateTestCase
{
    public function testCaptureRejectsMissingInvalidOrUnconfirmedTotalsBeforeCreatingOrders(): void
    {
        $partyId = $this->createParty(1000.00);
        $input = [
            'party_id' => $partyId,
            'company_id' => $this->companyId,
            'product_id' => $this->createProduct(),
            'order_qty_trucks' => 1,
            'last_rate' => 50,
            'rep_reason' => 'An override reason is not a confirmation',
        ];
        $invalid = [['estimate_confirmed' => true], ['proposed_order_value' => 150]];
        foreach ([null, '', ' ', 0, '0.00', -1, 0.001, '25.999', '50xyz', true, [100], INF, NAN, 1e12] as $amount) {
            $invalid[] = ['proposed_order_value' => $amount, 'estimate_confirmed' => true];
        }
        foreach ([false, 'false', '0', 'yes', 2] as $flag) {
            $invalid[] = ['proposed_order_value' => 150, 'estimate_confirmed' => $flag];
        }
        foreach ($invalid as $estimate) {
            try {
                $this->capture->capture($input + $estimate, $this->sales);
                self::fail('Expected rejection for ' . var_export($estimate, true));
            } catch (CreditGateException $e) {
                self::assertStringContainsString('order amount', $e->getMessage());
            }
        }
        self::assertSame(0, (int)$this->database->fetch(
            'SELECT COUNT(*) AS c FROM orders WHERE party_id = ?', [$partyId]
        )['c']);
        self::assertSame(0, (int)$this->database->fetch(
            'SELECT COUNT(*) AS c FROM credit_override_requests WHERE party_id = ?', [$partyId]
        )['c']);
    }

    public function testPrefillUsesLastPositiveActiveRatePerPartyAndGradeButLatestOrderQuantity(): void
    {
        $party = $this->createParty(10000);
        $first = $this->createProduct();
        $second = $this->createProduct();
        $unpriced = $this->createProduct();
        $history = $this->historyOrder($party, $first, '2026-08-01', 8);
        $this->dispatchRate($history, '2026-08-04', 13.25);
        $this->dispatchRate($history, '2026-08-04', 15.25);
        $this->dispatchRate($history, '2026-08-02', 10);
        $this->dispatchRate($history, '2026-08-05', 0);
        $this->dispatchRate($history, '2026-08-06', 25, 'rejected');
        $this->dispatchRate($history, '2026-08-07', 35, 'transferred');
        $this->dispatchRate($history, '2026-08-08', null);
        $this->dispatchRate($this->historyOrder($party, $second, '2026-08-10'), '2026-08-11', 50);
        $this->dispatchRate($this->historyOrder($this->createParty(), $first, '2026-08-12'), '2026-08-13', 999);
        $this->historyOrder($party, $unpriced, '2026-08-14');
        $this->historyOrder($party, $first, '2026-08-15', 3);

        $grades = $this->capture->prefill($party, $this->sales)['recent_grades'];
        self::assertCount(3, $grades);
        self::assertSame($first, $grades[0]['product_id']);
        self::assertSame(3, $grades[0]['order_qty_trucks']);
        $byProduct = array_column($grades, 'last_rate', 'product_id');
        self::assertSame(15.25, $byProduct[$first]);
        self::assertSame(50.0, $byProduct[$second]);
        self::assertNull($byProduct[$unpriced]);
    }

    public function testMultiGradeCaptureEvaluatesOneConfirmedTotalForAllOrders(): void
    {
        $this->silenceOtherLedgerFeeds();
        $party = $this->createParty(1000);
        $result = $this->capture->capture([
            'party_id' => $party,
            'company_id' => $this->companyId,
            'lines' => [
                ['product_id' => $this->createProduct(), 'order_qty_trucks' => 2, 'tons_per_truck' => 35],
                ['product_id' => $this->createProduct(), 'order_qty_mode' => 'weight', 'order_weight_tons' => 15.75],
            ],
            'proposed_order_value' => '1050.25',
            'estimate_confirmed' => '1',
            'rep_reason' => 'Two grades in this order',
        ], $this->sales);

        self::assertSame(1050.25, $result['credit_gate']['proposed_order_value']);
        self::assertSame(1050.25, $result['override']['proposed_order_value']);
        self::assertCount(2, $result['orders']);
        foreach ($result['orders'] as $order) {
            self::assertSame(CreditGateService::STATUS_PENDING_DIRECTOR, $order['credit_gate_status']);
            self::assertSame((int)$result['override']['id'], (int)$order['credit_override_request_id']);
        }
    }

    public function testTier1CaptureClearsWithoutAnOverride(): void
    {
        $this->silenceOtherLedgerFeeds();
        $partyId = $this->createParty(10000.00);
        $productId = $this->createProduct();

        $result = $this->capture->capture([
            'party_id' => $partyId,
            'company_id' => $this->companyId,
            'product_id' => $productId,
            'order_qty_trucks' => 1,
            'proposed_order_value' => 100,
            'estimate_confirmed' => true,
        ], $this->sales);

        self::assertSame(CreditGateService::STATUS_CLEARED, $result['credit_gate']['credit_gate_status']);
        self::assertNull($result['override']);
        self::assertSame(CreditGateService::STATUS_CLEARED, $result['orders'][0]['credit_gate_status']);
        self::assertNull($result['orders'][0]['credit_override_request_id']);
    }

    public function testTier2CaptureCreatesPendingDirectorOrderAndRequiresReason(): void
    {
        $this->silenceOtherLedgerFeeds();
        $partyId = $this->createParty(1000.00);
        $this->putReceivable($partyId, 950.00);
        $productId = $this->createProduct();

        try {
            $this->capture->capture([
                'party_id' => $partyId,
                'company_id' => $this->companyId,
                'product_id' => $productId,
                'order_qty_trucks' => 1,
                'proposed_order_value' => 100,
                'estimate_confirmed' => true,
            ], $this->sales);
            self::fail('Tier 2 must require a reason');
        } catch (CreditGateException $e) {
            self::assertStringContainsString('reason', strtolower($e->getMessage()));
        }

        $result = $this->capture->capture([
            'party_id' => $partyId,
            'company_id' => $this->companyId,
            'product_id' => $productId,
            'order_qty_trucks' => 1,
            'proposed_order_value' => 100,
            'estimate_confirmed' => true,
            'rep_reason' => 'Customer needs this load today',
        ], $this->sales);

        self::assertSame(CreditGateService::STATUS_PENDING_DIRECTOR, $result['credit_gate']['credit_gate_status']);
        self::assertNotNull($result['override']);
        self::assertSame(CreditGateService::STATUS_PENDING_DIRECTOR, $result['orders'][0]['credit_gate_status']);
        self::assertSame('pending', $result['orders'][0]['status']);

        try {
            (new \App\Services\DispatchService())->createDispatch([
                'order_id' => (int)$result['orders'][0]['id'],
                'dispatch_date' => '2026-08-21',
                'dispatch_qty_trucks' => 1,
                'dispatched_by' => $this->admin['id'],
            ]);
            self::fail('Orders waiting for Director approval must not dispatch');
        } catch (\Exception $e) {
            self::assertStringContainsString('waiting for director credit approval', strtolower($e->getMessage()));
        }
    }

    public function testTier3CaptureBlocksDispatchUntilApproval(): void
    {
        $this->silenceOtherLedgerFeeds();
        $partyId = $this->createParty(1000.00);
        $this->putReceivable($partyId, 900.00);
        $productId = $this->createProduct();

        $result = $this->capture->capture([
            'party_id' => $partyId,
            'company_id' => $this->companyId,
            'product_id' => $productId,
            'order_qty_trucks' => 2,
            'proposed_order_value' => 300,
            'estimate_confirmed' => true,
            'rep_reason' => 'Urgent mill shutdown',
        ], $this->sales);

        self::assertSame(CreditGateService::STATUS_BLOCKED, $result['credit_gate']['credit_gate_status']);
        $orderId = (int)$result['orders'][0]['id'];

        $dispatch = new \App\Services\DispatchService();
        try {
            $dispatch->createDispatch([
                'order_id' => $orderId,
                'dispatch_date' => '2026-08-21',
                'dispatch_qty_trucks' => 1,
                'dispatched_by' => $this->admin['id'],
            ]);
            self::fail('Blocked orders must not dispatch');
        } catch (\Exception $e) {
            self::assertStringContainsString('waiting for director credit approval', strtolower($e->getMessage()));
        }

        $this->overrides->decide((int)$result['override']['id'], ['action' => 'approve'], $this->admin);
        $order = (new OrderService())->getOrderById($orderId);
        self::assertSame(CreditGateService::STATUS_CLEARED, $order->creditGateStatus);
    }

    public function testCapturePersistsTheLinkedDealOnTheOrder(): void
    {
        $this->silenceOtherLedgerFeeds();
        $partyId = $this->createParty(10000.00);
        $productId = $this->createProduct();
        $deal = (new \App\Services\DealService())->captureInquiry([
            'party_id' => $partyId,
            'source' => 'whatsapp',
            'grades' => 'J-11',
            'indicative_quantity_tonnes' => 40,
            'inquiry_date' => '2026-01-05',
        ], $this->admin);

        $result = $this->capture->capture([
            'party_id' => $partyId,
            'company_id' => $this->companyId,
            'product_id' => $productId,
            'order_qty_trucks' => 1,
            'proposed_order_value' => 50,
            'estimate_confirmed' => true,
            'deal_id' => (int)$deal['id'],
        ], $this->sales);

        $orderId = (int)$result['orders'][0]['id'];
        $row = $this->database->fetch('SELECT deal_id FROM orders WHERE id = ?', [$orderId]);
        self::assertSame((int)$deal['id'], (int)$row['deal_id']);
        self::assertSame((int)$deal['id'], (int)$result['orders'][0]['deal_id']);
    }

    public function testCaptureDoesNotCreateADeal(): void
    {
        $this->silenceOtherLedgerFeeds();
        $partyId = $this->createParty(10000.00);
        $productId = $this->createProduct();
        $before = (int)$this->database->fetch("SELECT COUNT(*) AS c FROM crm_deals WHERE party_id = ?", [$partyId])['c'];

        $this->capture->capture([
            'party_id' => $partyId,
            'company_id' => $this->companyId,
            'product_id' => $productId,
            'order_qty_trucks' => 1,
            'proposed_order_value' => 50,
            'estimate_confirmed' => true,
        ], $this->sales);

        $after = (int)$this->database->fetch("SELECT COUNT(*) AS c FROM crm_deals WHERE party_id = ?", [$partyId])['c'];
        self::assertSame($before, $after);
    }

    private function historyOrder(int $party, int $product, string $date, int $trucks = 1): int
    {
        $this->database->execute(
            "INSERT INTO orders (company_id, order_no, order_date, product_id, order_qty_trucks, party_id, created_by, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')",
            [$this->companyId, 'DO-' . $this->uniqueSuffix(), $date, $product, $trucks, $party, $this->admin['id']]
        );

        return (int)$this->database->lastInsertId();
    }

    private function dispatchRate(int $order, string $date, ?float $rate, string $status = 'active'): void
    {
        $this->database->execute(
            'INSERT INTO dispatches (order_id, dispatch_date, dispatch_qty_trucks, product_rate, status, dispatched_by)
             VALUES (?, ?, 1, ?, ?, ?)',
            [$order, $date, $rate, $status, $this->admin['id']]
        );
    }
}
