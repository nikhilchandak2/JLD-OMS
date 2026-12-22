<?php

namespace App\Repositories;

use App\Core\Database;
use App\Models\Order;
use App\Support\DispatchSchema;
use App\Support\OrderSchema;
use App\Support\TableSchema;

class OrderRepository
{
    public const OPEN_STATUSES = 'pending,partial';

    private Database $database;
    
    public function __construct()
    {
        $this->database = new Database();
    }
    
    public function findAll(array $filters = []): array
    {
        $activeWhere = DispatchSchema::activeDispatchWhere();
        [$from, $where, $params] = self::listingSql($filters, true);
        $billingName = OrderSchema::billingPartyNameSelect();

        $sql = "
            SELECT o.*, 
                   c.name as company_name,
                   p.name as product_name,
                   pt.name as party_name,
                   {$billingName},
                   u.name as created_by_name,
                   COALESCE(d.total_dispatched, 0) as total_dispatched,
                   COALESCE(d.total_dispatched_weight, 0) as total_dispatched_weight
            {$from}
            LEFT JOIN users u ON o.created_by = u.id
            LEFT JOIN (
                SELECT order_id,
                       SUM(dispatch_qty_trucks) as total_dispatched,
                       " . (DispatchSchema::hasLoadingWeightColumn()
                           ? 'SUM(COALESCE(loading_weight_tons, 0)) as total_dispatched_weight'
                           : '0 as total_dispatched_weight') . "
                FROM dispatches
                WHERE {$activeWhere}
                GROUP BY order_id
            ) d ON o.id = d.order_id
            WHERE {$where}
            ORDER BY o.order_date DESC, o.id DESC
        ";

        if (isset($filters['limit'])) {
            $sql .= " LIMIT ?";
            $params[] = (int)$filters['limit'];

            if (isset($filters['offset'])) {
                $sql .= " OFFSET ?";
                $params[] = (int)$filters['offset'];
            }
        }

        $results = $this->database->fetchAll($sql, $params);
        return array_map(fn($row) => new Order($row), $results);
    }

    public static function prioritySql(): string
    {
        return TableSchema::hasColumn('orders', 'priority') ? "COALESCE(o.priority, 'normal')" : "'normal'";
    }

    /**
     * The grid, its unpaginated count and pending analytics must match the same orders.
     * @return array{0:string,1:string,2:array} FROM with joins, predicate, bound values
     */
    public static function listingSql(array $filters, bool $includeBillingName = false): array
    {
        $from = "FROM orders o
            JOIN companies c ON o.company_id = c.id
            JOIN products p ON o.product_id = p.id
            JOIN parties pt ON o.party_id = pt.id";
        $sql = '1=1';
        $params = [];

        if (!empty($filters['start_date'])) {
            $sql .= " AND o.order_date >= ?";
            $params[] = $filters['start_date'];
        }
        
        if (!empty($filters['end_date'])) {
            $sql .= " AND o.order_date <= ?";
            $params[] = $filters['end_date'];
        }
        
        if (!empty($filters['party_id'])) {
            $sql .= " AND o.party_id = ?";
            $params[] = $filters['party_id'];
        }

        if ($includeBillingName || !empty($filters['party_search'])) {
            $from .= ' ' . OrderSchema::billingPartyJoin();
        }
        if (!empty($filters['party_search'])) {
            $like = '%' . $filters['party_search'] . '%';
            if (OrderSchema::hasBillingPartyColumns()) {
                $sql .= " AND (pt.name LIKE ? OR bp.name LIKE ?)";
                $params[] = $like;
                $params[] = $like;
            } else {
                $sql .= " AND pt.name LIKE ?";
                $params[] = $like;
            }
        }
        
        if (!empty($filters['product_id'])) {
            $sql .= " AND o.product_id = ?";
            $params[] = $filters['product_id'];
        }
        
        $status = $filters['status'] ?? '';
        if ($status !== '') {
            $statuses = is_string($status) ? array_unique(array_map('trim', explode(',', strtolower($status)))) : [];
            if (!$statuses || array_diff($statuses, ['pending', 'partial', 'completed'])) {
                throw new \InvalidArgumentException('Invalid order status');
            }
            $sql .= ' AND o.status IN (' . implode(', ', array_fill(0, count($statuses), '?')) . ')';
            $params = array_merge($params, $statuses);
        }

        $priority = $filters['priority'] ?? '';
        if ($priority !== '') {
            if (!in_array($priority, ['urgent', 'normal'], true)) {
                throw new \InvalidArgumentException('Invalid order priority');
            }
            $sql .= ' AND ' . self::prioritySql() . ' = ?';
            $params[] = $priority;
        }

        $sql .= match ($filters['age'] ?? '') {
            '' => '',
            'today' => ' AND o.order_date = CURDATE()',
            'week' => ' AND o.order_date BETWEEN CURDATE() - INTERVAL 7 DAY AND CURDATE()',
            'month' => ' AND o.order_date BETWEEN CURDATE() - INTERVAL 30 DAY AND CURDATE()',
            'old' => ' AND o.order_date < CURDATE() - INTERVAL 30 DAY',
            default => throw new \InvalidArgumentException('Invalid order age'),
        };

        if (!empty($filters['company_id'])) {
            $sql .= " AND o.company_id = ?";
            $params[] = (int)$filters['company_id'];
        }

        $credit = $filters['credit'] ?? '';
        if ($credit !== '' && $credit !== null) {
            if (!OrderSchema::hasCreditGateColumns()) {
                throw new \InvalidArgumentException('Credit filter is not available');
            }
            if (!in_array($credit, ['cleared', 'pending_director', 'blocked'], true)) {
                throw new \InvalidArgumentException('Invalid credit status');
            }
            $sql .= ' AND o.credit_gate_status = ?';
            $params[] = $credit;
        }

        return [$from, $sql, $params];
    }
    
    private static function dispatchQueueSql(?int $companyId): array
    {
        [$from, $where, $params] = self::listingSql([
            'company_id' => $companyId, 'status' => self::OPEN_STATUSES,
        ]);
        if (OrderSchema::hasCreditGateColumns()) {
            $where .= " AND o.credit_gate_status NOT IN ('blocked', 'pending_director')";
        }
        return [$from, $where, $params];
    }

    /** Dashboard: same queue membership, with scheduled work due first. */
    public function dispatchPriorities(int $companyId, string $today): array
    {
        [$from, $where, $params] = self::dispatchQueueSql($companyId);
        $scheduled = TableSchema::hasColumn('orders', 'scheduled_dispatch_date')
            ? 'o.scheduled_dispatch_date' : 'NULL';
        $priority = self::prioritySql();
        $active = DispatchSchema::activeDispatchWhere('d');
        $total = (int)$this->database->fetch("SELECT COUNT(*) AS total {$from} WHERE {$where}", $params)['total'];
        $rows = $total === 0 ? [] : $this->database->fetchAll("
            SELECT o.id, o.order_no, o.order_date, pt.name AS party_name, p.name AS product_name,
                   {$scheduled} AS scheduled_dispatch_date, {$priority} AS priority,
                   o.order_qty_trucks - COALESCE((
                       SELECT SUM(d.dispatch_qty_trucks) FROM dispatches d
                       WHERE d.order_id = o.id AND {$active}
                   ), 0) AS remaining_trucks
            {$from}
            WHERE {$where}
            ORDER BY CASE WHEN {$scheduled} <= ? THEN {$scheduled} ELSE '9999-12-31' END,
                     ({$priority} = 'urgent') DESC, o.order_date, o.id
            LIMIT 5
        ", [...$params, $today]);
        return ['total' => $total, 'orders' => $rows];
    }

    /**
     * Dispatch queue: pending/partial orders with remaining trucks and party outstanding.
     * Urgent orders first, then oldest orders first.
     */
    public function findDispatchQueue(?int $companyId = null): array
    {
        [$from, $where, $params] = self::dispatchQueueSql($companyId);
        $activeWhere = DispatchSchema::activeDispatchWhere();
        $transportDoc = DispatchSchema::companyTransportDocSelect('c');
        $sched = TableSchema::hasColumn('orders', 'scheduled_dispatch_date')
            ? 'o.scheduled_dispatch_date'
            : 'NULL AS scheduled_dispatch_date';
        $priority = TableSchema::hasColumn('orders', 'priority')
            ? 'o.priority'
            : "'normal' AS priority";
        $credit = TableSchema::hasColumn('parties', 'credit_limit')
            ? 'pt.credit_limit AS party_credit_limit'
            : 'NULL AS party_credit_limit';
        $gate = OrderSchema::hasCreditGateColumns()
            ? 'o.credit_gate_status'
            : "'cleared' AS credit_gate_status";
        $orderBy = TableSchema::hasColumn('orders', 'priority')
            ? "ORDER BY FIELD(o.priority, 'urgent', 'normal'), o.order_date ASC, o.id ASC"
            : 'ORDER BY o.order_date ASC, o.id ASC';
        $sql = "
            SELECT o.id,
                   o.order_no,
                   o.order_date,
                   {$sched},
                   o.status,
                   {$gate},
                   {$priority},
                   o.order_qty_trucks,
                   c.name AS company_name,
                   {$transportDoc},
                   p.name AS product_name,
                   pt.id AS party_id,
                   pt.name AS party_name,
                   COALESCE(d.total_dispatched, 0) AS total_dispatched,
                   (o.order_qty_trucks - COALESCE(d.total_dispatched, 0)) AS remaining_trucks,
                   DATEDIFF(CURDATE(), o.order_date) AS age_days,
                   0 AS party_outstanding,
                   {$credit}
            {$from}
            LEFT JOIN (
                SELECT order_id, SUM(dispatch_qty_trucks) AS total_dispatched
                FROM dispatches
                WHERE {$activeWhere}
                GROUP BY order_id
            ) d ON o.id = d.order_id
            WHERE {$where}
            {$orderBy}
        ";

        $rows = $this->database->fetchAll($sql, $params);
        if ($rows === []) {
            return [];
        }
        $outstanding = (new \App\Services\CreditGateService())->outstandingByParty();
        foreach ($rows as &$row) {
            $row['party_outstanding'] = $outstanding[(int)($row['party_id'] ?? 0)] ?? 0.0;
        }
        unset($row);

        return $rows;
    }

    public function findById(int $id): ?Order
    {
        $activeWhere = DispatchSchema::activeDispatchWhere();
        $transportDoc = DispatchSchema::companyTransportDocSelect('c');
        $billingJoin = OrderSchema::billingPartyJoin();
        $billingName = OrderSchema::billingPartyNameSelect();
        $sql = "
            SELECT o.*, 
                   c.name as company_name,
                   {$transportDoc},
                   p.name as product_name,
                   pt.name as party_name,
                   {$billingName},
                   u.name as created_by_name,
                   COALESCE(d.total_dispatched, 0) as total_dispatched,
                   COALESCE(d.total_dispatched_weight, 0) as total_dispatched_weight
            FROM orders o
            JOIN companies c ON o.company_id = c.id
            JOIN products p ON o.product_id = p.id
            JOIN parties pt ON o.party_id = pt.id
            {$billingJoin}
            LEFT JOIN users u ON o.created_by = u.id
            LEFT JOIN (
                SELECT order_id,
                       SUM(dispatch_qty_trucks) as total_dispatched,
                       " . (DispatchSchema::hasLoadingWeightColumn()
                           ? 'SUM(COALESCE(loading_weight_tons, 0)) as total_dispatched_weight'
                           : '0 as total_dispatched_weight') . "
                FROM dispatches
                WHERE {$activeWhere}
                GROUP BY order_id
            ) d ON o.id = d.order_id
            WHERE o.id = ?
        ";
        
        $result = $this->database->fetch($sql, [$id]);
        
        return $result ? new Order($result) : null;
    }
    
    public function findByOrderNo(string $orderNo): ?Order
    {
        $activeWhere = DispatchSchema::activeDispatchWhere();
        $billingJoin = OrderSchema::billingPartyJoin();
        $billingName = OrderSchema::billingPartyNameSelect();
        $sql = "
            SELECT o.*, 
                   p.name as product_name,
                   pt.name as party_name,
                   {$billingName},
                   u.name as created_by_name,
                   COALESCE(d.total_dispatched, 0) as total_dispatched
            FROM orders o
            JOIN products p ON o.product_id = p.id
            JOIN parties pt ON o.party_id = pt.id
            {$billingJoin}
            LEFT JOIN users u ON o.created_by = u.id
            LEFT JOIN (
                SELECT order_id,
                       SUM(dispatch_qty_trucks) as total_dispatched,
                       " . (DispatchSchema::hasLoadingWeightColumn()
                           ? 'SUM(COALESCE(loading_weight_tons, 0)) as total_dispatched_weight'
                           : '0 as total_dispatched_weight') . "
                FROM dispatches
                WHERE {$activeWhere}
                GROUP BY order_id
            ) d ON o.id = d.order_id
            WHERE o.order_no = ?
        ";
        
        $result = $this->database->fetch($sql, [$orderNo]);
        
        return $result ? new Order($result) : null;
    }
    
    public function create(Order $order): int
    {
        $values = [
            'company_id' => $order->companyId,
            'order_no' => $order->orderNo,
            'order_date' => $order->orderDate,
            'product_id' => $order->productId,
            'order_qty_trucks' => $order->orderQtyTrucks,
            'party_id' => $order->partyId,
            'created_by' => $order->createdBy,
        ];
        $optional = [
            'scheduled_dispatch_date' => $order->scheduledDispatchDate,
            'order_qty_mode' => $order->orderQtyMode,
            'order_weight_tons' => $order->orderWeightTons,
            'tons_per_truck' => $order->tonsPerTruck,
            'bill_to_other_party' => $order->billToOtherParty ? 1 : 0,
            'billing_party_id' => $order->billingPartyId,
            'priority' => $order->priority,
            'is_recurring' => $order->isRecurring ? 1 : 0,
            'delivery_frequency_days' => $order->deliveryFrequencyDays,
            'trucks_per_delivery' => $order->trucksPerDelivery,
            'total_deliveries' => $order->totalDeliveries,
            'deal_id' => $order->dealId,
        ];
        foreach ($optional as $column => $value) {
            if (TableSchema::hasColumn('orders', $column)) {
                $values[$column] = $value;
            }
        }
        $columns = array_keys($values);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $this->database->execute(
            'INSERT INTO orders (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')',
            array_values($values)
        );

        return (int)$this->database->lastInsertId();
    }
    
    public function update(Order $order): bool
    {
        $values = [
            'company_id' => $order->companyId,
            'order_date' => $order->orderDate,
            'product_id' => $order->productId,
            'order_qty_trucks' => $order->orderQtyTrucks,
            'party_id' => $order->partyId,
        ];
        $optional = [
            'order_qty_mode' => $order->orderQtyMode,
            'order_weight_tons' => $order->orderWeightTons,
            'tons_per_truck' => $order->tonsPerTruck,
            'bill_to_other_party' => $order->billToOtherParty ? 1 : 0,
            'billing_party_id' => $order->billingPartyId,
            'priority' => $order->priority,
        ];
        foreach ($optional as $column => $value) {
            if (TableSchema::hasColumn('orders', $column)) {
                $values[$column] = $value;
            }
        }
        $sets = [];
        $params = [];
        foreach ($values as $column => $value) {
            $sets[] = "{$column} = ?";
            $params[] = $value;
        }
        $params[] = $order->id;

        return $this->database->execute(
            'UPDATE orders SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        );
    }
    
    public function updateStatus(int $orderId, string $status): bool
    {
        $sql = "UPDATE orders SET status = ? WHERE id = ?";
        return $this->database->execute($sql, [$status, $orderId]);
    }
    
    public function generateOrderNumber(int $companyId): string
    {
        $hasPrefix = TableSchema::hasColumn('companies', 'order_prefix');
        $company = $this->database->fetch(
            $hasPrefix
                ? 'SELECT id, name, order_prefix FROM companies WHERE id = ? LIMIT 1'
                : 'SELECT id, name FROM companies WHERE id = ? LIMIT 1',
            [$companyId]
        );
        if (!$company) {
            throw new \RuntimeException("Company {$companyId} not found for order number generation");
        }

        $prefix = $hasPrefix ? strtoupper(trim((string)($company['order_prefix'] ?? ''))) : '';
        if ($prefix === '') {
            $prefix = \App\Support\OrderPrefix::suggestFromName((string)$company['name']);
            if ($hasPrefix) {
                try {
                    $this->database->execute(
                        'UPDATE companies SET order_prefix = ? WHERE id = ? AND (order_prefix IS NULL OR order_prefix = \'\')',
                        [$prefix, $companyId]
                    );
                } catch (\Throwable $ignored) {
                    // Unique collision — keep suggested prefix for this number only
                }
                $reloaded = $this->database->fetch(
                    'SELECT order_prefix FROM companies WHERE id = ? LIMIT 1',
                    [$companyId]
                );
                if (!empty($reloaded['order_prefix'])) {
                    $prefix = strtoupper(trim((string)$reloaded['order_prefix']));
                }
            }
        }

        $prefix = preg_replace('/[^A-Z0-9]/', '', $prefix) ?? $prefix;
        if ($prefix === '') {
            $prefix = 'ORD';
        }

        $like = $prefix . '-%';
        $result = $this->database->fetch(
            "SELECT COALESCE(MAX(
                CAST(SUBSTRING(order_no, LOCATE('-', order_no) + 1) AS UNSIGNED)
             ), 0) + 1 AS next_seq
             FROM orders
             WHERE company_id = ?
               AND order_no LIKE ?
               AND order_no NOT LIKE '__TMP_%'",
            [$companyId, $like]
        );

        $sequence = (int)($result['next_seq'] ?? 1);
        return \App\Support\OrderPrefix::format($prefix, $sequence);
    }
    
    public function getTotalDispatched(int $orderId): int
    {
        $activeWhere = DispatchSchema::activeDispatchWhere('dispatches');
        $sql = "SELECT COALESCE(SUM(dispatch_qty_trucks), 0) as total FROM dispatches WHERE order_id = ? AND {$activeWhere}";
        $result = $this->database->fetch($sql, [$orderId]);
        return (int)$result['total'];
    }
    
    public function count(array $filters = []): int
    {
        [$from, $where, $params] = self::listingSql($filters);
        $result = $this->database->fetch("SELECT COUNT(*) as count {$from} WHERE {$where}", $params);
        return (int)$result['count'];
    }
    
    public function delete(int $id): bool
    {
        $sql = "DELETE FROM orders WHERE id = ?";
        return $this->database->execute($sql, [$id]);
    }
}

