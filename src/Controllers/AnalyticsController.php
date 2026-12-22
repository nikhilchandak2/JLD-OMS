<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Core\Database;
use App\Repositories\OrderRepository;
use App\Support\CompanyContext;
use App\Support\DispatchSchema;

class AnalyticsController
{
    private AuthService $authService;
    private Database $database;
    
    public function __construct()
    {
        $this->authService = new AuthService();
        $this->database = new Database();
    }
    
    public function orders(): void
    {
        header('Content-Type: application/json');
        
        // Check permissions
        $user = $this->authService->getCurrentUser();
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Authentication required']);
            return;
        }
        
        try {
            $startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $endDate = $_GET['end_date'] ?? date('Y-m-d');
            
            $data = [
                'summary' => $this->getOrdersSummary($startDate, $endDate),
                'status_breakdown' => $this->getOrdersStatusBreakdown($startDate, $endDate),
                'company_breakdown' => $this->getOrdersCompanyBreakdown($startDate, $endDate)
            ];
            
            echo json_encode([
                'success' => true,
                'data' => $data
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function dispatches(): void
    {
        header('Content-Type: application/json');
        
        // Check permissions
        $user = $this->authService->getCurrentUser();
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Authentication required']);
            return;
        }
        
        try {
            $startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $endDate = $_GET['end_date'] ?? date('Y-m-d');
            
            $data = [
                'summary' => $this->getDispatchesSummary($startDate, $endDate),
                'company_breakdown' => $this->getDispatchesCompanyBreakdown($startDate, $endDate),
                'daily_trend' => $this->getDispatchesDailyTrend($startDate, $endDate)
            ];
            
            echo json_encode([
                'success' => true,
                'data' => $data
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function pending(): void
    {
        header('Content-Type: application/json');
        
        // Check permissions
        $user = $this->authService->getCurrentUser();
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Authentication required']);
            return;
        }
        
        try {
            $filters = CompanyContext::mergeFilter([
                'status' => OrderRepository::OPEN_STATUSES,
                'priority' => $_GET['priority'] ?? null,
                'age' => $_GET['age'] ?? null,
                'start_date' => $_GET['start_date'] ?? null,
                'end_date' => $_GET['end_date'] ?? null,
            ]);
            
            echo json_encode([
                'success' => true,
                'data' => $this->getPendingAnalytics($filters)
            ]);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function parties(): void
    {
        header('Content-Type: application/json');
        
        // Check permissions
        $user = $this->authService->getCurrentUser();
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Authentication required']);
            return;
        }
        
        try {
            $startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $endDate = $_GET['end_date'] ?? date('Y-m-d');
            foreach ([$startDate, $endDate] as $date) {
                if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
                    || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
                    throw new \InvalidArgumentException('Enter valid start and end dates (YYYY-MM-DD).');
                }
            }
            if ($startDate > $endDate) {
                throw new \InvalidArgumentException('Start date must not be after end date.');
            }

            $activity = $_GET['activity'] ?? '';
            if (!in_array($activity, ['', 'active', 'inactive', 'high'], true)) {
                throw new \InvalidArgumentException('Choose a valid activity level.');
            }
            $limit = filter_var($_GET['limit'] ?? 50, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
            $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($limit === false || $offset === false) {
                throw new \InvalidArgumentException('Use a limit of 1–100 and a non-negative offset.');
            }

            echo json_encode([
                'success' => true,
                'data' => $this->getPartyAnalytics($startDate, $endDate, $activity, $limit, $offset)
            ]);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Could not load party analytics. Please try again.']);
        }
    }
    
    private function activeCompanyId(): ?int
    {
        return CompanyContext::getActiveCompanyId();
    }

    /**
     * SQL fragment and params scoping orders to the active company. Pass the alias the query
     * gives the orders table, or nothing when the query selects from `orders` unaliased.
     *
     * @return array{0:string,1:array}
     */
    private function ordersCompanyFilter(?string $alias = null): array
    {
        $id = $this->activeCompanyId();
        if ($id === null) {
            return ['', []];
        }
        $column = $alias === null ? 'company_id' : "{$alias}.company_id";
        return [" AND {$column} = ?", [$id]];
    }

    /** @return array{0:string,1:array} Active loads only; history remains available separately. */
    private function dispatchFilter(): array
    {
        [$companySql, $params] = $this->ordersCompanyFilter('o');
        return [' AND ' . DispatchSchema::activeDispatchWhere('d') . $companySql, $params];
    }
    
    private function getOrdersSummary(string $startDate, string $endDate): array
    {
        [$companySql, $companyParams] = $this->ordersCompanyFilter();
        $sql = "
            SELECT 
                COUNT(*) as total_orders,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_orders,
                COUNT(CASE WHEN status IN ('pending', 'partial') THEN 1 END) as pending_orders,
                SUM(order_qty_trucks) as total_trucks
            FROM orders 
            WHERE order_date BETWEEN ? AND ?{$companySql}
        ";
        
        return $this->database->fetch($sql, array_merge([$startDate, $endDate], $companyParams)) ?: [];
    }
    
    private function getOrdersStatusBreakdown(string $startDate, string $endDate): array
    {
        [$companySql, $companyParams] = $this->ordersCompanyFilter();
        $sql = "
            SELECT status, COUNT(*) as count
            FROM orders 
            WHERE order_date BETWEEN ? AND ?{$companySql}
            GROUP BY status
            ORDER BY count DESC
        ";
        
        return $this->database->fetchAll($sql, array_merge([$startDate, $endDate], $companyParams));
    }
    
    private function getOrdersCompanyBreakdown(string $startDate, string $endDate): array
    {
        [$companySql, $companyParams] = $this->ordersCompanyFilter('o');
        $sql = "
            SELECT c.name as company_name, COUNT(o.id) as count
            FROM orders o
            JOIN companies c ON o.company_id = c.id
            WHERE o.order_date BETWEEN ? AND ?{$companySql}
            GROUP BY c.id, c.name
            ORDER BY count DESC
        ";
        
        return $this->database->fetchAll($sql, array_merge([$startDate, $endDate], $companyParams));
    }
    
    private function getDispatchesSummary(string $startDate, string $endDate): array
    {
        [$filter, $params] = $this->dispatchFilter();
        $sql = "
            SELECT 
                COUNT(*) as total_dispatches,
                COALESCE(SUM(d.dispatch_qty_trucks), 0) as total_trucks,
                ROUND(COUNT(*) / GREATEST(DATEDIFF(?, ?), 1), 1) as avg_per_day,
                COUNT(DISTINCT d.order_id) as active_orders
            FROM dispatches d
            JOIN orders o ON d.order_id = o.id
            WHERE d.dispatch_date BETWEEN ? AND ?{$filter}
        ";
        
        return $this->database->fetch($sql, array_merge([$endDate, $startDate, $startDate, $endDate], $params)) ?: [];
    }
    
    private function getDispatchesCompanyBreakdown(string $startDate, string $endDate): array
    {
        [$filter, $params] = $this->dispatchFilter();
        $sql = "
            SELECT c.name as company_name, COUNT(d.id) as count
            FROM dispatches d
            JOIN orders o ON d.order_id = o.id
            JOIN companies c ON o.company_id = c.id
            WHERE d.dispatch_date BETWEEN ? AND ?{$filter}
            GROUP BY c.id, c.name
            ORDER BY count DESC
        ";
        
        return $this->database->fetchAll($sql, array_merge([$startDate, $endDate], $params));
    }
    
    private function getDispatchesDailyTrend(string $startDate, string $endDate): array
    {
        [$filter, $params] = $this->dispatchFilter();
        $sql = "
            SELECT d.dispatch_date as date, COUNT(*) as count
            FROM dispatches d
            JOIN orders o ON d.order_id = o.id
            WHERE d.dispatch_date BETWEEN ? AND ?{$filter}
            GROUP BY d.dispatch_date
            ORDER BY d.dispatch_date ASC
        ";
        
        return $this->database->fetchAll($sql, array_merge([$startDate, $endDate], $params));
    }
    
    private function getPendingAnalytics(array $filters): array
    {
        [$from, $where, $params] = OrderRepository::listingSql($filters);
        $priority = OrderRepository::prioritySql();
        $loads = 'LEFT JOIN (' . DispatchSchema::activeTrucksByOrderSql() . ') d ON o.id = d.order_id';
        $remaining = 'o.order_qty_trucks - COALESCE(d.total_dispatched, 0)';

        $summary = $this->database->fetch("
            SELECT CURDATE() as as_of_date,
                COUNT(*) as total_pending,
                COUNT(CASE WHEN {$priority} = 'urgent' THEN 1 END) as urgent_pending,
                COALESCE(SUM({$remaining}), 0) as pending_trucks,
                COALESCE(ROUND(AVG(DATEDIFF(CURDATE(), o.order_date)), 0), 0) as avg_age
            {$from} {$loads}
            WHERE {$where}
        ", $params);

        $byPriority = $this->database->fetchAll("
            SELECT {$priority} as priority, COUNT(*) as count
            {$from}
            WHERE {$where}
            GROUP BY {$priority}
            ORDER BY count DESC
        ", $params);

        $byCompany = $this->database->fetchAll("
            SELECT c.name as company_name, COUNT(o.id) as count
            {$from}
            WHERE {$where}
            GROUP BY c.id, c.name
            ORDER BY count DESC
        ", $params);

        $urgent = $this->database->fetchAll("
            SELECT o.id, o.order_no, pt.name as party_name, {$remaining} as pending_trucks
            {$from} {$loads}
            WHERE {$where} AND {$priority} = 'urgent'
            ORDER BY o.order_date ASC, o.id ASC
            LIMIT 10
        ", $params);

        return [
            'summary' => $summary,
            'priority_breakdown' => $byPriority,
            'company_breakdown' => $byCompany,
            'urgent_orders' => $urgent,
        ];
    }
    
    private function getPartyAnalytics(string $startDate, string $endDate, string $activity, int $limit, int $offset): array
    {
        // Parties are shared. A company relationship can predate the period, but
        // only orders inside the period contribute to the figures or last date.
        [$companySql, $companyParams] = $this->ordersCompanyFilter('o');
        $params = array_merge([$startDate, $endDate], $companyParams);
        $roster = '';
        if ($companyParams) {
            $roster = 'WHERE EXISTS (
                SELECT 1 FROM orders history
                WHERE history.party_id = p.id AND history.company_id = ? AND history.order_date <= ?
            )';
            $params[] = $companyParams[0];
            $params[] = $endDate;
        }
        $having = match ($activity) {
            'active' => 'HAVING total_orders > 0',
            'inactive' => 'HAVING total_orders = 0',
            'high' => 'HAVING total_orders >= 5',
            default => '',
        };
        $rows = $this->database->query("
            SELECT p.id, p.name,
                COUNT(o.id) AS total_orders,
                COALESCE(SUM(o.order_qty_trucks), 0) AS total_trucks,
                COUNT(CASE WHEN o.status IN ('pending', 'partial') THEN 1 END) AS pending_orders,
                MAX(o.order_date) AS last_order_date
            FROM parties p
            LEFT JOIN orders o ON o.party_id = p.id AND o.order_date BETWEEN ? AND ?{$companySql}
            {$roster}
            GROUP BY p.id, p.name
            {$having}
            ORDER BY total_orders DESC, total_trucks DESC, p.name, p.id
        ", $params);

        // One ordered result for the whole selection; only retain the page and leaders.
        $page = $leaders = [];
        $distribution = ['high' => 0, 'one_to_four' => 0, 'inactive' => 0];
        $count = $orders = $trucks = $pending = 0;
        foreach ($rows as $row) {
            $row['total_orders'] = (int)$row['total_orders'];
            $row['total_trucks'] = (int)$row['total_trucks'];
            $row['pending_orders'] = (int)$row['pending_orders'];
            $orders += $row['total_orders'];
            $trucks += $row['total_trucks'];
            $pending += $row['pending_orders'];
            $bucket = match (true) {
                $row['total_orders'] >= 5 => 'high',
                $row['total_orders'] > 0 => 'one_to_four',
                default => 'inactive',
            };
            ++$distribution[$bucket];
            if ($count < 10 && $row['total_orders'] > 0) {
                $leaders[] = $row;
            }
            if ($count >= $offset && count($page) < $limit) {
                $page[] = $row;
            }
            ++$count;
        }

        return [
            'summary' => [
                'total_parties' => $count,
                'active_parties' => $count - $distribution['inactive'],
                'inactive_parties' => $distribution['inactive'],
                'total_orders' => $orders,
                'total_trucks' => $trucks,
                'pending_orders' => $pending,
                'avg_orders_per_party' => $count ? round($orders / $count, 1) : 0,
            ],
            'parties' => $page,
            'top_performers' => $leaders,
            'top_parties' => $leaders,
            'activity_distribution' => $distribution,
            'pagination' => [
                'total' => $count, 'limit' => $limit, 'offset' => $offset,
                'has_more' => $offset + count($page) < $count,
            ],
        ];
    }
}
