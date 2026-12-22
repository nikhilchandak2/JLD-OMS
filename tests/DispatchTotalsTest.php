<?php

namespace Tests;

use App\Controllers\AnalyticsController;
use App\Services\DashboardService;
use App\Services\DispatchService;
use App\Services\DispatchTransferService;
use App\Services\OrderService;
use App\Services\ReportService;
use App\Support\CompanyContext;

class DispatchTotalsTest extends DatabaseTestCase
{
    public function testRejectedAndTransferredLoadsStayInHistoryButOnlyActiveLoadsCount(): void
    {
        $company = $this->createCompany();
        $actor = $this->createUser();
        $product = $this->createProduct();
        $date = date('Y-m-d');
        $orders = new OrderService();
        $makeOrder = fn() => $orders->createOrder([
            'party_id' => $this->createParty(100000), 'product_id' => $product, 'company_id' => $company,
            'order_qty_trucks' => 3, 'tons_per_truck' => 40, 'order_date' => $date,
            'created_by' => $actor['id'], 'priority' => 'urgent',
        ]);
        $source = $makeOrder();
        $target = $makeOrder();
        $dispatches = new DispatchService();
        $send = fn($weight) => $dispatches->createDispatch([
            'order_id' => $source->id, 'dispatch_date' => $date, 'dispatch_qty_trucks' => 1,
            'loading_weight_tons' => $weight, 'product_rate' => 100, 'dispatched_by' => $actor['id'],
            'busy_invoice_no' => 'INV-' . $this->uniqueSuffix(),
        ]);
        $send(40);
        $rejected = $send(20);
        $moved = $send(35);
        $transfers = new DispatchTransferService();
        $transfers->handleRejection($rejected->id, ['action' => 'replacement', 'issue_credit_note' => false], $actor['id']);
        $transfers->handleRejection($moved->id, [
            'action' => 'transfer', 'target_order_id' => $target->id, 'issue_credit_note' => false,
            'transfer_date' => $date,
        ], $actor['id']);

        $detail = $orders->getOrderById($source->id);
        self::assertCount(3, $detail->dispatches);
        self::assertSame(1, $detail->totalDispatched);
        self::assertSame(40.0, $detail->totalDispatchedWeight);
        self::assertSame(80.0, $detail->pendingWeightTons);
        self::assertSame(35.0, $orders->getOrderById($target->id)->totalDispatchedWeight);
        $filters = ['company_id' => $company, 'start_date' => $date, 'end_date' => $date];
        $rows = (new ReportService())->getPartywiseReport($filters);
        self::assertCount(2, $rows);
        self::assertEquals([1, 1], array_column($rows, 'dispatched_trucks'));
        self::assertEquals([2, 2], array_column($rows, 'pending_trucks'));

        $dashboard = new DashboardService();
        $data = $dashboard->getDashboardData($date, $date, $company);
        self::assertEquals(2, $data['product_totals'][0]['total_dispatched']);
        self::assertEquals(2, array_sum(array_column($data['company_totals'], 'total_dispatched')));
        self::assertSame(2, $data['summary']['dispatches']['total_trucks']);
        self::assertEquals(2, $dashboard->getCompanyTotals($date, $date, $company)[0]['total_dispatched']);
        $stats = $dashboard->getSummaryStats($company, true);
        self::assertSame(2, $stats['totals']['dispatches']);
        self::assertSame(2, $stats['recent_activity']['dispatches_last_7_days']);
        self::assertEquals([2, 2], array_column($stats['work']['dispatch']['orders'], 'remaining_trucks'));

        $_SESSION = ['user_role' => 'admin', 'user_id' => $actor['id'], 'user_email' => $actor['email'], 'user_name' => 'Test'];
        CompanyContext::setActiveCompanyId($company);
        $oldQuery = $_GET;
        $_GET = $filters;
        try {
            $pending = $this->analytics('pending');
            self::assertEquals(4, $pending['summary']['pending_trucks']);
            self::assertEquals([2, 2], array_column($pending['urgent_orders'], 'pending_trucks'));
            $results = $this->analytics('dispatches');
            self::assertEquals(2, $results['summary']['total_trucks']);
            self::assertEquals(2, $results['company_breakdown'][0]['count']);
            self::assertEquals(2, $results['daily_trend'][0]['count']);
        } finally {
            $_GET = $oldQuery;
        }
    }

    private function analytics(string $method): array
    {
        ob_start();
        try {
            (new AnalyticsController())->$method();
        } finally {
            $body = ob_get_clean();
        }
        $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($response['success'] ?? false, $body);
        return $response['data'];
    }
}
