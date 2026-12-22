<?php

namespace App\Services;

use App\Core\Database;
use App\Models\Order;
use App\Repositories\OrderRepository;
use App\Repositories\PartyRepository;
use App\Repositories\ProductRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\DispatchRepository;
use App\Repositories\BusyDailyInvoiceRepository;
use App\Support\CompanyContext;
use App\Support\DispatchSchema;
use App\Support\IndianDate;
use App\Support\OrderSchema;

class BusyIntegrationService
{
    private const REVIEW = BusyDailyInvoiceRepository::REVIEW_PREFIX;
    private const OTHER_COMPANY = self::REVIEW . 'Matching order belongs to another company. Check the invoice company before remapping.';
    private const INACTIVE = self::REVIEW . 'Invoice links to an inactive dispatch. Check rejection or transfer history.';

    private Database $database;
    private OrderRepository $orderRepository;
    private PartyRepository $partyRepository;
    private ProductRepository $productRepository;
    private CompanyRepository $companyRepository;
    private DispatchRepository $dispatchRepository;
    private BusyDailyInvoiceRepository $busyDailyInvoiceRepository;
    private DispatchService $dispatchService;
    private OrderService $orderService;

    /** @var array<int, list<Order>> open pending/partial orders keyed by company_id */
    private array $openOrdersByCompanyCache = [];

    /** @var array<string, string>|null party pattern => preferred company name */
    private ?array $autoOrderPartyPatterns = null;

    public function __construct()
    {
        $this->database = new Database();
        $this->orderRepository = new OrderRepository();
        $this->partyRepository = new PartyRepository();
        $this->productRepository = new ProductRepository();
        $this->companyRepository = new CompanyRepository();
        $this->dispatchRepository = new DispatchRepository();
        $this->busyDailyInvoiceRepository = new BusyDailyInvoiceRepository();
        $this->dispatchService = new DispatchService();
        $this->orderService = new OrderService();
    }

    /**
     * Process one Busy invoice and create or update the linked dispatch.
     * Matches open portal orders FIFO (oldest first); never deletes or replaces orders.
     * Unmatched invoices are still saved to busy_daily_invoices (mapping_status=unmapped).
     *
     * @return array{action: string, invoice_no: string, party_name: string, mapping_status: string, order_id?: int, order_no?: string, dispatch_id?: int}
     */
    public function processInvoice(array $invoiceData, ?int $processedByUserId = null, ?int $defaultCompanyId = null): array
    {
        $logId = $this->logWebhookData($invoiceData, 'processing');

        try {
            $this->validateInvoiceData($invoiceData);
            $mapped = $this->mapInvoiceData($invoiceData);
            $companyId = $this->resolveCompanyId($mapped, $defaultCompanyId);
            $mapped['company_id'] = $companyId;
            // Invoice numbers are globally unique. Never replace another company's ledger entry.
            $stored = $this->busyDailyInvoicesTableExists()
                ? $this->busyDailyInvoiceRepository->findByInvoiceNo($mapped['invoice_no']) : null;
            if (!empty($stored['company_id']) && (int)$stored['company_id'] !== $companyId) {
                throw new \RuntimeException(self::REVIEW . 'Invoice number already recorded under another company. Existing record unchanged.');
            }
            $review = null;
            try {
                $link = $this->existingInvoiceLink($mapped);
                $order = $link['order'] ?? $this->findMatchingOrder($mapped, $companyId);
            } catch (\DomainException $conflict) {
                if (!empty($stored['order_id']) && $conflict->getMessage() !== self::INACTIVE) {
                    throw $conflict; // Preserve existing mappings on conflicting uploads.
                }
                $order = null;
                $review = $conflict->getMessage();
            }

            if (!$order) {
                if ($review === null && str_starts_with((string)($stored['error_message'] ?? ''), self::REVIEW)) {
                    $review = $stored['error_message'];
                }
                $billingHint = OrderSchema::hasBillingPartyColumns()
                    ? ' For bill-to-another-party orders, Busy Party Name may match billing or delivery party; product and remaining trucks must also match.'
                    : '';
                $message = $review ?? 'No matching pending order found for billed-to "' . $mapped['party_name'] .
                    '", product "' . $mapped['product_name'] . '".'
                    . ' Check company, product, remaining trucks, and party on the order.'
                    . $billingHint;

                $dailyId = $this->upsertDailyInvoiceRecord($mapped, $companyId, 'unmapped', $message, null, null, $processedByUserId);
                $this->updateWebhookLog($logId, 'error', $message);

                return [
                    'action' => 'unmapped',
                    'mapping_status' => 'unmapped',
                    'invoice_no' => $mapped['invoice_no'],
                    'party_name' => $mapped['party_name'],
                    'product_name' => $mapped['product_name'],
                    'invoice_date' => $mapped['invoice_date'],
                    'dispatch_qty' => $mapped['quantity'],
                    'daily_invoice_id' => $dailyId,
                    'error' => $message,
                ];
            }

            $result = $this->upsertDispatchFromInvoice($order, $mapped, $processedByUserId);
            unset($this->openOrdersByCompanyCache[$companyId]);
            $this->upsertDailyInvoiceRecord(
                $mapped,
                $companyId,
                'mapped',
                null,
                (int)$result['order_id'],
                (int)$result['dispatch_id'],
                $processedByUserId
            );
            $this->updateWebhookLog($logId, 'success', null);

            return array_merge($result, ['mapping_status' => 'mapped']);
        } catch (\Throwable $e) {
            $this->updateWebhookLog($logId, 'error', $e->getMessage());
            $this->trySaveDailyInvoiceOnError($invoiceData, $defaultCompanyId, $e->getMessage(), $processedByUserId);
            throw $e;
        }
    }

    /**
     * @param array<int, array<string, mixed>> $invoices
     */
    public function processInvoicesBatch(array $invoices, ?int $processedByUserId = null, ?int $defaultCompanyId = null): array
    {
        $details = [];
        foreach ($invoices as $invoiceData) {
            $invoiceNo = (string)($invoiceData['invoice_no'] ?? 'unknown');
            try {
                $result = $this->processInvoice($invoiceData, $processedByUserId, $defaultCompanyId);
                $status = ($result['mapping_status'] ?? '') === 'unmapped' ? 'unmapped' : 'success';
                $details[] = array_merge(['status' => $status, 'invoice_no' => $invoiceNo], $result);
            } catch (\Throwable $e) {
                $details[] = [
                    'status' => 'error',
                    'invoice_no' => $invoiceNo,
                    'error' => $e->getMessage(),
                ];
            }
        }

        $unmappedNos = array_values(array_filter(array_map(
            static fn($d) => (($d['status'] ?? '') === 'unmapped') ? (string)($d['invoice_no'] ?? '') : '',
            $details
        )));

        $auto = ['orders_created' => 0, 'mapped' => 0, 'details' => []];
        if ($unmappedNos !== []) {
            $auto = $this->autoCreateOrdersFromAllowlistedUnmapped(
                ['invoice_nos' => $unmappedNos],
                $processedByUserId
            );
            if (($auto['mapped'] ?? 0) > 0) {
                $mappedNos = [];
                foreach ($auto['details'] as $row) {
                    if (($row['status'] ?? '') === 'mapped') {
                        $mappedNos[(string)$row['invoice_no']] = $row;
                    }
                }
                foreach ($details as &$detail) {
                    $no = (string)($detail['invoice_no'] ?? '');
                    if (isset($mappedNos[$no])) {
                        $detail = array_merge($detail, $mappedNos[$no], [
                            'status' => 'success',
                            'mapping_status' => 'mapped',
                            'action' => 'auto_order',
                        ]);
                    }
                }
                unset($detail);
            }
        }

        return [
            'processed' => count($details),
            'successful' => count(array_filter($details, fn($r) => $r['status'] === 'success')),
            'unmapped' => count(array_filter($details, fn($r) => $r['status'] === 'unmapped')),
            'failed' => count(array_filter($details, fn($r) => $r['status'] === 'error')),
            'auto_orders_created' => (int)($auto['orders_created'] ?? 0),
            'auto_mapped' => (int)($auto['mapped'] ?? 0),
            'details' => $details,
        ];
    }

    /**
     * List Busy invoices for the daily dispatches page (mapped + unmapped).
     *
     * @param array<string, mixed> $filters
     * @return array{rows: list<array<string, mixed>>, total: int, summary: array<string, int|float>, pagination: array<string, int>}
     */
    public function listDailyInvoices(array $filters): array
    {
        if (!$this->busyDailyInvoicesTableExists()) {
            throw new \RuntimeException(
                'Daily invoices table is missing. Run: php scripts/migrate.php'
            );
        }

        $result = $this->busyDailyInvoiceRepository->findDaily($filters);
        $limit = isset($filters['limit']) ? (int)$filters['limit'] : count($result['rows']);
        $offset = isset($filters['offset']) ? (int)$filters['offset'] : 0;

        return [
            'rows' => array_map([$this, 'formatDailyInvoiceRow'], $result['rows']),
            'total' => $result['total'],
            'summary' => $result['summary'],
            'pagination' => [
                'total' => $result['total'],
                'limit' => $limit,
                'offset' => $offset,
            ],
        ];
    }

    /**
     * Re-run order matching for previously unmapped / error Busy invoices
     * (e.g. orders created after the CSV was uploaded).
     *
     * @param array<string, mixed> $filters
     * @return array{processed: int, mapped: int, still_unmapped: int, failed: int, details: list<array<string, mixed>>}
     */
    public function remapUnmappedInvoices(array $filters, ?int $processedByUserId = null): array
    {
        if (!$this->busyDailyInvoicesTableExists()) {
            throw new \RuntimeException(
                'Daily invoices table is missing. Run: php scripts/migrate.php'
            );
        }

        // The HTTP controller sets the request timeout. Do not cap the calling CLI process.
        $this->openOrdersByCompanyCache = [];

        if (!isset($filters['limit'])) {
            $filters['limit'] = 75;
        }

        $rows = $this->busyDailyInvoiceRepository->findRemapCandidates($filters);
        $batchLimit = (int)$filters['limit'];
        $details = [];
        $explainBudget = 3;

        foreach ($rows as $row) {
            $invoiceNo = (string)($row['invoice_no'] ?? '');
            $rowId = (int)($row['id'] ?? 0);
            $mapped = [];

            try {
                $mapped = $this->mapDailyRowForRemap($row);
                $relinked = $this->relinkDailyInvoiceIfDispatchExists($mapped, $processedByUserId);
                if ($relinked !== null) {
                    $details[] = $relinked;
                    continue;
                }

                $companyId = $mapped['company_id'];
                $order = $this->findMatchingOrder($mapped, $companyId);
                if (!$order) {
                    if (str_starts_with((string)($row['error_message'] ?? ''), self::REVIEW)) {
                        $reason = $row['error_message'];
                    } elseif ($explainBudget > 0) {
                        $reason = $this->explainNoMatch($mapped);
                        $explainBudget--;
                    } else {
                        $reason = 'No matching pending order for billed-to "'
                            . ($mapped['party_name'] ?? '') . '", product "'
                            . ($mapped['product_name'] ?? '') . '".';
                    }
                    $this->busyDailyInvoiceRepository->ensureStillUnmapped($rowId, $reason);
                    $details[] = [
                        'status' => 'unmapped',
                        'invoice_no' => $invoiceNo,
                        'mapping_status' => 'unmapped',
                        'error' => $reason,
                    ];
                    continue;
                }

                $result = $this->upsertDispatchFromInvoice($order, $mapped, $processedByUserId);
                $this->upsertDailyInvoiceRecord(
                    $mapped,
                    $companyId,
                    'mapped',
                    null,
                    (int)$result['order_id'],
                    (int)$result['dispatch_id'],
                    $processedByUserId
                );
                // Capacity changed — refresh that company's open-order cache
                unset($this->openOrdersByCompanyCache[$companyId]);

                $details[] = array_merge([
                    'status' => 'mapped',
                    'invoice_no' => $invoiceNo,
                    'mapping_status' => 'mapped',
                ], $result);
            } catch (\Throwable $e) {
                // Never flip a stored ledger row to error / never delete — leave as-is.
                $this->busyDailyInvoiceRepository->ensureStillUnmapped($rowId, $e->getMessage());
                $details[] = [
                    'status' => 'unmapped',
                    'invoice_no' => $invoiceNo,
                    'mapping_status' => 'unmapped',
                    'error' => $e->getMessage(),
                ];
            }
        }

        $this->openOrdersByCompanyCache = [];

        // Only auto-create for invoices still unmapped in THIS batch (avoid a second full ledger scan).
        $stillUnmappedNos = array_values(array_filter(array_map(
            static fn($d) => (($d['status'] ?? '') === 'unmapped') ? (string)($d['invoice_no'] ?? '') : '',
            $details
        )));

        $auto = ['orders_created' => 0, 'mapped' => 0, 'details' => []];
        if ($stillUnmappedNos !== []) {
            $auto = $this->autoCreateOrdersFromAllowlistedUnmapped(
                ['invoice_nos' => $stillUnmappedNos, 'limit' => count($stillUnmappedNos)],
                $processedByUserId
            );
            if (($auto['mapped'] ?? 0) > 0) {
                $mappedNos = [];
                foreach ($auto['details'] as $row) {
                    if (($row['status'] ?? '') === 'mapped') {
                        $mappedNos[(string)$row['invoice_no']] = $row;
                    }
                }
                foreach ($details as &$detail) {
                    $no = (string)($detail['invoice_no'] ?? '');
                    if (isset($mappedNos[$no])) {
                        $detail = array_merge($detail, $mappedNos[$no], [
                            'status' => 'mapped',
                            'mapping_status' => 'mapped',
                            'auto_order' => true,
                        ]);
                        unset($mappedNos[$no]);
                    }
                }
                unset($detail);
                foreach ($mappedNos as $row) {
                    $details[] = $row;
                }
            }
        }

        $hasMore = count($rows) >= $batchLimit;
        $lastId = 0;
        foreach ($rows as $row) {
            $lastId = max($lastId, (int)($row['id'] ?? 0));
        }

        return [
            'processed' => count($details),
            'mapped' => count(array_filter($details, fn($r) => $r['status'] === 'mapped')),
            'still_unmapped' => count(array_filter($details, fn($r) => $r['status'] === 'unmapped')),
            'failed' => 0,
            'auto_orders_created' => (int)($auto['orders_created'] ?? 0),
            'auto_mapped' => (int)($auto['mapped'] ?? 0),
            'batch_limit' => $batchLimit,
            'has_more' => $hasMore,
            'next_after_id' => $lastId > 0 ? $lastId : null,
            'details' => $details,
        ];
    }

    /**
     * Open orders the operator can attach to one unmapped Busy invoice.
     *
     * @return array{invoice: array<string, mixed>, orders: list<array<string, mixed>>}
     */
    public function listManualMapOrders(int $invoiceId, ?string $search = null, ?int $activeCompanyId = null): array
    {
        $invoice = $this->requireOpenInvoice($invoiceId, $activeCompanyId);
        $mapped = $this->mapDailyRowForRemap($invoice);
        $companyId = $mapped['company_id'] > 0 ? $mapped['company_id'] : (int)($activeCompanyId ?? 0);
        if ($companyId <= 0) {
            throw new \RuntimeException(self::REVIEW . 'Select a company for this invoice.');
        }

        $needle = strtolower(trim((string)$search));
        $quantity = (int)$mapped['quantity'];
        $orders = [];
        foreach ($this->getOpenOrdersForCompany($companyId) as $order) {
            $remaining = max(0, (int)$order->orderQtyTrucks - (int)$order->totalDispatched);
            $haystack = strtolower($order->orderNo . ' ' . $order->partyName . ' ' . $order->productName . ' ' . $order->billingPartyName);
            if ($needle !== '' && !str_contains($haystack, $needle)) {
                continue;
            }
            $partyMatch = $this->invoicePartyMatchesOrder($order, $mapped['party_name']);
            $productMatch = $this->invoiceProductMatchesOrder($order, $mapped['product_name']);
            $creditHold = !$order->creditAllowsDispatch();
            $orders[] = [
                'id' => (int)$order->id,
                'order_no' => $order->orderNo,
                'party_name' => $order->partyName,
                'billing_party_name' => $order->billingPartyName,
                'product_name' => $order->productName,
                'remaining_trucks' => $remaining,
                'status' => $order->status,
                'credit_gate_status' => $order->creditGateStatus,
                'party_match' => $partyMatch,
                'product_match' => $productMatch,
                'can_map' => $remaining >= $quantity && !$creditHold,
                'block_reason' => $creditHold
                    ? 'Waiting for Director approval. Dispatch cannot start yet.'
                    : ($remaining < $quantity ? 'Not enough trucks left on this order.' : null),
            ];
        }

        usort($orders, static function (array $left, array $right): int {
            $leftScore = ((int)$left['party_match'] * 2) + (int)$left['product_match'];
            $rightScore = ((int)$right['party_match'] * 2) + (int)$right['product_match'];
            return $rightScore <=> $leftScore ?: strcmp($left['order_no'], $right['order_no']);
        });

        return [
            'invoice' => [
                'id' => (int)$invoice['id'],
                'invoice_no' => $mapped['invoice_no'],
                'invoice_date' => $mapped['invoice_date'],
                'party_name' => $mapped['party_name'],
                'product_name' => $mapped['product_name'],
                'quantity_trucks' => $quantity,
                'company_id' => $companyId,
            ],
            'orders' => array_slice($orders, 0, 50),
        ];
    }

    /**
     * Attach one unmapped Busy invoice to the order the operator chose.
     *
     * @return array<string, mixed>
     */
    public function mapInvoiceToOrder(int $invoiceId, int $orderId, ?int $processedByUserId = null, bool $confirmMismatch = false, ?int $activeCompanyId = null): array
    {
        $invoice = $this->requireOpenInvoice($invoiceId, $activeCompanyId);
        $mapped = $this->mapDailyRowForRemap($invoice);
        $mapped['remarks'] = 'Manually mapped from Busy invoice #' . $mapped['invoice_no'];
        if ($mapped['company_id'] <= 0) {
            $mapped['company_id'] = (int)($activeCompanyId ?? 0);
        }
        if ($mapped['company_id'] <= 0) {
            throw new \RuntimeException(self::REVIEW . 'Select a company for this invoice.');
        }
        $storedRate = $invoice['product_rate'] ?? null;
        if ($storedRate === null || $storedRate === '' || (float)$storedRate <= 0) {
            throw new \InvalidArgumentException('This invoice has no rate, so it cannot be mapped.');
        }
        $mapped['product_rate'] = (float)$storedRate;

        $order = $this->orderRepository->findById($orderId);
        if (!$order) {
            throw new \InvalidArgumentException('Choose an order to map this invoice.');
        }
        if ((int)$order->companyId !== (int)$mapped['company_id']) {
            throw new \DomainException(self::OTHER_COMPANY);
        }
        if (!$order->creditAllowsDispatch()) {
            throw new \InvalidArgumentException(
                'Order ' . $order->orderNo . ' is waiting for Director approval. Dispatch cannot start yet.'
            );
        }

        $partyMatch = $this->invoicePartyMatchesOrder($order, $mapped['party_name']);
        $productMatch = $this->invoiceProductMatchesOrder($order, $mapped['product_name']);
        if ((!$partyMatch || !$productMatch) && !$confirmMismatch) {
            throw new \InvalidArgumentException(
                'Invoice party or product does not match this order. Confirm the mismatch to map it.'
            );
        }

        $this->database->beginTransaction();
        try {
            $existing = $this->dispatchRepository->findByBusyInvoiceNo($mapped['invoice_no']);
            if ($existing) {
                if (DispatchSchema::hasDispatchStatusColumn()
                    && strtolower((string)($existing->status ?? 'active')) !== 'active') {
                    throw new \DomainException(self::INACTIVE);
                }
                if ((int)$existing->orderId !== (int)$order->id) {
                    throw new \RuntimeException(
                        'Invoice ' . $mapped['invoice_no'] . ' is already linked to order ' . $existing->orderNo
                    );
                }
            }

            $result = $this->upsertDispatchFromInvoice($order, $mapped, $processedByUserId, false);
            $this->upsertDailyInvoiceRecord(
                $mapped,
                (int)$mapped['company_id'],
                'mapped',
                null,
                (int)$result['order_id'],
                (int)$result['dispatch_id'],
                $processedByUserId
            );
            unset($this->openOrdersByCompanyCache[(int)$mapped['company_id']]);
            $this->database->commit();
        } catch (\Throwable $e) {
            $this->database->rollback();
            throw $e;
        }

        return array_merge($result, [
            'mapping_status' => 'mapped',
            'status' => 'mapped',
            'manual' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requireOpenInvoice(int $invoiceId, ?int $activeCompanyId): array
    {
        if (!$this->busyDailyInvoicesTableExists()) {
            throw new \RuntimeException(
                'Daily invoices table is missing. Run: php scripts/migrate.php'
            );
        }
        $invoice = $this->busyDailyInvoiceRepository->findById($invoiceId);
        if (!$invoice) {
            throw new \InvalidArgumentException('Invoice not found.');
        }
        $invoiceCompany = (int)($invoice['company_id'] ?? 0);
        if ($activeCompanyId !== null && $activeCompanyId > 0 && $invoiceCompany > 0 && $invoiceCompany !== $activeCompanyId) {
            throw new \DomainException('This invoice belongs to another company.');
        }
        $status = (string)($invoice['mapping_status'] ?? 'unmapped');
        $orderId = (int)($invoice['order_id'] ?? 0);
        if ($status === 'mapped' && $orderId > 0) {
            throw new \InvalidArgumentException('This invoice is already mapped to an order.');
        }
        return $invoice;
    }

    private function invoiceProductMatchesOrder(Order $order, string $invoiceProduct): bool
    {
        $invoiceProduct = trim($invoiceProduct);
        if ($invoiceProduct === '') {
            return false;
        }
        $product = $this->findProductByName($invoiceProduct);
        if ($product && (int)$order->productId === (int)$product->id) {
            return true;
        }
        return $this->productNamesLooselyMatch($invoiceProduct, (string)$order->productName);
    }

    /**
     * For allowlisted parties (see config/busy_auto_order_parties.php): when Busy invoices
     * remain unmapped, reuse a same-day order if one already exists (expand qty if needed),
     * otherwise create one pending order and map them. Never creates a second order for the
     * same company + party + product + invoice date.
     *
     * @param array<string, mixed> $filters Same shape as findRemapCandidates filters
     * @return array{orders_created: int, mapped: int, skipped: int, details: list<array<string, mixed>>}
     */
    public function autoCreateOrdersFromAllowlistedUnmapped(array $filters, ?int $processedByUserId = null): array
    {
        if (!$this->busyDailyInvoicesTableExists()) {
            return ['orders_created' => 0, 'mapped' => 0, 'skipped' => 0, 'details' => []];
        }

        $rows = $this->busyDailyInvoiceRepository->findRemapCandidates($filters);
        $eligible = [];
        $details = [];
        $mappedCount = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $partyName = trim((string)($row['party_name'] ?? ''));
            if ($partyName === '' || !$this->isAutoOrderAllowlistedParty($partyName)) {
                continue;
            }

            if (str_starts_with((string)($row['error_message'] ?? ''), self::REVIEW)) {
                $skipped++;
                continue;
            }
            $mapped = $this->mapDailyRowForRemap($row);
            try {
                $relinked = $this->relinkDailyInvoiceIfDispatchExists($mapped, $processedByUserId);
                if (!$relinked && $this->findMatchingOrder($mapped, $mapped['company_id'])) {
                    // Leave existing eligible orders to Remap instead of creating duplicates.
                    $skipped++;
                    continue;
                }
            } catch (\DomainException $conflict) {
                $this->busyDailyInvoiceRepository->ensureStillUnmapped((int)$row['id'], $conflict->getMessage());
                $skipped++;
                continue;
            }
            if ($relinked !== null) {
                $mappedCount++;
                $details[] = $relinked;
                continue;
            }

            $eligible[] = $row;
        }

        if ($eligible === []) {
            return [
                'orders_created' => 0,
                'mapped' => $mappedCount,
                'skipped' => $skipped,
                'details' => $details,
            ];
        }

        /** @var array<string, array<string, mixed>> $groups */
        $groups = [];
        foreach ($eligible as $row) {
            $mapped = $this->mapDailyRowForRemap($row);
            $party = $this->findPartyByName($mapped['party_name']);
            $product = $this->findProductByName($mapped['product_name']);
            if (!$party || !$product) {
                $skipped++;
                continue;
            }

            $companyId = $mapped['company_id'];

            $key = $companyId . '|' . (int)$party->id . '|' . (int)$product->id . '|' . substr((string)$mapped['invoice_date'], 0, 10);
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'company_id' => $companyId,
                    'party_id' => (int)$party->id,
                    'party_name' => (string)$party->name,
                    'product_id' => (int)$product->id,
                    'product_name' => (string)$product->name,
                    'invoice_date' => substr((string)$mapped['invoice_date'], 0, 10),
                    'rows' => [],
                    'mapped_rows' => [],
                ];
            }
            $groups[$key]['rows'][] = $row;
            $groups[$key]['mapped_rows'][] = $mapped;
        }

        $ordersCreated = 0;
        $userId = $processedByUserId ?? 1;

        foreach ($groups as $group) {
            $qty = 0;
            foreach ($group['mapped_rows'] as $m) {
                $qty += max(1, (int)($m['quantity'] ?? 1));
            }
            if ($qty <= 0) {
                continue;
            }

            try {
                $existing = $this->findSameDayOrderForAutoMap(
                    (int)$group['company_id'],
                    (int)$group['party_id'],
                    (int)$group['product_id'],
                    (string)$group['invoice_date']
                );
                $reused = $existing !== null;
                if ($existing) {
                    $order = $this->ensureAutoOrderHasCapacity($existing, $qty);
                } else {
                    $order = $this->orderService->createOrder([
                        'company_id' => $group['company_id'],
                        'party_id' => $group['party_id'],
                        'product_id' => $group['product_id'],
                        'order_date' => $group['invoice_date'],
                        'order_qty_trucks' => $qty,
                        'created_by' => $userId,
                        'created_by_role' => 'admin',
                        'priority' => 'normal',
                        'bill_to_other_party' => false,
                        'skip_credit_gate' => true,
                    ]);
                    $ordersCreated++;
                }
                unset($this->openOrdersByCompanyCache[$group['company_id']]);

                $order = $this->orderRepository->findById((int)$order->id) ?? $order;
                $orderLabel = $reused ? 'existing order' : 'auto-order';

                foreach ($group['mapped_rows'] as $mappedInvoice) {
                    $invoiceNo = (string)$mappedInvoice['invoice_no'];
                    try {
                        $already = $this->relinkDailyInvoiceIfDispatchExists($mappedInvoice, $userId);
                        if ($already !== null) {
                            $mappedCount++;
                            $details[] = $already;
                            continue;
                        }

                        $mappedInvoice['remarks'] = $reused
                            ? 'Auto-mapped to existing same-day order ' . $order->orderNo
                            : 'Auto-mapped after order created from Busy unmapped invoices';
                        $result = $this->upsertDispatchFromInvoice($order, $mappedInvoice, $userId);
                        $this->upsertDailyInvoiceRecord(
                            $mappedInvoice,
                            $group['company_id'],
                            'mapped',
                            null,
                            (int)$result['order_id'],
                            (int)$result['dispatch_id'],
                            $userId
                        );
                        $order = $this->orderRepository->findById((int)$order->id) ?? $order;
                        $mappedCount++;
                        $details[] = array_merge([
                            'status' => 'mapped',
                            'mapping_status' => 'mapped',
                            'auto_order' => !$reused,
                            'invoice_no' => $invoiceNo,
                        ], $result);
                    } catch (\Throwable $e) {
                        $details[] = [
                            'status' => 'unmapped',
                            'mapping_status' => 'unmapped',
                            'invoice_no' => $invoiceNo,
                            'error' => 'Map to ' . $orderLabel . ' ' . $order->orderNo . ' failed: ' . $e->getMessage(),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                foreach ($group['mapped_rows'] as $mappedInvoice) {
                    $details[] = [
                        'status' => 'unmapped',
                        'mapping_status' => 'unmapped',
                        'invoice_no' => (string)$mappedInvoice['invoice_no'],
                        'error' => 'Auto-order create failed: ' . $e->getMessage(),
                    ];
                }
            }
        }

        $this->openOrdersByCompanyCache = [];

        return [
            'orders_created' => $ordersCreated,
            'mapped' => $mappedCount,
            'skipped' => $skipped,
            'details' => $details,
        ];
    }

    /** @return array{order:Order, dispatch:\App\Models\Dispatch}|null */
    private function existingInvoiceLink(array $mapped): ?array
    {
        if ($mapped['company_id'] <= 0) {
            throw new \DomainException(self::REVIEW . 'Confirm the invoice company before matching.');
        }

        $existing = $this->dispatchRepository->findByBusyInvoiceNo($mapped['invoice_no']);
        if (!$existing) {
            return null;
        }
        if (DispatchSchema::hasDispatchStatusColumn()
            && strtolower((string)($existing->status ?? 'active')) !== 'active') {
            throw new \DomainException(self::INACTIVE);
        }

        $order = $this->orderRepository->findById((int)$existing->orderId);
        if (!$order || (int)$order->companyId !== $mapped['company_id']) {
            throw new \DomainException(self::OTHER_COMPANY);
        }
        if (!$this->invoicePartyMatchesOrder($order, $mapped['party_name'])) {
            throw new \DomainException(self::REVIEW . 'Invoice party differs from the linked dispatch.');
        }
        return ['order' => $order, 'dispatch' => $existing];
    }

    /**
     * If this Busy invoice already has an active dispatch, point the daily ledger at that
     * order instead of treating the row as unmapped (which would auto-create a duplicate).
     *
     * @param array<string, mixed> $mapped
     * @return array<string, mixed>|null
     */
    private function relinkDailyInvoiceIfDispatchExists(array $mapped, ?int $uploadedBy): ?array
    {
        $invoiceNo = trim((string)($mapped['invoice_no'] ?? ''));
        if ($invoiceNo === '') {
            return null;
        }

        $link = $this->existingInvoiceLink($mapped);
        if (!$link) {
            return null;
        }
        $order = $link['order'];
        $existing = $link['dispatch'];

        $this->upsertDailyInvoiceRecord(
            $mapped,
            (int)$order->companyId,
            'mapped',
            null,
            (int)$order->id,
            (int)$existing->id,
            $uploadedBy
        );

        return [
            'status' => 'mapped',
            'mapping_status' => 'mapped',
            'action' => 'relinked',
            'auto_order' => false,
            'invoice_no' => $invoiceNo,
            'order_id' => (int)$order->id,
            'order_no' => $order->orderNo,
            'dispatch_id' => (int)$existing->id,
            'party_name' => $order->partyName,
            'dispatch_qty' => (int)$existing->dispatchQtyTrucks,
        ];
    }

    /**
     * One order per company + party + product + date for allowlisted auto-map.
     * Prefers pending/partial, then any existing order (including completed).
     */
    private function findSameDayOrderForAutoMap(
        int $companyId,
        int $partyId,
        int $productId,
        string $orderDate
    ): ?Order {
        $orderDate = substr(trim($orderDate), 0, 10);
        if ($companyId <= 0 || $partyId <= 0 || $productId <= 0 || $orderDate === '') {
            return null;
        }

        $row = $this->database->fetch(
            "SELECT o.id
             FROM orders o
             WHERE o.company_id = ?
               AND o.party_id = ?
               AND o.product_id = ?
               AND o.order_date = ?
             ORDER BY CASE WHEN o.status IN ('pending', 'partial') THEN 0 ELSE 1 END,
                      o.id ASC
             LIMIT 1",
            [$companyId, $partyId, $productId, $orderDate]
        );
        if (!$row) {
            return null;
        }

        return $this->orderRepository->findById((int)$row['id']);
    }

    /** Increase truck qty on an existing auto-map order so remaining invoices can attach. */
    private function ensureAutoOrderHasCapacity(Order $order, int $neededTrucks): Order
    {
        $neededTrucks = max(1, $neededTrucks);
        $remaining = max(0, (int)$order->orderQtyTrucks - (int)$order->totalDispatched);
        if ($remaining >= $neededTrucks) {
            return $order;
        }

        $newQty = (int)$order->totalDispatched + $neededTrucks;
        $order->orderQtyTrucks = $newQty;
        if (strtolower((string)$order->orderQtyMode) !== 'weight') {
            $tons = (float)$order->tonsPerTruck;
            if ($tons <= 0) {
                $tons = 40.0;
            }
            $order->orderWeightTons = round($newQty * $tons, 3);
        }
        $this->orderRepository->update($order);
        $this->orderService->updateOrderStatus((int)$order->id);

        return $this->orderRepository->findById((int)$order->id) ?? $order;
    }

    /**
     * One-click repair: move allowlisted-party orders that sit under the wrong company
     * (e.g. Sneha under JL Daga Mines / JLDMM) to the configured company (Jaichand / JLD).
     * Keeps dispatches; reassigns order_no to the target company's series; updates Busy daily rows.
     *
     * @return array{moved: int, skipped: int, details: list<array<string, mixed>>}
     */
    public function fixMisfiledAllowlistOrders(?int $processedByUserId = null): array
    {
        $details = [];
        $moved = 0;
        $skipped = 0;

        if ($this->getAutoOrderPartyMap() === []) {
            return ['moved' => 0, 'skipped' => 0, 'details' => []];
        }

        $parties = $this->partyRepository->findAll();
        foreach ($parties as $party) {
            if (!$this->isAutoOrderAllowlistedParty((string)$party->name)) {
                continue;
            }

            $correctCompanyId = $this->resolveAllowlistCompanyId((string)$party->name);
            if ($correctCompanyId <= 0) {
                $skipped++;
                $details[] = [
                    'status' => 'skipped',
                    'party_name' => $party->name,
                    'error' => 'No company resolved for allowlist entry (check order_prefix JLD on Jaichand).',
                ];
                continue;
            }

            $wrongOrders = $this->database->fetchAll(
                'SELECT id, order_no, company_id, party_id, order_date, status
                 FROM orders
                 WHERE party_id = ? AND company_id <> ?
                 ORDER BY order_date ASC, id ASC',
                [(int)$party->id, $correctCompanyId]
            );

            foreach ($wrongOrders as $row) {
                $orderId = (int)$row['id'];
                $oldCompanyId = (int)$row['company_id'];
                $oldNo = (string)$row['order_no'];

                try {
                    $this->database->beginTransaction();

                    // Free unique order_no, then assign target-company number
                    $tempNo = '__FIX_' . $orderId . '_' . time();
                    $this->database->execute(
                        'UPDATE orders SET order_no = ?, company_id = ? WHERE id = ?',
                        [$tempNo, $correctCompanyId, $orderId]
                    );

                    $newNo = $this->orderRepository->generateOrderNumber($correctCompanyId);
                    $this->database->execute(
                        'UPDATE orders SET order_no = ? WHERE id = ?',
                        [$newNo, $orderId]
                    );

                    if ($this->busyDailyInvoicesTableExists()) {
                        $this->database->execute(
                            'UPDATE busy_daily_invoices SET company_id = ? WHERE order_id = ?',
                            [$correctCompanyId, $orderId]
                        );
                    }

                    $this->database->commit();
                    unset($this->openOrdersByCompanyCache[$oldCompanyId], $this->openOrdersByCompanyCache[$correctCompanyId]);

                    $moved++;
                    $details[] = [
                        'status' => 'moved',
                        'order_id' => $orderId,
                        'party_name' => $party->name,
                        'old_order_no' => $oldNo,
                        'new_order_no' => $newNo,
                        'old_company_id' => $oldCompanyId,
                        'new_company_id' => $correctCompanyId,
                    ];
                } catch (\Throwable $e) {
                    try {
                        $this->database->rollback();
                    } catch (\Throwable $ignored) {
                    }
                    $skipped++;
                    $details[] = [
                        'status' => 'error',
                        'order_id' => $orderId,
                        'party_name' => $party->name,
                        'old_order_no' => $oldNo,
                        'error' => $e->getMessage(),
                    ];
                }
            }
        }

        return [
            'moved' => $moved,
            'skipped' => $skipped,
            'details' => $details,
        ];
    }

    /**
     * @return array<string, string> party pattern => preferred company name (may be '')
     */
    private function getAutoOrderPartyMap(): array
    {
        if ($this->autoOrderPartyPatterns !== null) {
            return $this->autoOrderPartyPatterns;
        }

        $path = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'busy_auto_order_parties.php';
        $map = [];
        if (is_file($path)) {
            $loaded = require $path;
            if (is_array($loaded)) {
                foreach ($loaded as $key => $value) {
                    // Support ["Party"] and ["Party" => "Company Name"]
                    if (is_int($key)) {
                        $party = trim((string)$value);
                        $company = '';
                    } else {
                        $party = trim((string)$key);
                        $company = trim((string)$value);
                    }
                    if ($party !== '') {
                        $map[$party] = $company;
                    }
                }
            }
        }
        $this->autoOrderPartyPatterns = $map;
        return $map;
    }

    private function isAutoOrderAllowlistedParty(string $partyName): bool
    {
        return $this->matchAutoOrderAllowlistEntry($partyName) !== null;
    }

    /**
     * @return array{party: string, company: string}|null
     */
    private function matchAutoOrderAllowlistEntry(string $partyName): ?array
    {
        $normalized = $this->normalizePartyName($partyName);
        if ($normalized === '') {
            return null;
        }
        foreach ($this->getAutoOrderPartyMap() as $pattern => $company) {
            $p = $this->normalizePartyName($pattern);
            if ($p === '') {
                continue;
            }
            if ($normalized === $p || str_contains($normalized, $p) || str_contains($p, $normalized)) {
                return ['party' => $pattern, 'company' => $company];
            }
        }
        return null;
    }

    private function resolveAllowlistCompanyId(string $partyName): int
    {
        $entry = $this->matchAutoOrderAllowlistEntry($partyName);
        $wanted = trim((string)($entry['company'] ?? ''));
        if ($wanted === '') {
            return 0;
        }

        $wantedUpper = strtoupper($wanted);
        $companies = $this->companyRepository->findAll();

        // 1) Exact order_prefix (config uses JLD / JLDMM / JLDMPL) — never substring
        foreach ($companies as $company) {
            $prefix = strtoupper(trim((string)$company->orderPrefix));
            if ($prefix !== '' && $prefix === $wantedUpper) {
                return (int)$company->id;
            }
        }

        // 2) Exact normalized company name (no str_contains — avoids JLD vs JLDMM mixups)
        $normalizedWanted = $this->normalizePartyName($wanted);
        if ($normalizedWanted !== '') {
            foreach ($companies as $company) {
                if ($this->normalizePartyName($company->name) === $normalizedWanted) {
                    return (int)$company->id;
                }
            }
        }

        // 3) Exact company code
        foreach ($companies as $company) {
            if (strcasecmp(trim($company->code), $wanted) === 0) {
                return (int)$company->id;
            }
        }

        return 0;
    }

    /**
     * Build processable invoice fields from a stored daily row without strict import validation.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function mapDailyRowForRemap(array $row): array
    {
        $rate = $row['product_rate'] !== null && $row['product_rate'] !== ''
            ? (float)$row['product_rate']
            : 0.0;

        return [
            'invoice_no' => trim((string)$row['invoice_no']),
            'company_id' => (int)($row['company_id'] ?? 0),
            'invoice_date' => (string)$row['invoice_date'],
            'party_name' => trim((string)$row['party_name']),
            'product_name' => trim((string)($row['product_name'] ?? '')),
            'product_rate' => $rate > 0 ? $rate : 0.01,
            'quantity' => max(1, (int)($row['quantity_trucks'] ?? 1)),
            'loading_weight_tons' => $row['loading_weight_tons'] !== null && $row['loading_weight_tons'] !== ''
                ? (float)$row['loading_weight_tons']
                : null,
            'vehicle_no' => !empty($row['vehicle_no']) ? trim((string)$row['vehicle_no']) : null,
            'rawana_no' => !empty($row['rawana_no']) ? trim((string)$row['rawana_no']) : null,
            'eway_bill_no' => !empty($row['eway_bill_no']) ? trim((string)$row['eway_bill_no']) : null,
            'order_no' => !empty($row['order_no_from_invoice']) ? trim((string)$row['order_no_from_invoice']) : null,
            'remarks' => 'Remapped from Busy daily invoice #' . trim((string)$row['invoice_no']),
        ];
    }

    /** @deprecated Use processInvoice() */
    public function processInvoiceWebhook(array $invoiceData): array
    {
        return $this->processInvoice($invoiceData, null, CompanyContext::getActiveCompanyId());
    }

    public function syncInvoicesManually(array $filters): array
    {
        throw new \RuntimeException(
            'Manual Busy sync is not a live invoice path. Upload the Busy CSV or PDF from Dispatch, or upload the daily dispatch file on Data feeds.'
        );
    }

    public function getIntegrationStatus(): array
    {
        if (!\App\Support\TableSchema::hasTable('busy_webhook_logs')) {
            return [
                'status' => 'inert',
                'inert_reason' => 'Ledger ingestion is batch-only by design. POST /api/busy/webhook returns 410 and does not write busy_webhook_logs.',
                'last_30_days' => [
                    'total_webhooks' => 0,
                    'successful' => 0,
                    'failed' => 0,
                    'last_webhook' => null,
                ],
                'webhook_url' => $this->getWebhookUrl(),
                'upload_endpoint' => '/data-feeds',
                'authentication' => 'Webhook is inert. Use session-authenticated /data-feeds for ledger and dispatch files.',
            ];
        }

        $sql = "
            SELECT 
                COUNT(*) as total_webhooks,
                COUNT(CASE WHEN status = 'success' THEN 1 END) as successful,
                COUNT(CASE WHEN status = 'error' THEN 1 END) as failed,
                MAX(created_at) as last_webhook
            FROM busy_webhook_logs 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ";

        $stats = $this->database->fetch($sql) ?: [
            'total_webhooks' => 0,
            'successful' => 0,
            'failed' => 0,
            'last_webhook' => null,
        ];

        return [
            // INERT (B1): webhook is not a live ledger path. Batch ingest is /data-feeds.
            'status' => 'inert',
            'inert_reason' => 'Ledger ingestion is batch-only by design. POST /api/busy/webhook returns 410 and does not write busy_webhook_logs.',
            'last_30_days' => $stats,
            'webhook_url' => $this->getWebhookUrl(),
            'upload_endpoint' => '/data-feeds',
            'authentication' => 'Webhook is inert. Use session-authenticated /data-feeds for ledger and dispatch files.',
        ];
    }

    public function getRecentLogs(int $limit = 50): array
    {
        if (!\App\Support\TableSchema::hasTable('busy_webhook_logs')) {
            return [];
        }
        $limit = max(1, min($limit, 500));
        $sql = "
            SELECT id, invoice_no, status, error_message, processed_at, created_at
            FROM busy_webhook_logs
            ORDER BY id DESC
            LIMIT ?
        ";
        return $this->database->fetchAll($sql, [$limit]);
    }

    private function validateInvoiceData(array $data): void
    {
        $required = ['invoice_no', 'invoice_date', 'party_name', 'product_name', 'product_rate'];
        $missing = [];
        foreach ($required as $field) {
            if (!isset($data[$field]) || $data[$field] === '' || $data[$field] === null) {
                $missing[] = $field;
            }
        }
        if (!empty($missing)) {
            throw new \InvalidArgumentException('Missing required fields: ' . implode(', ', $missing));
        }

        $qty = isset($data['quantity']) ? (int)$data['quantity'] : 1;
        if ($qty <= 0) {
            throw new \InvalidArgumentException('Quantity (trucks) must be a positive number');
        }

        if (!is_numeric($data['product_rate']) || (float)$data['product_rate'] <= 0) {
            throw new \InvalidArgumentException('Product rate per ton must be a positive number');
        }

        if (!$this->isValidDate((string)$data['invoice_date'])) {
            throw new \InvalidArgumentException('Invalid invoice date format. Expected DD/MM/YYYY or YYYY-MM-DD');
        }
    }

    private function mapInvoiceData(array $invoiceData): array
    {
        return [
            'invoice_no' => trim((string)$invoiceData['invoice_no']),
            'invoice_date' => IndianDate::toStorage((string)$invoiceData['invoice_date']),
            'party_name' => trim((string)$invoiceData['party_name']),
            'product_name' => trim((string)$invoiceData['product_name']),
            'quantity' => max(1, (int)($invoiceData['quantity'] ?? 1)),
            'product_rate' => (float)$invoiceData['product_rate'],
            'loading_weight_tons' => isset($invoiceData['loading_weight_tons']) && $invoiceData['loading_weight_tons'] !== ''
                ? (float)$invoiceData['loading_weight_tons']
                : null,
            'order_no' => !empty($invoiceData['order_no']) ? trim((string)$invoiceData['order_no']) : null,
            'vehicle_no' => !empty($invoiceData['vehicle_no']) ? trim((string)$invoiceData['vehicle_no']) : null,
            'rawana_no' => !empty($invoiceData['rawana_no']) ? trim((string)$invoiceData['rawana_no']) : null,
            'eway_bill_no' => !empty($invoiceData['eway_bill_no']) ? trim((string)$invoiceData['eway_bill_no']) : null,
            'company_name' => !empty($invoiceData['company_name']) ? trim((string)$invoiceData['company_name']) : null,
            'remarks' => $invoiceData['remarks'] ?? ('Imported from Busy invoice #' . $invoiceData['invoice_no']),
        ];
    }

    /**
     * @param array<string, mixed> $mapped
     */
    private function upsertDailyInvoiceRecord(
        array $mapped,
        ?int $companyId,
        string $mappingStatus,
        ?string $errorMessage,
        ?int $orderId,
        ?int $dispatchId,
        ?int $uploadedBy
    ): int {
        if (!$this->busyDailyInvoicesTableExists()) {
            return 0;
        }

        return $this->busyDailyInvoiceRepository->upsert([
            'invoice_no' => $mapped['invoice_no'],
            'invoice_date' => $mapped['invoice_date'],
            'party_name' => $mapped['party_name'],
            'product_name' => $mapped['product_name'] ?? null,
            'product_rate' => $mapped['product_rate'] ?? null,
            'quantity_trucks' => $mapped['quantity'] ?? 1,
            'loading_weight_tons' => $mapped['loading_weight_tons'] ?? null,
            'vehicle_no' => $mapped['vehicle_no'] ?? null,
            'rawana_no' => $mapped['rawana_no'] ?? null,
            'eway_bill_no' => $mapped['eway_bill_no'] ?? null,
            'order_no_from_invoice' => $mapped['order_no'] ?? null,
            'company_id' => $companyId,
            'order_id' => $orderId,
            'dispatch_id' => $dispatchId,
            'mapping_status' => $mappingStatus,
            'error_message' => $errorMessage,
            'uploaded_by' => $uploadedBy,
        ]);
    }

    /**
     * Persist a failed invoice row when possible so it still appears on the daily page.
     *
     * @param array<string, mixed> $invoiceData
     */
    private function trySaveDailyInvoiceOnError(
        array $invoiceData,
        ?int $defaultCompanyId,
        string $errorMessage,
        ?int $uploadedBy
    ): void {
        try {
            if (!$this->busyDailyInvoicesTableExists()) {
                return;
            }
            $invoiceNo = trim((string)($invoiceData['invoice_no'] ?? ''));
            $invoiceDate = trim((string)($invoiceData['invoice_date'] ?? ''));
            $partyName = trim((string)($invoiceData['party_name'] ?? ''));
            if ($invoiceNo === '' || $invoiceDate === '' || $partyName === '' || !$this->isValidDate($invoiceDate)) {
                return;
            }
            if ($this->busyDailyInvoiceRepository->findByInvoiceNo($invoiceNo)) {
                return; // A failed repeat upload must not erase the original invoice or links.
            }

            $mapped = [
                'invoice_no' => $invoiceNo,
                'invoice_date' => IndianDate::toStorage($invoiceDate),
                'party_name' => $partyName,
                'product_name' => trim((string)($invoiceData['product_name'] ?? '')),
                'product_rate' => isset($invoiceData['product_rate']) && is_numeric($invoiceData['product_rate'])
                    ? (float)$invoiceData['product_rate']
                    : null,
                'quantity' => max(1, (int)($invoiceData['quantity'] ?? 1)),
                'loading_weight_tons' => isset($invoiceData['loading_weight_tons']) && $invoiceData['loading_weight_tons'] !== ''
                    ? (float)$invoiceData['loading_weight_tons']
                    : null,
                'vehicle_no' => !empty($invoiceData['vehicle_no']) ? trim((string)$invoiceData['vehicle_no']) : null,
                'rawana_no' => !empty($invoiceData['rawana_no']) ? trim((string)$invoiceData['rawana_no']) : null,
                'eway_bill_no' => !empty($invoiceData['eway_bill_no']) ? trim((string)$invoiceData['eway_bill_no']) : null,
                'order_no' => !empty($invoiceData['order_no']) ? trim((string)$invoiceData['order_no']) : null,
            ];

            $companyId = null;
            try {
                $companyId = $this->resolveCompanyId(
                    array_merge($mapped, [
                        'company_name' => !empty($invoiceData['company_name'])
                            ? trim((string)$invoiceData['company_name'])
                            : null,
                    ]),
                    $defaultCompanyId
                );
            } catch (\Throwable $ignored) {
                // Ambiguous company names must not become eligible for automatic remapping.
                $companyId = null;
            }

            $this->upsertDailyInvoiceRecord($mapped, $companyId, 'error', $errorMessage, null, null, $uploadedBy);
        } catch (\Throwable $ignored) {
            // Never mask the original processing error
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatDailyInvoiceRow(array $row): array
    {
        $status = (string)($row['mapping_status'] ?? 'unmapped');
        $orderId = $row['order_id'] !== null && (int)$row['order_id'] > 0 ? (int)$row['order_id'] : null;
        if ($status === 'mapped' && $orderId === null) {
            $status = 'unmapped';
        }
        $isMapped = $status === 'mapped' && $orderId !== null;
        return [
            'id' => (int)$row['id'],
            'invoice_no' => $row['invoice_no'],
            'invoice_date' => $row['invoice_date'],
            'party_name' => $row['party_name'],
            'product_name' => $row['product_name'],
            'product_rate' => $row['product_rate'] !== null ? (float)$row['product_rate'] : null,
            'quantity_trucks' => (int)$row['quantity_trucks'],
            'loading_weight_tons' => $row['loading_weight_tons'] !== null ? (float)$row['loading_weight_tons'] : null,
            'vehicle_no' => $row['vehicle_no'],
            'rawana_no' => $row['rawana_no'] ?? null,
            'eway_bill_no' => $row['eway_bill_no'] ?? null,
            'order_no_from_invoice' => $row['order_no_from_invoice'],
            'company_id' => $row['company_id'] !== null ? (int)$row['company_id'] : null,
            'company_name' => $row['company_name'] ?? null,
            'order_id' => $orderId,
            'order_no' => $row['order_no'] ?? null,
            'dispatch_id' => $row['dispatch_id'] !== null ? (int)$row['dispatch_id'] : null,
            'mapping_status' => $status,
            'is_mapped' => $isMapped,
            'mapping_label' => $isMapped
                ? 'Mapped to order'
                : ($status === 'error' ? 'Import error' : 'Dispatch not mapped to any order'),
            'error_message' => $row['error_message'],
            'uploaded_by_name' => $row['uploaded_by_name'] ?? null,
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    private function busyDailyInvoicesTableExists(): bool
    {
        static $exists = null;
        if ($exists !== null) {
            return $exists;
        }
        $row = $this->database->fetch(
            "SELECT COUNT(*) AS c FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = 'busy_daily_invoices'"
        );
        $exists = ((int)($row['c'] ?? 0)) > 0;
        return $exists;
    }

    private function resolveCompanyId(array $data, ?int $defaultCompanyId): int
    {
        if (!empty($data['company_name'])) {
            $name = trim($data['company_name']);
            $matches = [];
            foreach ($this->companyRepository->findActive() as $company) {
                foreach ([$company->name, $company->code, $company->orderPrefix] as $label) {
                    if (strcasecmp(trim((string)$label), $name) === 0) {
                        $matches[(int)$company->id] = true;
                    }
                }
            }
            if (count($matches) !== 1) {
                throw new \RuntimeException(self::REVIEW . 'Invoice company name is unknown or ambiguous.');
            }
            return (int)array_key_first($matches);
        }

        if ($defaultCompanyId !== null && $defaultCompanyId > 0) {
            return $defaultCompanyId;
        }

        $active = CompanyContext::getActiveCompanyId();
        if ($active !== null && $active > 0) {
            return $active;
        }

        throw new \RuntimeException(self::REVIEW . 'Select a company for this invoice.');
    }

    /**
     * Match a Busy invoice to an open portal order.
     *
     * Billed-to on the invoice must match:
     *   - order party (normal), OR
     *   - order billing party when "Bill to another party" is on (e.g. Acecon order, Icon invoice).
     * Product must also match. Among matches, FIFO (oldest order_date / id).
     */
    private function findMatchingOrder(array $data, int $companyId): ?Order
    {
        if (!empty($data['order_no'])) {
            $explicit = $this->orderRepository->findByOrderNo($data['order_no']);
            if ($explicit && (int)$explicit->companyId !== $companyId) {
                throw new \DomainException(self::OTHER_COMPANY);
            }
            if ($explicit) {
                if (!$this->invoicePartyMatchesOrder($explicit, $data['party_name'])) {
                    throw new \DomainException(self::REVIEW . 'Invoice party differs from the specified order.');
                }
                $this->assertOrderCanReceiveInvoice($explicit);
                return $explicit;
            }
        }
        $matched = $this->findMatchingOrderForCompany($data, $companyId);
        if ($matched) {
            $this->assertOrderCanReceiveInvoice($matched);
            return $matched;
        }

        $configured = $this->resolveAllowlistCompanyId($data['party_name']);
        if ($configured > 0 && $configured !== $companyId) {
            throw new \DomainException(self::REVIEW . 'Auto-order company differs from the invoice company.');
        }
        // A match elsewhere is a review signal, never permission to dispatch there.
        foreach ($this->companyRepository->findAll() as $company) {
            $cid = (int)$company->id;
            if ($cid === $companyId) {
                continue;
            }
            $matched = $this->findMatchingOrderForCompany($data, $cid);
            if ($matched) {
                throw new \DomainException(self::OTHER_COMPANY);
            }
        }

        return null;
    }

    private function assertOrderCanReceiveInvoice(Order $order): void
    {
        if (!$order->creditAllowsDispatch()) {
            throw new \DomainException(
                'Matching order ' . $order->orderNo . ' is waiting for Director approval. Dispatch cannot start yet.'
            );
        }
    }

    private function findMatchingOrderForCompany(array $data, int $companyId): ?Order
    {
        $invoiceDate = (string)($data['invoice_date'] ?? '');
        $invoiceProduct = trim((string)($data['product_name'] ?? ''));
        $invoicePartyName = trim((string)($data['party_name'] ?? ''));
        $quantity = (int)$data['quantity'];

        if ($invoiceProduct === '' || $invoicePartyName === '') {
            return null;
        }

        // Open orders for this company with capacity; filter by billed-to (delivery or billing party).
        // Prefer orders whose order_date is on/before the invoice (FIFO), but still allow
        // later-created orders — remap exists exactly for "order after CSV upload".
        $dateOk = [];
        $dateFallback = [];
        foreach ($this->getOpenOrdersForCompany($companyId) as $order) {
            $remaining = max(0, (int)$order->orderQtyTrucks - (int)$order->totalDispatched);
            if ($remaining < $quantity) {
                continue;
            }
            if (!$this->invoicePartyMatchesOrder($order, $invoicePartyName)) {
                continue;
            }
            if ($this->orderEligibleForInvoiceDate($order, $invoiceDate)) {
                $dateOk[] = $order;
            } else {
                $dateFallback[] = $order;
            }
        }

        foreach ([$dateOk, $dateFallback] as $pendingOrders) {
            if ($pendingOrders === []) {
                continue;
            }

            // Icon invoice on Acecon delivery order — prefer bill-to billing party matches first.
            $pools = [$this->preferBillingPartyMatches($pendingOrders, $invoicePartyName), $pendingOrders];
            foreach ($pools as $pool) {
                $matched = $this->pickOrderByProduct($pool, $invoiceProduct);
                if ($matched) {
                    return $matched;
                }
            }
        }

        return null;
    }

    /**
     * When Busy billed-to matches an order's billing party (bill-to another party),
     * prefer those orders over delivery-party-only matches.
     *
     * @param list<Order> $pendingOrders
     * @return list<Order>
     */
    private function preferBillingPartyMatches(array $pendingOrders, string $invoicePartyName): array
    {
        $billingMatched = array_values(array_filter(
            $pendingOrders,
            fn(Order $order) => $this->invoicePartyMatchesBillingParty($order, $invoicePartyName)
        ));

        return $billingMatched !== [] ? $billingMatched : $pendingOrders;
    }

    /**
     * Among party-matched open orders (oldest-first), pick by product id then loose name.
     * If only one open order remains for this billed-to party, use it (product labels often differ slightly).
     *
     * @param list<Order> $pendingOrders
     */
    private function pickOrderByProduct(array $pendingOrders, string $invoiceProduct): ?Order
    {
        $product = $this->findProductByName($invoiceProduct);

        if ($product) {
            foreach ($pendingOrders as $order) {
                if ((int)$order->productId === (int)$product->id) {
                    return $order;
                }
            }
        }

        foreach ($pendingOrders as $order) {
            if ($this->productNamesLooselyMatch($invoiceProduct, (string)$order->productName)) {
                return $order;
            }
        }

        // Sole open order for this party (e.g. Acecon+Icon with one Ball Clay order)
        if (count($pendingOrders) === 1) {
            return $pendingOrders[0];
        }

        return null;
    }

    /**
     * Cached open orders for a company (pending/partial with any remaining trucks).
     *
     * @return list<Order>
     */
    private function getOpenOrdersForCompany(int $companyId): array
    {
        if (isset($this->openOrdersByCompanyCache[$companyId])) {
            return $this->openOrdersByCompanyCache[$companyId];
        }

        $activeWhere = DispatchSchema::activeDispatchWhere('d');
        $sql = "
            SELECT o.id
            FROM orders o
            LEFT JOIN (
                SELECT order_id, COALESCE(SUM(dispatch_qty_trucks), 0) AS total_dispatched
                FROM dispatches d
                WHERE {$activeWhere}
                GROUP BY order_id
            ) d ON d.order_id = o.id
            WHERE o.company_id = ?
              AND o.status IN ('pending', 'partial')
              AND (o.order_qty_trucks - COALESCE(d.total_dispatched, 0)) >= 1
            ORDER BY o.order_date ASC, o.id ASC
        ";

        $rows = $this->database->fetchAll($sql, [$companyId]);
        $orders = [];
        foreach ($rows as $row) {
            $order = $this->orderRepository->findById((int)$row['id']);
            if ($order) {
                $orders[] = $order;
            }
        }

        $this->openOrdersByCompanyCache[$companyId] = $orders;
        return $orders;
    }

    /**
     * Prefer orders whose order_date is on/before invoice_date (+1 day grace).
     * Used as a preference bucket only — later-created orders remain eligible as fallback.
     */
    private function orderEligibleForInvoiceDate(Order $order, string $invoiceDate): bool
    {
        $invoiceDate = trim($invoiceDate);
        $orderDate = trim((string)$order->orderDate);
        if ($invoiceDate === '' || $orderDate === '') {
            return true;
        }

        try {
            $invoice = new \DateTimeImmutable(substr($invoiceDate, 0, 10));
            $orderDt = new \DateTimeImmutable(substr($orderDate, 0, 10));
        } catch (\Exception $e) {
            return true;
        }

        $latestAllowedOrderDate = $invoice->modify('+1 day');
        return $orderDt <= $latestAllowedOrderDate;
    }

    /**
     * Busy "Party Name" (billed-to) must match the order's delivery party and/or billing party.
     * Example: Acecon delivery order billed to Icon → Busy party "ICON GRANITO" matches via billing_party_id.
     */
    private function invoicePartyMatchesOrder(Order $order, string $invoicePartyName): bool
    {
        $invoicePartyName = trim($invoicePartyName);
        if ($invoicePartyName === '') {
            return false;
        }

        if ($this->invoicePartyMatchesDeliveryParty($order, $invoicePartyName)) {
            return true;
        }

        return $this->invoicePartyMatchesBillingParty($order, $invoicePartyName);
    }

    private function invoicePartyMatchesDeliveryParty(Order $order, string $invoicePartyName): bool
    {
        $invoiceParty = $this->findPartyByName($invoicePartyName);

        if ($invoiceParty && (int)$order->partyId === (int)$invoiceParty->id) {
            return true;
        }

        return $this->partyNamesLooselyMatch($invoicePartyName, $order->partyName);
    }

    /**
     * Busy "Party Name" on invoice is often the billing party (e.g. Icon) while delivery is Acecon.
     */
    private function invoicePartyMatchesBillingParty(Order $order, string $invoicePartyName): bool
    {
        if (!OrderSchema::hasBillingPartyColumns()) {
            return false;
        }

        if (!$order->billToOtherParty && !$order->billingPartyId && $order->billingPartyName === '') {
            return false;
        }

        $invoiceParty = $this->findPartyByName($invoicePartyName);

        if ($invoiceParty && $order->billingPartyId && (int)$order->billingPartyId === (int)$invoiceParty->id) {
            return true;
        }

        if ($order->billingPartyName !== ''
            && $this->partyNamesLooselyMatch($invoicePartyName, $order->billingPartyName)) {
            return true;
        }

        return false;
    }

    private function expectedInvoicePartyName(Order $order): string
    {
        if (OrderSchema::hasBillingPartyColumns() && $order->billingPartyId && $order->billingPartyName !== '') {
            return $order->billingPartyName . ' (billing party; delivery: ' . $order->partyName . ')';
        }

        return $order->partyName;
    }

    /**
     * Human-readable why an invoice did not match any open order (shown on daily ledger).
     *
     * @param array<string, mixed> $mapped
     */
    private function explainNoMatch(array $mapped): string
    {
        $party = trim((string)($mapped['party_name'] ?? ''));
        $product = trim((string)($mapped['product_name'] ?? ''));
        $qty = max(1, (int)($mapped['quantity'] ?? 1));

        if ($party === '' || $product === '') {
            return 'Invoice missing party or product name — cannot match an order.';
        }

        $partyHits = 0;
        $productMiss = 0;
        $capacityMiss = 0;
        $sampleOrders = [];

        foreach ($this->getOpenOrdersForCompany($mapped['company_id']) as $order) {
            $remaining = max(0, (int)$order->orderQtyTrucks - (int)$order->totalDispatched);
            if (!$this->invoicePartyMatchesOrder($order, $party)) {
                if (count($sampleOrders) < 3
                    && $this->productNamesLooselyMatch($product, (string)$order->productName)
                    && $remaining >= $qty) {
                    $billing = $order->billingPartyName !== '' ? $order->billingPartyName : '(none)';
                    $sampleOrders[] = $order->orderNo . ' delivery=' . $order->partyName
                        . ' billing=' . $billing . ' product=' . $order->productName;
                }
                continue;
            }
            $partyHits++;
            if ($remaining < $qty) {
                $capacityMiss++;
                continue;
            }
            if (!$this->productNamesLooselyMatch($product, (string)$order->productName)) {
                $resolved = $this->findProductByName($product);
                if (!$resolved || (int)$order->productId !== (int)$resolved->id) {
                    $productMiss++;
                }
            }
        }

        if ($partyHits === 0) {
            $tip = ' No open order uses this billed-to party as delivery or billing party.';
            if ($sampleOrders !== []) {
                $tip .= ' Nearby open order(s): ' . implode('; ', $sampleOrders)
                    . '. Confirm that order shows billing="' . $party . '", product matches, status pending/partial, and has remaining trucks; then Remap.';
            } else {
                $tip .= ' For Acecon delivery billed to Icon, create/open a pending order with delivery=Acecon, billing party="'
                    . $party . '", matching product "' . $product . '", then Remap.';
            }
            return 'No match for billed-to "' . $party . '", product "' . $product . '".' . $tip;
        }

        if ($partyHits > 0 && $productMiss >= $partyHits) {
            return 'Found open order(s) for "' . $party . '" but product "' . $product
                . '" does not match. Align the order product name, then Remap.';
        }

        if ($capacityMiss > 0) {
            return 'Found order(s) for "' . $party . '" / "' . $product
                . '" but remaining trucks are less than invoice qty (' . $qty . ').';
        }

        return 'No matching pending order found for billed-to "' . $party . '", product "' . $product . '".';
    }

    private function partyNamesLooselyMatch(string $left, string $right): bool
    {
        $a = $this->normalizePartyName($left);
        $b = $this->normalizePartyName($right);
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        return str_contains($a, $b) || str_contains($b, $a);
    }

    private function findPartyByName(string $partyName): ?object
    {
        $partyName = trim($partyName);
        if ($partyName === '') {
            return null;
        }

        foreach ($this->partyRepository->findAll() as $party) {
            if (strcasecmp($party->name, $partyName) === 0) {
                return $party;
            }
        }

        $normalizedInvoice = $this->normalizePartyName($partyName);
        if ($normalizedInvoice === '') {
            return null;
        }

        foreach ($this->partyRepository->findAll() as $party) {
            if ($this->normalizePartyName($party->name) === $normalizedInvoice) {
                return $party;
            }
        }

        // Prefer the most specific (longest) substring match — avoids short names
        // stealing matches from e.g. ICON vs ICONIC / other parties.
        $best = null;
        $bestLen = 0;
        foreach ($this->partyRepository->findAll() as $party) {
            $normalizedDb = $this->normalizePartyName($party->name);
            if ($normalizedDb === '') {
                continue;
            }
            if (!str_contains($normalizedDb, $normalizedInvoice) && !str_contains($normalizedInvoice, $normalizedDb)) {
                continue;
            }
            $len = strlen($normalizedDb);
            if ($len > $bestLen) {
                $best = $party;
                $bestLen = $len;
            }
        }

        return $best;
    }

    private function normalizePartyName(string $name): string
    {
        $name = strtoupper(trim(preg_replace('/\s+/', ' ', $name) ?? ''));
        $name = preg_replace('/[.,\-]+/', ' ', $name) ?? $name;
        $name = preg_replace('/\b(PRIVATE\s+LIMITED|PVT\s*\.?\s*LTD\.?|LIMITED|LTD\.?)\b/i', '', $name) ?? $name;
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        // Busy invoice typos seen in the wild
        $name = str_replace('MINERLAS', 'MINERALS', $name);
        return $name;
    }

    private function findProductByName(string $productName): ?object
    {
        $productName = trim($productName);
        if ($productName === '') {
            return null;
        }

        foreach ($this->productRepository->findAll() as $product) {
            if (strcasecmp($product->name, $productName) === 0) {
                return $product;
            }
        }

        $normalizedInvoice = $this->normalizeProductLabel($productName);
        if ($normalizedInvoice === '') {
            return null;
        }

        // Prefer longest / most specific product name (avoid "Ball Clay" beating "Ball Clay MJ-1")
        $best = null;
        $bestScore = 0;
        foreach ($this->productRepository->findAll() as $product) {
            $normalizedDb = $this->normalizeProductLabel($product->name);
            if ($normalizedDb === '') {
                continue;
            }
            if ($normalizedInvoice === $normalizedDb) {
                return $product;
            }
            if (!str_contains($normalizedDb, $normalizedInvoice) && !str_contains($normalizedInvoice, $normalizedDb)) {
                continue;
            }
            $score = strlen($normalizedDb);
            if ($score > $bestScore) {
                $best = $product;
                $bestScore = $score;
            }
        }

        return $best;
    }

    private function productNamesLooselyMatch(string $invoiceProduct, string $orderProduct): bool
    {
        $left = $this->normalizeProductLabel($invoiceProduct);
        $right = $this->normalizeProductLabel($orderProduct);
        if ($left === '' || $right === '') {
            return false;
        }
        if ($left === $right) {
            return true;
        }
        return str_contains($right, $left) || str_contains($left, $right);
    }

    private function normalizeProductLabel(string $name): string
    {
        $name = preg_replace('/\bP\d+\s+\d+\b/iu', '', $name) ?? $name;
        $name = preg_replace('/\s*\((PROCESSED|LOOSE)\)\s*/iu', '', $name) ?? $name;
        // MJ-1 / MJ1 / MJ 1 → MJ1
        $name = preg_replace('/([A-Z]+)\s*[\-\.]?\s*(\d+)/iu', '$1$2', $name) ?? $name;
        $name = preg_replace('/[.\-]+$/', '', trim($name)) ?? trim($name);
        $name = preg_replace('/\s+/', ' ', trim($name)) ?? trim($name);
        return strtoupper($name);
    }

    /**
     * @return array{action: string, order_id: int, order_no: string, dispatch_id: int, invoice_no: string, party_name: string, dispatch_qty: int}
     */
    private function upsertDispatchFromInvoice(Order $order, array $data, ?int $processedByUserId, bool $requirePartyMatch = true): array
    {
        if ((int)$order->companyId !== $data['company_id']) {
            throw new \DomainException(self::OTHER_COMPANY);
        }
        if ($requirePartyMatch && !$this->invoicePartyMatchesOrder($order, $data['party_name'])) {
            throw new \RuntimeException(
                'Invoice billed-to party "' . $data['party_name'] . '" does not match order ' .
                $order->orderNo . ' (expected "' . $this->expectedInvoicePartyName($order) . '")'
            );
        }

        $existing = $this->dispatchRepository->findByBusyInvoiceNo($data['invoice_no']);
        $userId = $processedByUserId ?? 1;

        if ($existing) {
            if (strtolower((string)($existing->status ?? 'active')) !== 'active') {
                throw new \DomainException(self::INACTIVE);
            }
            if ((int)$existing->orderId !== (int)$order->id) {
                throw new \RuntimeException(
                    "Invoice {$data['invoice_no']} is already linked to order {$existing->orderNo}"
                );
            }

            $updated = $this->dispatchService->updateDispatch($existing->id, [
                'dispatch_date' => $data['invoice_date'],
                'dispatch_qty_trucks' => $data['quantity'],
                'product_rate' => $data['product_rate'],
                'loading_weight_tons' => $data['loading_weight_tons'],
                'rawana_no' => $data['rawana_no'] ?? null,
                'eway_bill_no' => $data['eway_bill_no'] ?? null,
                'remarks' => $data['remarks'],
            ]);

            return [
                'action' => 'updated',
                'order_id' => $order->id,
                'order_no' => $order->orderNo,
                'dispatch_id' => $updated->id,
                'invoice_no' => $data['invoice_no'],
                'party_name' => $order->partyName,
                'dispatch_qty' => $updated->dispatchQtyTrucks,
            ];
        }

        if (!$order->canDispatch($data['quantity'])) {
            throw new \RuntimeException(
                "Cannot dispatch {$data['quantity']} trucks for order {$order->orderNo}. " .
                "Remaining: " . max(0, $order->orderQtyTrucks - $order->totalDispatched)
            );
        }

        $dispatch = $this->dispatchService->createDispatch([
            'order_id' => $order->id,
            'dispatch_date' => $data['invoice_date'],
            'dispatch_qty_trucks' => $data['quantity'],
            'product_rate' => $data['product_rate'],
            'loading_weight_tons' => $data['loading_weight_tons'],
            'busy_invoice_no' => $data['invoice_no'],
            'vehicle_no' => $data['vehicle_no'],
            'rawana_no' => $data['rawana_no'] ?? null,
            'eway_bill_no' => $data['eway_bill_no'] ?? null,
            'remarks' => $data['remarks'],
            'dispatched_by' => $userId,
        ]);

        return [
            'action' => 'created',
            'order_id' => $order->id,
            'order_no' => $order->orderNo,
            'dispatch_id' => $dispatch->id,
            'invoice_no' => $data['invoice_no'],
            'party_name' => $order->partyName,
            'dispatch_qty' => $dispatch->dispatchQtyTrucks,
        ];
    }

    /**
     * Historical helper for invoice-import diagnostics. The public webhook must not
     * call this — ledger ingestion is batch-only (B1) via /data-feeds.
     */
    private function logWebhookData(array $data, string $status = 'received'): int
    {
        $sql = "
            INSERT INTO busy_webhook_logs (invoice_no, webhook_data, status, created_at)
            VALUES (?, ?, ?, NOW())
        ";
        $this->database->execute($sql, [
            $data['invoice_no'] ?? 'unknown',
            json_encode($data),
            $status,
        ]);
        return (int)$this->database->lastInsertId();
    }

    private function updateWebhookLog(int $logId, string $status, ?string $errorMessage): void
    {
        if ($logId <= 0) {
            return;
        }
        $sql = "
            UPDATE busy_webhook_logs
            SET status = ?, error_message = ?, processed_at = NOW(), updated_at = NOW()
            WHERE id = ?
        ";
        $this->database->execute($sql, [$status, $errorMessage, $logId]);
    }

    private function getWebhookUrl(): string
    {
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
        return "{$protocol}://{$host}/api/busy/webhook";
    }

    private function getSampleInvoiceData(array $filters): array
    {
        return [
            [
                'invoice_no' => 'INV-2025-001',
                'invoice_date' => '2025-10-03',
                'party_name' => 'ABC Construction Ltd',
                'product_name' => 'Sand',
                'quantity' => 1,
                'product_rate' => 850.00,
                'loading_weight_tons' => 12.5,
            ],
        ];
    }

    private function isValidDate(string $date): bool
    {
        return \App\Support\IndianDate::isValid($date);
    }
}
