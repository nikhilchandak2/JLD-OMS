<?php

namespace Tests;

use App\Controllers\DashboardController;
use App\Repositories\BusyDailyInvoiceRepository;
use App\Repositories\CreditOverrideRequestRepository;
use App\Repositories\OrderRepository;
use App\Services\CreditOverrideService;
use App\Services\DashboardService;
use App\Support\CompanyContext;

class DashboardWorkTest extends DatabaseTestCase
{
    private int $company;
    private int $party;
    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->createCompany();
        $this->party = $this->createParty();
        $this->product = $this->createProduct();
        $user = $this->createUser();
        $_SESSION = [
            'user_role' => 'admin', 'user_id' => $user['id'],
            'user_email' => $user['email'], 'user_name' => 'Test',
        ];
        CompanyContext::setActiveCompanyId($this->company);
    }

    public function testPreviewOrdersDueThenUrgentAndCountsTheWholeCompanyQueue(): void
    {
        $today = date('Y-m-d');
        $past = date('Y-m-d', strtotime('-2 days'));
        $future = date('Y-m-d', strtotime('+1 day'));
        $this->order($this->createCompany(), $today, $past);
        $this->order($this->company, $today, $past, 'completed');
        $this->order($this->company, $today, $past, 'pending', 'blocked');
        $this->order($this->company, $past, $past, 'pending', 'pending_director');
        for ($i = 0; $i < 4; $i++) {
            $this->order($this->company, $past, null);
        }
        $urgent = $this->order($this->company, $today, $future, 'pending', 'cleared', 'urgent');
        $due = $this->order($this->company, $today, $today);
        $late = $this->order($this->company, $past, $past, 'partial');
        $summary = $this->summary();
        $work = $summary['work'];
        self::assertSame($today, $work['date']);
        self::assertSame($this->company, $work['company_id']);
        self::assertSame(10, $summary['totals']['orders']);
        self::assertSame(9, $summary['pending']['orders']);
        self::assertSame(4, $work['orders_today']);
        $orders = new OrderRepository();
        self::assertSame($work['orders_today'], $orders->count([
            'start_date' => $today, 'end_date' => $today, 'company_id' => $this->company,
        ]));
        $queue = $work['dispatch'];
        self::assertSame(7, $queue['total']);
        self::assertCount($queue['total'], $orders->findDispatchQueue($this->company));
        self::assertCount(5, $queue['orders']);
        self::assertSame([$late, $due, $urgent], array_slice(array_column($queue['orders'], 'id'), 0, 3));
        self::assertArrayNotHasKey('party_outstanding', $queue['orders'][0]);
    }

    public function testReviewCountsMatchTheirScreensWithoutChangingApprovalOrInvoiceData(): void
    {
        $other = $this->createCompany();
        $invoices = new BusyDailyInvoiceRepository();
        foreach ([$this->company, $other, $other] as $company) {
            $invoices->upsert([
                'invoice_no' => $this->uniqueSuffix(), 'invoice_date' => '2026-01-02',
                'party_name' => 'Test', 'company_id' => $company, 'mapping_status' => 'error',
                'error_message' => BusyDailyInvoiceRepository::REVIEW_PREFIX . 'Test',
            ]);
        }
        $invoices->upsert([
            'invoice_no' => $this->uniqueSuffix(), 'invoice_date' => '2026-01-02',
            'party_name' => 'Test', 'company_id' => $this->company, 'mapping_status' => 'unmapped',
        ]);
        $requests = new CreditOverrideRequestRepository();
        $initial = $requests->countOpenApprovals();
        foreach ([[$this->company, 2, 'pending'], [$other, 3, 'call_requested'],
                  [$other, 3, 'approved'], [$this->company, 1, 'pending']] as [$company, $tier, $status]) {
            $id = $requests->create([
                'company_id' => $company, 'party_id' => $this->party, 'requested_at' => date('Y-m-d H:i:s'),
                'tier' => $tier, 'outstanding_breakdown' => '[]',
            ]);
            $this->database->execute('UPDATE credit_override_requests SET status = ? WHERE id = ?', [$status, $id]);
        }
        $queue = (new CreditOverrideService())->queue(['open_only' => true], ['role' => 'admin']);
        $total = count($queue['tier2']) + count($queue['tier3']);
        self::assertSame($initial + 2, $total);
        foreach ([$this->company => 1, $other => 2] as $company => $expected) {
            CompanyContext::setActiveCompanyId($company);
            $filters = ['company_id' => $company, 'mapping_status' => 'accounts_review'];
            $before = $invoices->findDaily($filters);
            $work = $this->summary()['work'];
            self::assertSame($expected, $work['invoice_review']);
            self::assertSame($before['total'], $work['invoice_review']);
            self::assertSame($total, $work['credit_approvals_all_companies']);
            self::assertSame($before, $invoices->findDaily($filters));
        }
        self::assertSame($queue, (new CreditOverrideService())->queue(['open_only' => true], ['role' => 'admin']));
    }

    public function testNoDetailWithoutAdminAndActiveCompany(): void
    {
        self::assertSame(['total' => 0, 'orders' => []], $this->summary()['work']['dispatch']);
        self::assertArrayNotHasKey('work', (new DashboardService())->getSummaryStats($this->company));
        $_SESSION['user_role'] = 'view';
        self::assertArrayNotHasKey('work', $this->summary());
        $_SESSION['user_role'] = 'admin';
        CompanyContext::clear();
        self::assertArrayNotHasKey('work', $this->summary());
    }

    private function order(int $company, string $date, ?string $schedule, string $status = 'pending',
                           string $gate = 'cleared', string $priority = 'normal'): int
    {
        $this->database->execute(
            'INSERT INTO orders (company_id, order_no, order_date, scheduled_dispatch_date, product_id,
                order_qty_trucks, party_id, created_by, status, credit_gate_status, priority)
             VALUES (?, ?, ?, ?, ?, 3, ?, ?, ?, ?, ?)',
            [$company, $this->uniqueSuffix(), $date, $schedule, $this->product,
                $this->party, $_SESSION['user_id'], $status, $gate, $priority]
        );
        return (int)$this->database->lastInsertId();
    }

    private function summary(): array
    {
        ob_start();
        try {
            (new DashboardController())->summary();
        } finally {
            $json = ob_get_clean();
        }
        $response = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($response['success'] ?? false, $json);
        return $response['data'];
    }
}
