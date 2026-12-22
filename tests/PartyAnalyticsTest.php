<?php

namespace Tests;

use App\Controllers\AnalyticsController;
use App\Controllers\PartyController;
use App\Support\CompanyContext;

class PartyAnalyticsTest extends DatabaseTestCase
{
    private int $company;
    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $actor = $this->createUser('view');
        $_SESSION = [
            'user_id' => $actor['id'], 'user_name' => 'Viewer',
            'user_email' => $actor['email'], 'user_role' => $actor['role'],
        ];
        $this->company = $this->createCompany();
        $this->product = $this->createProduct();
        CompanyContext::setActiveCompanyId($this->company);
    }

    public function testViewUsesOnlyAnalyticsAndCannotManageParties(): void
    {
        $user = ['role' => 'view'];
        $active_company = CompanyContext::getActiveCompany();
        ob_start();
        try {
            require __DIR__ . '/../templates/analytics-parties.php';
        } finally {
            $html = ob_get_clean();
        }
        self::assertStringContainsString('/api/analytics/parties', $html);
        foreach (['/api/parties', '/admin/parties', '/orders/new'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $html);
        }
        $this->request([new PartyController(), 'index'], [], 403);
        $party = $this->createParty();
        $this->order($party, '2026-01-01');
        $data = $this->analytics();
        self::assertSame([$party], array_column($data['parties'], 'id'));
        foreach (['parties', 'top_performers', 'top_parties'] as $key) {
            foreach (['phone', 'email', 'contact_person', 'credit_limit', 'address'] as $field) {
                self::assertArrayNotHasKey($field, $data[$key][0]);
            }
        }
    }

    public function testCompanyHistoryAndPeriodFiguresUseTheHeaderNotQueryCompany(): void
    {
        $other = $this->createCompany();
        $old = $this->createParty();
        $current = $this->createParty();
        $otherOnly = $this->createParty();
        $this->order($old, '2025-12-31');
        $this->order($old, '2026-01-15', 'pending', $other);
        $this->order($otherOnly, '2026-01-01', 'pending', $other);
        $this->order($current, '2025-12-31');
        $this->order($current, '2026-01-01', 'partial');
        $this->order($current, '2026-01-31', 'completed');
        $this->order($current, '2026-02-01');
        $this->order($this->createParty(), '2026-02-01');

        $data = $this->analytics(['company_id' => $other]);
        self::assertSame([$current, $old], array_column($data['parties'], 'id'));
        self::assertSame([2, 0], array_column($data['parties'], 'total_orders'));
        self::assertSame([6, 0], array_column($data['parties'], 'total_trucks'));
        self::assertSame([1, 0], array_column($data['parties'], 'pending_orders'));
        self::assertSame(['2026-01-31', null], array_column($data['parties'], 'last_order_date'));
        self::assertSame([
            'total_parties' => 2, 'active_parties' => 1, 'inactive_parties' => 1,
            'total_orders' => 2, 'total_trucks' => 6, 'pending_orders' => 1, 'avg_orders_per_party' => 1,
        ], $data['summary']);
        self::assertSame([$current], array_column($data['top_parties'], 'id'));
        self::assertSame(['high' => 0, 'one_to_four' => 1, 'inactive' => 1], $data['activity_distribution']);

        $day = $this->analytics(['start_date' => '2025-12-31', 'end_date' => '2025-12-31']);
        self::assertSame(2, $day['summary']['active_parties']);
        self::assertSame(2, $day['summary']['pending_orders']);
        CompanyContext::setActiveCompanyId($other);
        $switched = $this->analytics(['company_id' => $this->company]);
        self::assertEqualsCanonicalizing([$old, $otherOnly], array_column($switched['parties'], 'id'));
        self::assertSame(2, $switched['summary']['active_parties']);
        self::assertSame(0, $switched['summary']['inactive_parties']);
    }

    public function testActivityAppliesBeforePaginationAndAcrossAllCharts(): void
    {
        $high = $this->createParty();
        $regular = $this->createParty();
        $old = $this->createParty();
        $this->order($old, '2025-12-31');
        $this->order($regular, '2025-12-31');
        for ($i = 0; $i < 5; ++$i) {
            $this->order($high, '2026-01-10');
            if ($i < 4) {
                $this->order($regular, '2026-01-15');
            }
        }

        $filters = ['activity' => 'active', 'limit' => 1];
        $first = $this->analytics($filters);
        $second = $this->analytics($filters + ['offset' => 1]);
        self::assertSame([$high], array_column($first['parties'], 'id'));
        self::assertSame([$regular], array_column($second['parties'], 'id'));
        self::assertTrue($first['pagination']['has_more']);
        self::assertFalse($second['pagination']['has_more']);
        foreach ([$first, $second] as $page) {
            self::assertSame(2, $page['pagination']['total']);
            self::assertSame(9, $page['summary']['total_orders']);
            self::assertSame(27, $page['summary']['total_trucks']);
            self::assertSame(4.5, $page['summary']['avg_orders_per_party']);
            self::assertSame([$high, $regular], array_column($page['top_parties'], 'id'));
            self::assertSame([5, 4], array_column($page['top_performers'], 'total_orders'));
            self::assertSame(['high' => 1, 'one_to_four' => 1, 'inactive' => 0], $page['activity_distribution']);
        }

        $busy = $this->analytics(['activity' => 'high']);
        self::assertSame([$high], array_column($busy['parties'], 'id'));
        self::assertSame(5, $busy['summary']['total_orders']);
        self::assertSame([$high], array_column($busy['top_parties'], 'id'));
        self::assertSame(['high' => 1, 'one_to_four' => 0, 'inactive' => 0], $busy['activity_distribution']);

        $inactive = $this->analytics(['activity' => 'inactive']);
        self::assertSame([$old], array_column($inactive['parties'], 'id'));
        self::assertSame(0, $inactive['summary']['total_orders']);
        self::assertSame(1, $inactive['summary']['inactive_parties']);
        self::assertSame([], $inactive['top_parties']);
        self::assertSame([], $inactive['top_performers']);
        self::assertSame(['high' => 0, 'one_to_four' => 0, 'inactive' => 1], $inactive['activity_distribution']);

        $empty = $this->analytics(['activity' => 'high', 'start_date' => '2026-01-11']);
        self::assertSame([], $empty['parties']);
        self::assertSame(0, array_sum($empty['summary']));
        self::assertSame(0, array_sum($empty['activity_distribution']));
        self::assertFalse($empty['pagination']['has_more']);
    }

    public function testInvalidFiltersDoNotSilentlyChangeTheSelection(): void
    {
        foreach ([
            ['start_date' => '2026-02-30'], ['start_date' => '2026-02-01', 'end_date' => '2026-01-31'],
            ['end_date' => ''], ['activity' => 'unsupported'], ['offset' => -1], ['limit' => 0],
        ] as $query) {
            $response = $this->request([new AnalyticsController(), 'parties'], $query, 400);
            self::assertNotEmpty($response['error']);
        }
    }

    private function order(int $party, string $day, string $status = 'pending', ?int $company = null): void
    {
        $this->database->execute(
            'INSERT INTO orders (company_id, order_no, order_date, product_id, order_qty_trucks, party_id, created_by, status)
             VALUES (?, ?, ?, ?, 3, ?, ?, ?)',
            [$company ?? $this->company, 'TST-' . $this->uniqueSuffix(), $day, $this->product,
                $party, $_SESSION['user_id'], $status]
        );
    }

    private function analytics(array $query = []): array
    {
        $response = $this->request([new AnalyticsController(), 'parties'], $query + [
            'start_date' => '2026-01-01', 'end_date' => '2026-01-31',
        ], 200);
        self::assertTrue($response['success']);
        return $response['data'];
    }

    private function request(callable $action, array $query, int $expectedStatus): array
    {
        $previous = $_GET;
        $previousStatus = http_response_code() ?: 200;
        $_GET = $query;
        http_response_code(200);
        ob_start();
        try {
            $action();
            $status = http_response_code();
        } finally {
            $body = ob_get_clean();
            $_GET = $previous;
            http_response_code($previousStatus);
        }
        self::assertSame($expectedStatus, $status, $body);
        return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }
}
