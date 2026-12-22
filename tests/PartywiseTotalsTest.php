<?php

namespace Tests;

use App\Controllers\ReportController;
use App\Services\ReportService;
use App\Support\CompanyContext;

class PartywiseTotalsTest extends DatabaseTestCase
{
    public function testGrandTotalsCoverBothPagesAndMatchTheUnpagedExport(): void
    {
        $company = $this->createCompany();
        $party = $this->createParty();
        $product = $this->createProduct();
        $actor = $this->createUser();
        $date = '2026-01-15';
        $_SESSION = [
            'user_id' => $actor['id'], 'user_name' => 'Test',
            'user_email' => $actor['email'], 'user_role' => $actor['role'],
        ];
        CompanyContext::setActiveCompanyId($company);

        $insertOrder = function (int $companyId, int $partyId, int $productId, string $day) use ($actor): string {
            $number = 'TST-' . $this->uniqueSuffix();
            $this->database->execute(
                "INSERT INTO orders (company_id, order_no, order_date, product_id, order_qty_trucks, party_id, created_by, status)
                 VALUES (?, ?, ?, ?, 1, ?, ?, 'pending')",
                [$companyId, $number, $day, $productId, $partyId, $actor['id']]
            );
            return $number;
        };

        // All sort keys except order ID tie. The oldest order goes on the second page.
        $numbers = [$insertOrder($company, $party, $product, $date)];
        $orderId = (int)$this->database->lastInsertId();
        foreach (['rejected', 'transferred', 'active'] as $status) {
            $this->database->execute(
                'INSERT INTO dispatches (order_id, dispatch_date, dispatch_qty_trucks, status, loading_weight_tons, dispatched_by)
                 VALUES (?, ?, 1, ?, 40, ?)',
                [$orderId, $date, $status, $actor['id']]
            );
        }
        for ($i = 1; $i < 51; ++$i) {
            $numbers[] = $insertOrder($company, $party, $product, $date);
        }
        $insertOrder($this->createCompany(), $party, $product, $date);
        $insertOrder($company, $this->createParty(), $product, $date);
        $insertOrder($company, $party, $this->createProduct(), $date);
        $insertOrder($company, $party, $product, '2026-01-16');

        $filters = ['start_date' => $date, 'end_date' => $date, 'party_id' => $party, 'product_id' => $product];
        $first = $this->page($filters + ['limit' => 50, 'offset' => 0]);
        $second = $this->page($filters + ['limit' => 50, 'offset' => 50]);
        self::assertCount(50, $first['data']);
        self::assertCount(1, $second['data']);
        self::assertTrue($first['pagination']['has_more']);
        self::assertFalse($second['pagination']['has_more']);
        foreach ([$first, $second] as $page) {
            self::assertSame(51, $page['pagination']['total']);
            self::assertSame([
                'order_count' => 51, 'ordered_trucks' => 51, 'dispatched_trucks' => 1, 'pending_trucks' => 50,
            ], $page['totals']);
        }
        $rows = array_merge($first['data'], $second['data']);
        self::assertSame(array_reverse($numbers), array_column($rows, 'order_no'));

        $service = new ReportService();
        $exportFilters = $filters + ['company_id' => $company];
        $export = $service->getPartywiseReport($exportFilters);
        self::assertSame($rows, $export);
        $sheet = $service->generateExcelReport($export, $exportFilters)->getSpreadsheet()->getActiveSheet();
        $last = $sheet->getHighestDataRow();
        self::assertSame('GRAND TOTAL', $sheet->getCell('A' . $last)->getValue());
        self::assertSame([[51, 1, 50]], $sheet->rangeToArray("E{$last}:G{$last}", null, false, false));

        $all = $this->page($filters + ['company_id' => 'all', 'limit' => 1]);
        self::assertSame(52, $all['totals']['ordered_trucks']);
    }

    public function testNoMatchesReturnZeroTotals(): void
    {
        $filters = ['company_id' => $this->createCompany(), 'start_date' => '2026-01-15', 'end_date' => '2026-01-15'];
        self::assertSame([
            'order_count' => 0, 'ordered_trucks' => 0, 'dispatched_trucks' => 0, 'pending_trucks' => 0,
        ], (new ReportService())->getPartywiseReportTotals($filters));
    }

    private function page(array $query): array
    {
        $previous = $_GET;
        $_GET = $query;
        ob_start();
        try {
            (new ReportController())->partywise();
        } finally {
            $body = ob_get_clean();
            $_GET = $previous;
        }
        $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($response['success'] ?? false, $body);
        return $response;
    }
}
