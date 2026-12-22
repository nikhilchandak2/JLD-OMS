<?php

namespace Tests;

use App\Controllers\WebController;
use App\Repositories\OrderRepository;
use App\Services\DashboardService;
use App\Support\CompanyContext;

class WorkspaceNavigationTest extends DatabaseTestCase
{
    private int $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->createCompany();
        $this->createCompany();
        CompanyContext::setActiveCompanyId($this->company);
        $_SESSION += [
            'user_id' => $this->createUser()['id'], 'user_role' => 'admin',
            'user_name' => 'Test User', 'user_email' => 'fixture@example.test',
        ];
    }

    public function testDispatchDestinationsMatchPageAccessAndCurrentTab(): void
    {
        $pages = [
            '/dispatch' => 'dispatchDashboard', '/dispatch/handoffs' => 'dispatchHandoffs',
            '/dispatch/history' => 'dispatchHistory', '/dispatch/daily' => 'dispatchDaily',
            '/dispatch/invoices' => 'dispatchInvoices', '/dispatch/uploads' => 'dispatchUploads',
            '/dispatch/reject-transfers' => 'dispatchRejectTransfers',
        ];
        $menuPaths = [
            '/dispatch' => ['admin', 'dispatch', 'order_processing'],
            '/dispatch/history' => ['admin', 'dispatch', 'order_processing', 'entry'],
            '/dispatch/handoffs' => ['admin', 'accounts'],
            '/dispatch/daily' => ['admin', 'dispatch', 'order_processing', 'entry'],
        ];
        $currentMenu = [
            '/dispatch' => '/dispatch',
            '/dispatch/handoffs' => '/dispatch/handoffs',
            '/dispatch/history' => '/dispatch/history',
            '/dispatch/reject-transfers' => '/dispatch/history',
            '/dispatch/daily' => '/dispatch/daily',
            '/dispatch/invoices' => '/dispatch/daily',
            '/dispatch/uploads' => '/dispatch/daily',
        ];
        foreach (['entry', 'dispatch', 'order_processing', 'accounts', 'sales', 'crm', 'view', 'admin'] as $role) {
            $home = $this->render($role, '/orders', 'orders');
            if ($home[0] !== 200) {
                $home = $this->render($role, '/dispatch/handoffs', 'dispatchHandoffs');
            }
            self::assertSame(200, $home[0], $role);
            $menu = $this->menu($home[1]);
            foreach ($menuPaths as $path => $roles) {
                self::assertSame(in_array($role, $roles, true), str_contains($menu, 'href="' . $path . '"'), "$role menu $path");
            }
            foreach (['/dispatch/invoices', '/dispatch/uploads', '/dispatch/reject-transfers'] as $hidden) {
                self::assertStringNotContainsString('href="' . $hidden . '"', $menu, "$role sidebar $hidden");
            }
            foreach ($pages as $path => $method) {
                [$status, $html] = $this->render($role, $path . '?page=1', $method);
                self::assertContains($status, [200, 403], "$role: $path");
                if ($status !== 200) {
                    continue;
                }
                $pageMenu = $this->menu($html);
                self::assertSame(1, substr_count($pageMenu, 'aria-current="page"'), "$role: $path");
                self::assertStringContainsString('href="' . $currentMenu[$path] . '" aria-current="page"', $pageMenu, "$role: $path");
                if (in_array($path, ['/dispatch/daily', '/dispatch/invoices', '/dispatch/uploads'], true)) {
                    self::assertStringContainsString('href="/dispatch/invoices"', $html, "$role: $path");
                    self::assertStringContainsString('href="/dispatch/uploads"', $html, "$role: $path");
                }
                if (in_array($path, ['/dispatch/history', '/dispatch/reject-transfers'], true)) {
                    self::assertStringContainsString('href="/dispatch/reject-transfers"', $html, "$role: $path");
                }
            }
        }
    }

    public function testWorkspaceLinksAndCompanySelectionAreRoleAware(): void
    {
        foreach (['admin', 'accounts', 'sales', 'entry', 'crm', 'marketing', 'technical', 'operator', 'view', 'dispatch', 'order_processing'] as $role) {
            [$uri, $method] = match ($role) {
                'operator' => ['/vehicles', 'vehicles'],
                'technical', 'marketing', 'crm' => ['/visit-requests', 'visitRequests'],
                'accounts' => ['/dispatch/handoffs', 'dispatchHandoffs'],
                default => ['/orders', 'orders'],
            };
            [$code, $html] = $this->render($role, $uri, $method);
            self::assertSame(200, $code, $role);
            self::assertStringContainsString('id="companySwitcherBtn"', $html, $role);
            self::assertStringContainsString('onclick="switchCompany(', $html, $role);
            $menu = $this->menu($html);
            preg_match_all('~href="([^"]+)"~', $menu, $links);
            self::assertNotEmpty($links[1], $role);
            self::assertSame($links[1], array_values(array_unique($links[1])), $role);
            self::assertSame(in_array($role, ['admin', 'accounts', 'sales', 'entry', 'crm'], true),
                in_array('/data-feeds', $links[1], true), $role);
            self::assertSame(in_array($role, ['admin', 'entry', 'order_processing', 'sales', 'crm'], true),
                in_array('/orders/new', $links[1], true), $role);
            self::assertSame($role === 'admin', in_array('/admin/users', $links[1], true), $role);
        }

        foreach (['admin' => ['/admin/outstanding', 'outstanding'], 'accounts' => ['/admin/outstanding', 'outstanding']] as $role => [$path, $method]) {
            [$code, $html] = $this->render($role, $path, $method);
            self::assertSame(200, $code, $role);
            $menu = $this->menu($html);
            self::assertStringContainsString('href="/admin/outstanding"', $menu, $role);
            self::assertStringContainsString('id="companySwitcherBtn"', $html, $role);
            self::assertSame(1, substr_count($menu, 'aria-current="page"'));
            self::assertStringContainsString('href="/admin/outstanding" aria-current="page"', $menu, $role);
        }
        [$denied] = $this->render('sales', '/admin/outstanding', 'outstanding');
        self::assertSame(403, $denied);

        $crmPages = [
            '/crm' => 'crm', '/crm/deals' => 'crmDeals', '/crm/deals/new' => 'crmDealNew',
            '/crm/pipeline' => 'crmPipeline', '/crm/visits/new' => 'crmVisitNew',
            '/crm/visits/overdue' => 'crmVisitsOverdue', '/crm/dormancy' => 'crmDormancy',
            '/crm/forecasts' => 'crmForecasts', '/crm/intake' => 'crmTechIntakeIndex',
            '/crm/technical-queue' => 'crmTechnicalQueue', '/crm/escalations' => 'crmEscalations',
            '/visit-requests' => 'visitRequests',
        ];
        foreach (['admin', 'crm', 'sales', 'entry', 'marketing', 'technical'] as $role) {
            $home = $this->render($role, $role === 'technical' ? '/crm/intake' : '/crm', $role === 'technical' ? 'crmTechIntakeIndex' : 'crm');
            self::assertSame(200, $home[0], $role);
            $menu = $this->menu($home[1]);
            foreach ($crmPages as $path => $method) {
                [$status, $html] = $this->render($role, $path, $method);
                self::assertContains($status, [200, 403], "$role: $path");
                self::assertSame($status === 200, str_contains($menu, 'href="' . $path . '"'), "$role: $path");
                if ($status !== 200) {
                    continue;
                }
                self::assertSame(1, substr_count($this->menu($html), 'aria-current="page"'), "$role: $path");
                self::assertStringContainsString('href="' . $path . '" aria-current="page"', $this->menu($html), "$role: $path");
                self::assertStringContainsString('id="companySwitcherBtn"', $html, "$role: $path");
                self::assertStringContainsString('onclick="switchCompany(', $html, "$role: $path");
            }
            [$partyStatus, $partyHtml] = $this->render($role, '/crm/parties/1', 'crmPartyDetail', ['1']);
            if ($partyStatus === 200) {
                self::assertStringNotContainsString('href="/crm" aria-current="page"', $this->menu($partyHtml), "$role party detail");
                self::assertStringContainsString('<details open>', str_replace("\n", '', $this->menu($partyHtml)), "$role party detail");
                self::assertStringContainsString('id="companySwitcherBtn"', $partyHtml, "$role party detail");
            }
            [$briefingStatus] = $this->render($role, '/crm/parties/1/briefing', 'crmPartyBriefing', ['1']);
            self::assertSame($role === 'technical' ? 403 : 200, $briefingStatus, "$role briefing");
        }

        $reportPages = [
            '/reports' => 'reports', '/reports/daily-dispatch' => 'dailyDispatchReport',
            '/orders/analytics' => 'ordersAnalytics', '/analytics/pending' => 'analyticsPending',
            '/analytics/parties' => 'analyticsParties',
        ];
        foreach (['admin', 'view', 'entry', 'dispatch', 'order_processing', 'sales', 'accounts'] as $role) {
            $home = $this->render($role, $role === 'accounts' ? '/dispatch/handoffs' : '/orders', $role === 'accounts' ? 'dispatchHandoffs' : 'orders');
            if ($home[0] !== 200) {
                $home = $this->render($role, '/reports/daily-dispatch', 'dailyDispatchReport');
            }
            self::assertSame(200, $home[0], $role);
            $menu = $this->menu($home[1]);
            foreach ($reportPages as $path => $method) {
                [$status, $html] = $this->render($role, $path, $method);
                self::assertContains($status, [200, 302, 403], "$role: $path");
                self::assertSame($status === 200, str_contains($menu, 'href="' . $path . '"'), "$role: $path");
                if ($status !== 200) {
                    continue;
                }
                self::assertSame(1, substr_count($this->menu($html), 'aria-current="page"'), "$role: $path");
                self::assertStringContainsString('href="' . $path . '" aria-current="page"', $this->menu($html), "$role: $path");
                self::assertStringContainsString('id="companySwitcherBtn"', $html, "$role: $path");
                self::assertStringContainsString('onclick="switchCompany(', $html, "$role: $path");
            }
        }
        [$legacyStatus, $legacyHtml] = $this->render('admin', '/analytics/orders', 'analyticsOrders');
        self::assertSame(200, $legacyStatus);
        self::assertStringContainsString('href="/orders/analytics" aria-current="page"', $this->menu($legacyHtml));
        self::assertStringContainsString('id="companySwitcherBtn"', $legacyHtml);

        foreach (['/dashboard' => 'dashboard', '/analytics/parties' => 'analyticsParties', '/orders/analytics' => 'ordersAnalytics'] as $path => $method) {
            [$code, $html] = $this->render('admin', $path, $method);
            self::assertSame(200, $code);
            self::assertStringContainsString('id="companySwitcherBtn"', $html);
            self::assertSame(1, substr_count($this->menu($html), 'aria-current="page"'));
        }

        $fleetPages = [
            '/vehicles' => 'vehicles', '/tracking' => 'tracking', '/trips' => 'trips',
            '/dumper-assignment' => 'dumperAssignment', '/geofences' => 'geofences', '/fuel' => 'fuel',
        ];
        foreach (['admin', 'operator', 'entry', 'accounts'] as $role) {
            $home = $this->render($role, $role === 'operator' ? '/vehicles' : ($role === 'accounts' ? '/admin/outstanding' : '/orders'), $role === 'operator' ? 'vehicles' : ($role === 'accounts' ? 'outstanding' : 'orders'));
            self::assertSame(200, $home[0], $role);
            $menu = $this->menu($home[1]);
            foreach ($fleetPages as $path => $method) {
                [$status, $html] = $this->render($role, $path, $method);
                self::assertContains($status, [200, 403], "$role: $path");
                self::assertSame($status === 200, str_contains($menu, 'href="' . $path . '"'), "$role: $path");
                if ($status !== 200) {
                    continue;
                }
                self::assertSame(1, substr_count($this->menu($html), 'aria-current="page"'), "$role: $path");
                self::assertStringContainsString('href="' . $path . '" aria-current="page"', $this->menu($html), "$role: $path");
                self::assertStringContainsString('id="companySwitcherBtn"', $html, "$role: $path");
                self::assertStringContainsString('onclick="switchCompany(', $html, "$role: $path");
            }
        }
        [$wheelsStatus, $wheelsHtml] = $this->render('admin', '/tracking/wheelseye-data', 'wheelseyeData');
        self::assertSame(200, $wheelsStatus);
        self::assertStringContainsString('href="/tracking" aria-current="page"', $this->menu($wheelsHtml));
        self::assertStringContainsString('id="companySwitcherBtn"', $wheelsHtml);

        $payrollPages = [
            '/payroll' => 'payroll', '/payroll/employees' => 'payrollEmployees',
            '/payroll/attendance' => 'payrollAttendance',
            '/payroll/runs' => 'payrollRuns', '/payroll/establishments' => 'payrollEstablishments',
        ];
        foreach (['admin', 'accounts'] as $role) {
            [$rulesStatus] = $this->render($role, '/payroll/rules', 'payrollRules');
            self::assertContains($rulesStatus, [302, 403], "$role: /payroll/rules");
            self::assertFalse(str_contains($this->menu($this->render($role, '/payroll', 'payroll')[1]), 'href="/payroll/rules"'), "$role: payroll menu");
        }
        foreach (['admin', 'accounts', 'entry'] as $role) {
            $home = $this->render($role, $role === 'accounts' ? '/admin/outstanding' : '/orders', $role === 'accounts' ? 'outstanding' : 'orders');
            self::assertSame(200, $home[0], $role);
            $menu = $this->menu($home[1]);
            foreach ($payrollPages as $path => $method) {
                [$status, $html] = $this->render($role, $path, $method);
                self::assertContains($status, [200, 403], "$role: $path");
                self::assertSame($status === 200, str_contains($menu, 'href="' . $path . '"'), "$role: $path");
                if ($status !== 200) {
                    continue;
                }
                self::assertSame(1, substr_count($this->menu($html), 'aria-current="page"'), "$role: $path");
                self::assertStringContainsString('href="' . $path . '" aria-current="page"', $this->menu($html), "$role: $path");
                self::assertStringContainsString('id="companySwitcherBtn"', $html, "$role: $path");
            }
        }
        [$runStatus, $runHtml] = $this->render('admin', '/payroll/runs/3', 'payrollRunDetail', ['3']);
        self::assertSame(200, $runStatus);
        self::assertStringContainsString('href="/payroll/runs" aria-current="page"', $this->menu($runHtml));
        self::assertStringContainsString('id="companySwitcherBtn"', $runHtml);

        $adminPages = [
            '/admin/parties' => 'parties', '/admin/products' => 'products',
            '/admin/users' => 'users', '/admin/payroll-rules' => 'adminPayrollRules',
            '/admin/busy-integration' => 'busyIntegration',
        ];
        foreach (['admin', 'accounts', 'entry', 'sales', 'crm'] as $role) {
            $home = $this->render($role, $role === 'accounts' ? '/admin/outstanding' : ($role === 'crm' ? '/crm' : '/orders'), $role === 'accounts' ? 'outstanding' : ($role === 'crm' ? 'crm' : 'orders'));
            self::assertSame(200, $home[0], $role);
            $menu = $this->menu($home[1]);
            foreach ($adminPages as $path => $method) {
                [$status, $html] = $this->render($role, $path, $method);
                self::assertContains($status, [200, 403], "$role: $path");
                self::assertSame($status === 200, str_contains($menu, 'href="' . $path . '"'), "$role: $path");
                if ($status !== 200) {
                    continue;
                }
                self::assertSame(1, substr_count($this->menu($html), 'aria-current="page"'), "$role: $path");
                self::assertStringContainsString('href="' . $path . '" aria-current="page"', $this->menu($html), "$role: $path");
                self::assertStringContainsString('id="companySwitcherBtn"', $html, "$role: $path");
                self::assertStringContainsString('onclick="switchCompany(', $html, "$role: $path");
            }
        }
        [$importStatus, $importHtml] = $this->render('admin', '/admin/parties/import', 'partiesImport');
        self::assertSame(200, $importStatus);
        self::assertStringContainsString('href="/admin/parties" aria-current="page"', $this->menu($importHtml));
        self::assertStringContainsString('id="companySwitcherBtn"', $importHtml);
    }

    public function testOldOpenOrdersAndBillingSearchMatchDashboardScope(): void
    {
        $product = $this->createProduct();
        $delivery = $this->createParty();
        $billing = $this->createParty();
        $billingName = $this->database->fetch('SELECT name FROM parties WHERE id = ?', [$billing])['name'];
        foreach (['pending', 'partial', 'completed'] as $status) {
            $this->database->execute(
                'INSERT INTO orders (company_id, order_no, order_date, product_id, order_qty_trucks,
                    party_id, bill_to_other_party, billing_party_id, created_by, status)
                 VALUES (?, ?, CURDATE() - INTERVAL 70 DAY, ?, 2, ?, 1, ?, ?, ?)',
                [$this->company, $this->uniqueSuffix(), $product, $delivery, $billing, $_SESSION['user_id'], $status]
            );
        }
        $summary = (new DashboardService())->getSummaryStats($this->company);
        $repo = new OrderRepository();
        $scope = ['company_id' => $this->company];
        self::assertSame(3, $summary['totals']['orders']);
        self::assertCount($summary['totals']['orders'], $repo->findAll($scope));
        $open = $scope + ['status' => 'pending,partial'];
        self::assertEquals(2, $summary['pending']['orders']);
        self::assertCount((int)$summary['pending']['orders'], $repo->findAll($open));
        self::assertSame(0, $repo->count($open + ['party_id' => $billing]));
        self::assertSame(2, $repo->count($open + ['party_id' => $delivery]));
        $matches = $repo->findAll($open + ['party_search' => $billingName]);
        self::assertCount(2, $matches);
        self::assertSame($billingName, $matches[0]->toArray()['billing_party_name']);
    }

    private function menu(string $html): string
    {
        self::assertSame(1, preg_match('~<nav class="oms-menu".*?</nav>~s', $html, $match));
        return $match[0];
    }

    private function render(string $role, string $uri, string $method, array $args = []): array
    {
        $_SESSION['user_role'] = $role;
        $oldUri = $_SERVER['REQUEST_URI'] ?? null;
        $oldStatus = http_response_code();
        $_SERVER['REQUEST_URI'] = $uri;
        http_response_code(200);
        ob_start();
        try {
            (new WebController())->$method(...$args);
            return [http_response_code(), ob_get_contents()];
        } finally {
            ob_end_clean();
            http_response_code($oldStatus ?: 200);
            if ($oldUri === null) {
                unset($_SERVER['REQUEST_URI']);
            } else {
                $_SERVER['REQUEST_URI'] = $oldUri;
            }
        }
    }
}
