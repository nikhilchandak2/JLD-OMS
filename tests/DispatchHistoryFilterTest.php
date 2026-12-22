<?php

namespace Tests;

use App\Controllers\DispatchController;
use App\Services\OrderService;
use App\Support\CompanyContext;

class DispatchHistoryFilterTest extends DatabaseTestCase
{
    public function testHistoryCanFilterByOrderNumberWithoutChangingRecords(): void
    {
        $actor = $this->createUser();
        $_SESSION = [
            'user_id' => $actor['id'], 'user_name' => 'Test',
            'user_email' => $actor['email'], 'user_role' => 'dispatch',
        ];
        $company = $this->createCompany();
        CompanyContext::setActiveCompanyId($company);
        $orders = new OrderService();
        $first = $orders->createOrder([
            'company_id' => $company, 'party_id' => $this->createParty(),
            'product_id' => $this->createProduct(), 'created_by' => $actor['id'],
            'order_date' => '2026-12-01', 'order_qty_trucks' => 2, 'skip_credit_gate' => true,
        ]);
        $second = $orders->createOrder([
            'company_id' => $company, 'party_id' => $this->createParty(),
            'product_id' => $this->createProduct(), 'created_by' => $actor['id'],
            'order_date' => '2026-12-02', 'order_qty_trucks' => 2, 'skip_credit_gate' => true,
        ]);
        $this->database->execute(
            'INSERT INTO dispatches (order_id, dispatch_date, dispatch_qty_trucks, dispatched_by, status)
             VALUES (?, ?, 1, ?, ?), (?, ?, 1, ?, ?)',
            [$first->id, '2026-12-03', $actor['id'], 'active',
             $second->id, '2026-12-03', $actor['id'], 'active']
        );

        $matched = $this->history(['order_no' => $first->orderNo, 'start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        self::assertSame([$first->orderNo], array_column($matched['data'], 'order_no'));
        self::assertSame(1, $matched['pagination']['total']);

        $missing = $this->history(['order_no' => 'NO-SUCH-ORDER', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        self::assertSame([], $missing['data']);
        self::assertSame(0, $missing['pagination']['total']);
    }

    /** @return array<string,mixed> */
    private function history(array $query): array
    {
        $previous = $_GET;
        $oldStatus = http_response_code();
        $_GET = $query + ['limit' => 20];
        http_response_code(200);
        ob_start();
        try {
            (new DispatchController())->index();
            $payload = json_decode(ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(200, http_response_code() ?: 200);
            self::assertTrue($payload['success'] ?? false, json_encode($payload));
            return $payload;
        } finally {
            $_GET = $previous;
            http_response_code($oldStatus ?: 200);
        }
    }
}
