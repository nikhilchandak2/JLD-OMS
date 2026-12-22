<?php

namespace Tests;

use App\Controllers\AnalyticsController;
use App\Controllers\OrderController;
use App\Support\CompanyContext;

class PendingAnalyticsTest extends DatabaseTestCase
{
    private int $company;
    private int $otherCompany;
    private int $party;
    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $actor = $this->createUser();
        $_SESSION = [
            'user_id' => $actor['id'], 'user_name' => 'Test',
            'user_email' => $actor['email'], 'user_role' => $actor['role'],
        ];
        $this->company = $this->createCompany();
        $this->otherCompany = $this->createCompany();
        $this->party = $this->createParty();
        $this->product = $this->createProduct();
        CompanyContext::setActiveCompanyId($this->company);
    }

    public function testPageCountCardsChartsAndUrgentListUseTheSameOpenOrders(): void
    {
        $today = $this->order(0, 'urgent');
        $partial = $this->order(7, 'urgent', 'partial');
        foreach (['active', 'rejected', 'transferred'] as $status) {
            $this->database->execute(
                'INSERT INTO dispatches (order_id, dispatch_date, dispatch_qty_trucks, status, loading_weight_tons, dispatched_by)
                 VALUES (?, CURDATE(), 1, ?, 40, ?)',
                [$partial, $status, $_SESSION['user_id']]
            );
        }
        $this->order(0, 'normal');
        $this->order(8, 'urgent');
        $completed = $this->order(0, 'urgent', 'completed');
        $other = $this->order(0, 'urgent', 'pending', $this->otherCompany);

        $filters = ['priority' => 'urgent', 'age' => 'week', 'company_id' => $this->otherCompany];
        $query = ['status' => 'pending,partial', 'limit' => 1] + $filters;
        $first = $this->orders($query);
        $second = $this->orders($query + ['offset' => 1]);
        self::assertSame([$today], array_column($first['data'], 'id'));
        self::assertSame([$partial], array_column($second['data'], 'id'));
        self::assertSame(2, $second['data'][0]['pending_trucks']);
        self::assertSame(2, $first['pagination']['total']);
        self::assertSame(2, $second['pagination']['total']);
        self::assertTrue($first['pagination']['has_more']);
        self::assertFalse($second['pagination']['has_more']);

        $data = $this->pending($filters + ['status' => 'completed']);
        self::assertEquals(2, $data['summary']['total_pending']);
        self::assertEquals(2, $data['summary']['urgent_pending']);
        self::assertEquals(5, $data['summary']['pending_trucks']);
        self::assertEquals(4, $data['summary']['avg_age']);
        self::assertEquals([['priority' => 'urgent', 'count' => 2]], $data['priority_breakdown']);
        self::assertEquals([
            ['company_name' => CompanyContext::getActiveCompany()['name'], 'count' => 2],
        ], $data['company_breakdown']);
        self::assertEquals([$partial, $today], array_column($data['urgent_orders'], 'id'));
        self::assertEquals([2, 3], array_column($data['urgent_orders'], 'pending_trucks'));

        self::assertSame([$completed], array_column($this->orders(['status' => 'completed'])['data'], 'id'));
        CompanyContext::setActiveCompanyId($this->otherCompany);
        self::assertSame([$other], array_column($this->orders(['status' => 'pending,partial'])['data'], 'id'));
        self::assertEquals([$other], array_column($this->pending([])['urgent_orders'], 'id'));
    }

    public function testAgeBoundariesNormalPriorityAndEmptyResults(): void
    {
        $today = $this->order(0, 'urgent');
        $month = $this->order(30, 'normal');
        $old = $this->order(31, 'urgent');
        $this->order(31, 'normal', 'completed');
        foreach ([
            [[], [$today, $month, $old]],
            [['age' => 'today'], [$today]],
            [['age' => 'month'], [$today, $month]],
            [['age' => 'old'], [$old]],
            [['priority' => 'normal'], [$month]],
            [['priority' => 'normal', 'age' => 'old'], []],
        ] as [$filters, $expected]) {
            $page = $this->orders(['status' => 'pending,partial'] + $filters);
            $data = $this->pending($filters);
            self::assertSame($expected, array_column($page['data'], 'id'));
            self::assertSame(count($expected), $page['pagination']['total']);
            self::assertEquals(count($expected), $data['summary']['total_pending']);
            self::assertEquals(3 * count($expected), $data['summary']['pending_trucks']);
            self::assertEquals(count($expected), array_sum(array_column($data['company_breakdown'], 'count')));
            self::assertEquals(count($expected), array_sum(array_column($data['priority_breakdown'], 'count')));
            if (isset($filters['priority'])) {
                self::assertSame([], $data['urgent_orders']);
                self::assertEquals(0, $data['summary']['urgent_pending']);
            }
        }
    }

    private function order(int $age, string $priority, string $status = 'pending', ?int $company = null): int
    {
        $this->database->execute(
            'INSERT INTO orders (company_id, order_no, order_date, product_id, order_qty_trucks, party_id, created_by, status, priority)
             VALUES (?, ?, CURDATE() - INTERVAL ? DAY, ?, 3, ?, ?, ?, ?)',
            [$company ?? $this->company, 'TST-' . $this->uniqueSuffix(), $age, $this->product,
                $this->party, $_SESSION['user_id'], $status, $priority]
        );
        return (int)$this->database->lastInsertId();
    }

    private function orders(array $query): array
    {
        return $this->request([new OrderController(), 'index'], $query);
    }

    private function pending(array $query): array
    {
        return $this->request([new AnalyticsController(), 'pending'], $query)['data'];
    }

    private function request(callable $action, array $query): array
    {
        $previous = $_GET;
        $_GET = $query;
        ob_start();
        try {
            $action();
        } finally {
            $body = ob_get_clean();
            $_GET = $previous;
        }
        $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($response['success'] ?? false, $body);
        return $response;
    }
}
