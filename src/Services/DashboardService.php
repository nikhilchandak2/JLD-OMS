<?php

namespace App\Services;

use App\Core\Database;
use App\Repositories\BusyDailyInvoiceRepository;
use App\Repositories\CreditOverrideRequestRepository;
use App\Repositories\OrderRepository;
use App\Support\DispatchSchema;
use App\Support\TableSchema;

class DashboardService
{
    private Database $database;
    
    public function __construct()
    {
        $this->database = new Database();
    }
    
    public function getDashboardData(string $startDate, string $endDate, ?int $companyId = null): array
    {
        return [
            'company_totals' => $this->getPartyOrderTotals($startDate, $endDate, $companyId),
            'product_totals' => $this->getProductTypeTotals($startDate, $endDate, $companyId),
            'trend_data' => $this->getTrendData($endDate, $companyId),
            'summary' => $this->getPeriodSummary($startDate, $endDate, $companyId)
        ];
    }

    /**
     * Per-client (party) order summary for the selected legal company and date range.
     * Used by the analytics "company-wise" table — shows client names and their orders.
     */
    public function getPartyOrderTotals(string $startDate, string $endDate, ?int $companyId = null): array
    {
        $sql = "
            SELECT pt.id AS party_id,
                   pt.name AS party_name,
                   COUNT(o.id) AS total_orders,
                   SUM(o.order_qty_trucks) AS total_ordered,
                   COALESCE(SUM(d.total_dispatched), 0) AS total_dispatched,
                   GROUP_CONCAT(o.order_no ORDER BY o.order_date DESC, o.id DESC SEPARATOR ', ') AS order_numbers
            FROM orders o
            JOIN parties pt ON o.party_id = pt.id
            LEFT JOIN (" . DispatchSchema::activeTrucksByOrderSql() . ") d ON o.id = d.order_id
            WHERE o.order_date BETWEEN ? AND ?
        ";
        $params = [$startDate, $endDate];
        if ($companyId !== null && $companyId > 0) {
            $sql .= " AND o.company_id = ?";
            $params[] = $companyId;
        }
        $sql .= " GROUP BY pt.id, pt.name ORDER BY pt.name ASC";

        return $this->database->fetchAll($sql, $params);
    }
    
    public function getCompanyTotals(string $startDate, string $endDate, ?int $companyId = null): array
    {
        $sql = "
            SELECT c.id,
                   c.name,
                   c.code,
                   COUNT(o.id) AS total_orders,
                   SUM(o.order_qty_trucks) AS total_ordered,
                   COALESCE(SUM(d.total_dispatched), 0) AS total_dispatched
            FROM companies c
            LEFT JOIN orders o ON c.id = o.company_id AND o.order_date BETWEEN ? AND ?
            LEFT JOIN (" . DispatchSchema::activeTrucksByOrderSql() . ") d ON o.id = d.order_id
            WHERE " . (TableSchema::hasColumn('companies', 'status') ? "c.status = 'active'" : '1=1') . "
        ";
        $params = [$startDate, $endDate];
        if ($companyId !== null && $companyId > 0) {
            $sql .= " AND c.id = ?";
            $params[] = $companyId;
        }
        $sql .= " GROUP BY c.id, c.name, c.code ORDER BY c.name";
        
        return $this->database->fetchAll($sql, $params);
    }
    
    public function getProductTypeTotals(string $startDate, string $endDate, ?int $companyId = null): array
    {
        $sql = "
            SELECT p.name AS product_name,
                   SUM(o.order_qty_trucks) AS total_ordered,
                   COALESCE(SUM(d.total_dispatched), 0) AS total_dispatched,
                   (SUM(o.order_qty_trucks) - COALESCE(SUM(d.total_dispatched), 0)) AS pending_trucks
            FROM orders o
            JOIN products p ON o.product_id = p.id
            LEFT JOIN (" . DispatchSchema::activeTrucksByOrderSql() . ") d ON o.id = d.order_id
            WHERE o.order_date BETWEEN ? AND ?
        ";
        $params = [$startDate, $endDate];
        if ($companyId !== null && $companyId > 0) {
            $sql .= " AND o.company_id = ?";
            $params[] = $companyId;
        }
        $sql .= " GROUP BY p.id, p.name ORDER BY p.name";
        
        return $this->database->fetchAll($sql, $params);
    }
    
    public function getTrendData(string $endDate, ?int $companyId = null): array
    {
        $sql = "
            SELECT DATE_FORMAT(o.order_date, '%Y-%m') AS month,
                   SUM(o.order_qty_trucks) AS trucks_ordered
            FROM orders o
            WHERE o.order_date >= DATE_SUB(?, INTERVAL 6 MONTH)
        ";
        $params = [$endDate];
        if ($companyId !== null && $companyId > 0) {
            $sql .= " AND o.company_id = ?";
            $params[] = $companyId;
        }
        $sql .= " GROUP BY month ORDER BY month";
        
        return $this->database->fetchAll($sql, $params);
    }
    
    public function getPeriodSummary(string $startDate, string $endDate, ?int $companyId = null): array
    {
        $orderWhere = "order_date BETWEEN ? AND ?";
        $orderParams = [$startDate, $endDate];
        if ($companyId !== null && $companyId > 0) {
            $orderWhere .= " AND company_id = ?";
            $orderParams[] = $companyId;
        }

        $orderSummary = $this->database->fetch("
            SELECT COUNT(*) as total_orders,
                   SUM(order_qty_trucks) as total_trucks_ordered
            FROM orders
            WHERE {$orderWhere}
        ", $orderParams);

        $companyFilter = $companyId !== null && $companyId > 0 ? ' AND o.company_id = ?' : '';
        $active = DispatchSchema::activeDispatchWhere('d');
        $dispatchSummary = $this->database->fetch("
            SELECT COUNT(*) as total_dispatches,
                   SUM(d.dispatch_qty_trucks) as total_trucks_dispatched
            FROM dispatches d
            JOIN orders o ON d.order_id = o.id
            WHERE d.dispatch_date BETWEEN ? AND ? AND {$active}{$companyFilter}
        ", $orderParams);
        
        $statusBreakdown = $this->database->fetchAll("
            SELECT status, COUNT(*) as count
            FROM orders
            WHERE {$orderWhere}
            GROUP BY status
        ", $orderParams);
        
        $partySql = "
            SELECT pt.name as party_name,
                   COUNT(o.id) as order_count,
                   SUM(o.order_qty_trucks) as total_trucks
            FROM orders o
            JOIN parties pt ON o.party_id = pt.id
            WHERE o.order_date BETWEEN ? AND ?
        ";
        $partyParams = [$startDate, $endDate];
        if ($companyId !== null && $companyId > 0) {
            $partySql .= " AND o.company_id = ?";
            $partyParams[] = $companyId;
        }
        $partySql .= " GROUP BY pt.id, pt.name ORDER BY total_trucks DESC LIMIT 5";
        $topParties = $this->database->fetchAll($partySql, $partyParams);
        
        return [
            'orders' => [
                'total_count' => (int)$orderSummary['total_orders'],
                'total_trucks' => (int)$orderSummary['total_trucks_ordered']
            ],
            'dispatches' => [
                'total_count' => (int)$dispatchSummary['total_dispatches'],
                'total_trucks' => (int)$dispatchSummary['total_trucks_dispatched']
            ],
            'pending_trucks' => (int)$orderSummary['total_trucks_ordered'] - (int)$dispatchSummary['total_trucks_dispatched'],
            'status_breakdown' => $statusBreakdown,
            'top_parties' => $topParties
        ];
    }
    
    public function getSummaryStats(?int $companyId = null, bool $includeWork = false): array
    {
        $now = new \DateTimeImmutable();
        $today = $now->format('Y-m-d');
        $scoped = $companyId !== null && $companyId > 0;
        [$from, $where, $params] = OrderRepository::listingSql($scoped ? ['company_id' => $companyId] : []);
        $orders = $this->database->fetch("
            SELECT COUNT(*) AS total,
                   COUNT(CASE WHEN o.status IN ('pending', 'partial') THEN 1 END) AS pending,
                   COUNT(CASE WHEN o.order_date = ? THEN 1 END) AS today,
                   COUNT(CASE WHEN o.order_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 END) AS recent
            {$from} WHERE {$where}
        ", [$today, ...$params]);
        $active = DispatchSchema::activeDispatchWhere('d');
        $companyFilter = $scoped ? ' AND o.company_id = ?' : '';
        $dispatchCounts = $this->database->fetch("
            SELECT COUNT(*) AS total,
                   COUNT(CASE WHEN d.dispatch_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 END) AS recent
            FROM dispatches d
            JOIN orders o ON d.order_id = o.id
            WHERE {$active}{$companyFilter}
        ", $scoped ? [$companyId] : []);
        $totalDispatches = $dispatchCounts['total'];
        $recentDispatches = $dispatchCounts['recent'];
        $totalParties = $this->database->fetch("SELECT COUNT(*) as count FROM parties WHERE is_active = 1")['count'];
        $totalProducts = $this->database->fetch("SELECT COUNT(*) as count FROM products WHERE is_active = 1")['count'];
        
        $totalVehicles = $activeVehicles = $totalTrips = $todayTrips = null;
        try {
            if (TableSchema::hasTable('vehicles')) {
                $totalVehicles = (int)$this->database->fetch("SELECT COUNT(*) AS count FROM vehicles")['count'];
                if (TableSchema::hasColumn('vehicles', 'status')) {
                    $activeVehicles = (int)$this->database->fetch("SELECT COUNT(*) AS count FROM vehicles WHERE status = 'active'")['count'];
                }
            }
            if (TableSchema::hasTable('vehicle_trips')) {
                $totalTrips = (int)$this->database->fetch("SELECT COUNT(*) AS count FROM vehicle_trips")['count'];
                if (TableSchema::hasColumn('vehicle_trips', 'start_time')) {
                    $todayTrips = (int)$this->database->fetch("
                        SELECT COUNT(*) AS count FROM vehicle_trips
                        WHERE start_time >= ? AND start_time < DATE_ADD(?, INTERVAL 1 DAY)
                    ", [$today, $today])['count'];
                }
            }
        } catch (\Throwable $e) {
            // Tracking tables vary by environment; the ops dashboard must still load.
        }
        
        $summary = [
            'totals' => [
                'orders' => (int)$orders['total'],
                'dispatches' => (int)$totalDispatches,
                'parties' => (int)$totalParties,
                'products' => (int)$totalProducts,
                'vehicles' => (int)$totalVehicles,
                'active_vehicles' => (int)$activeVehicles,
                'trips' => (int)$totalTrips
            ],
            'recent_activity' => [
                'orders_last_7_days' => (int)$orders['recent'],
                'dispatches_last_7_days' => (int)$recentDispatches
            ],
            'pending' => [
                'orders' => (int)$orders['pending']
            ],
            'vehicle_tracking' => [
                'total_vehicles' => $totalVehicles,
                'active_vehicles' => $activeVehicles,
                'total_trips' => $totalTrips,
                'today_trips' => $todayTrips
            ]
        ];
        if ($includeWork && $scoped) {
            $summary['work'] = [
                'company_id' => $companyId,
                'date' => $today,
                'updated' => $now->format('d M Y · g:i A T'),
                'orders_today' => (int)$orders['today'],
                'dispatch' => (new OrderRepository())->dispatchPriorities($companyId, $today),
                'invoice_review' => (new BusyDailyInvoiceRepository())->countAccountsReview($companyId),
                'credit_approvals_all_companies' => (new CreditOverrideRequestRepository())->countOpenApprovals(),
            ];
        }
        return $summary;
    }
}
