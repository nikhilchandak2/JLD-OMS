<?php

namespace Tests;

use App\Controllers\OrderController;
use App\Support\CompanyContext;

class OrderListingCreditTest extends DatabaseTestCase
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
            'user_email' => $actor['email'], 'user_role' => $actor['role'],
        ];
        $this->company = $this->createCompany();
        $this->party = $this->createParty();
        $this->product = $this->createProduct();
        CompanyContext::setActiveCompanyId($this->company);
    }

    public function testCreditFilterListsHoldAndDirectorOrdersWithoutChangingDispatchRules(): void
    {
        $cleared = $this->order('cleared');
        $hold = $this->order('blocked');
        $waiting = $this->order('pending_director');

        $all = $this->orders([]);
        self::assertEqualsCanonicalizing([$cleared, $hold, $waiting], array_column($all['data'], 'id'));
        self::assertSame('blocked', $this->row($all, $hold)['credit_gate_status']);

        $holds = $this->orders(['credit' => 'blocked']);
        self::assertSame([$hold], array_column($holds['data'], 'id'));
        self::assertSame(1, $holds['pagination']['total']);

        $directors = $this->orders(['credit' => 'pending_director', 'status' => 'pending,partial']);
        self::assertSame([$waiting], array_column($directors['data'], 'id'));

        [$status, $invalid] = $this->request([new OrderController(), 'index'], ['credit' => 'hold']);
        self::assertSame(400, $status);
        self::assertSame('Invalid credit status', $invalid['error'] ?? null);
    }

    private function order(string $gate): int
    {
        $this->database->execute(
            'INSERT INTO orders (company_id, order_no, order_date, product_id, order_qty_trucks,
                party_id, created_by, status, credit_gate_status)
             VALUES (?, ?, CURDATE(), ?, 3, ?, ?, ?, ?)',
            [$this->company, 'TST-' . $this->uniqueSuffix(), $this->product,
                $this->party, $_SESSION['user_id'], 'pending', $gate]
        );
        return (int)$this->database->lastInsertId();
    }

    private function orders(array $query): array
    {
        [$status, $response] = $this->request([new OrderController(), 'index'], $query + ['limit' => 20]);
        self::assertSame(200, $status);
        self::assertTrue($response['success'] ?? false, json_encode($response));
        return $response;
    }

    /** @return array{0:int,1:array} */
    private function request(callable $action, array $query): array
    {
        $previous = $_GET;
        $oldStatus = http_response_code();
        $_GET = $query;
        http_response_code(200);
        ob_start();
        try {
            $action();
            return [http_response_code() ?: 200, json_decode(ob_get_clean(), true, 512, JSON_THROW_ON_ERROR)];
        } finally {
            $_GET = $previous;
            http_response_code($oldStatus ?: 200);
        }
    }

    private function row(array $response, int $id): array
    {
        foreach ($response['data'] as $row) {
            if ((int)$row['id'] === $id) {
                return $row;
            }
        }
        self::fail('Missing order ' . $id);
    }
}
