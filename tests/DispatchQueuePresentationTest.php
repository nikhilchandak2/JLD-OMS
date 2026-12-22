<?php

namespace Tests;

use App\Controllers\DispatchController;
use App\Repositories\OrderRepository;
use App\Support\CompanyContext;

class DispatchQueuePresentationTest extends DatabaseTestCase
{
    private int $company;
    private int $party;
    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $actor = $this->createUser();
        $_SESSION = [
            'user_id' => $actor['id'], 'user_name' => 'Test',
            'user_email' => $actor['email'], 'user_role' => 'dispatch',
        ];
        $this->company = $this->createCompany();
        $this->party = $this->createParty();
        $this->product = $this->createProduct();
        CompanyContext::setActiveCompanyId($this->company);
    }

    public function testQueueHidesCreditHoldsAndKeepsUrgentOldestSort(): void
    {
        $cleared = $this->order('cleared', 'normal', '2026-12-01');
        $urgent = $this->order('cleared', 'urgent', '2026-12-10');
        $this->order('pending_director', 'urgent', '2026-12-10');
        $this->order('blocked', 'urgent', '2026-11-01');

        $rows = (new OrderRepository())->findDispatchQueue($this->company);
        self::assertSame([$urgent, $cleared], array_map('intval', array_column($rows, 'id')));
        self::assertSame('cleared', $rows[0]['credit_gate_status']);
        self::assertSame('cleared', $rows[1]['credit_gate_status']);
        self::assertArrayHasKey('party_outstanding', $rows[0]);
        self::assertEquals(
            (new \App\Services\CreditGateService())->outstandingByParty()[$this->party] ?? 0,
            $rows[0]['party_outstanding']
        );

        [$status, $payload] = $this->pending();
        self::assertSame(200, $status);
        self::assertSame([$urgent, $cleared], array_map('intval', array_column($payload['data']['orders'], 'id')));
        self::assertSame(2, $payload['data']['summary']['pending_orders']);
    }

    private function order(string $gate, string $priority, string $date): int
    {
        $this->database->execute(
            'INSERT INTO orders (company_id, order_no, order_date, product_id, order_qty_trucks,
                party_id, created_by, status, priority, credit_gate_status)
             VALUES (?, ?, ?, ?, 3, ?, ?, ?, ?, ?)',
            [$this->company, 'DQ-' . $this->uniqueSuffix(), $date, $this->product,
                $this->party, $_SESSION['user_id'], 'pending', $priority, $gate]
        );
        return (int)$this->database->lastInsertId();
    }

    /** @return array{0:int,1:array} */
    private function pending(): array
    {
        $oldStatus = http_response_code();
        http_response_code(200);
        ob_start();
        try {
            (new DispatchController())->pending();
            return [http_response_code() ?: 200, json_decode(ob_get_clean(), true, 512, JSON_THROW_ON_ERROR)];
        } finally {
            http_response_code($oldStatus ?: 200);
        }
    }
}
