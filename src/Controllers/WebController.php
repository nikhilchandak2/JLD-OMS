<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Middleware\CsrfMiddleware;
use App\Support\CompanyContext;
use App\Repositories\BusyDailyInvoiceRepository;
use App\Repositories\CompanyRepository;

class WebController
{
    private AuthService $authService;
    
    public function __construct()
    {
        $this->authService = new AuthService();
    }
    
    public function loginForm(): void
    {
        if ($this->authService->isAuthenticated()) {
            $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
            if (strpos($ua, 'JLDCrmApp') !== false) {
                header('Location: /crm');
                return;
            }
            $user = $this->authService->getCurrentUser();
            $home = ($user['role'] ?? '') === 'admin' ? '/dashboard' : $this->getDefaultHomeForRole($user['role'] ?? '');
            header('Location: ' . $home);
            return;
        }
        
        $google = new \App\Services\GoogleAuthService();
        $googleError = (string)($_SESSION['google_login_error'] ?? ($_GET['error'] ?? ''));
        unset($_SESSION['google_login_error']);
        $redirect = $google->sanitizeRedirect((string)($_GET['redirect'] ?? ''), '');

        $this->renderTemplate('login', [
            'title' => 'Login',
            'csrf_token' => CsrfMiddleware::getToken(),
            'google_enabled' => $google->isConfigured(),
            'google_domains' => $google->allowedDomains(),
            'google_error' => $googleError,
            'redirect' => $redirect,
        ]);
    }
    
    public function dashboard(): void
    {
        $this->requireAuth();
        $user = $this->authService->getCurrentUser();
        // Main dashboard is for admin only; others redirect to their default section
        if (!$this->authService->hasRole('admin')) {
            header('Location: ' . $this->getDefaultHomeForRole($user['role'] ?? ''));
            return;
        }
        $this->renderTemplate('dashboard', [
            'title' => 'Dashboard',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    private function getDefaultHomeForRole(string $role): string
    {
        $homes = [
            'order_processing' => '/orders',
            'entry' => '/orders',
            'view' => '/orders',
            'accounts' => '/admin/outstanding',
            'operator' => '/vehicles',
            'crm' => '/crm',
            'sales' => '/orders',
            'dispatch' => '/dispatch',
            'marketing' => '/crm',
            'technical' => '/crm',
        ];
        return $homes[$role] ?? '/orders';
    }
    
    public function orders(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'order_processing', 'entry', 'view', 'sales', 'dispatch', 'crm'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Orders access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('orders', [
            'title' => 'Orders',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function newOrder(): void
    {
        $this->requireAuth();
        
        $user = $this->authService->getCurrentUser();
        
        if (!$this->authService->hasAnyRole(['entry', 'admin', 'order_processing', 'sales', 'crm'])) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'You do not have permission to create orders.'
            ]);
            return;
        }
        
        $this->renderTemplate('new-order', [
            'title' => 'New Order',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function orderDetail(int $id): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'order_processing', 'entry', 'view', 'sales', 'dispatch', 'crm'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Orders access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('order-detail', [
            'title' => 'Order Details',
            'user' => $user,
            'order_id' => $id,
            'can_edit_orders' => $this->authService->hasAnyRole(['admin', 'order_processing', 'entry', 'sales', 'crm']),
            'can_delete_orders' => $this->authService->hasRole('admin'),
            'can_force_delete_orders' => $this->authService->hasRole('admin'),
            'can_delete_dispatches' => $this->authService->hasRole('admin'),
            'can_download_eway' => $this->authService->hasAnyRole(['admin', 'order_processing', 'entry', 'view', 'sales', 'dispatch']),
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function dispatchHandoffs(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'accounts'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Invoice review is for Accounts and Admin.']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $canReview = $this->authService->hasAnyRole(['admin', 'accounts']);
        $invoiceReview = [];
        if ($canReview) {
            CompanyContext::initializeForUser();
        }
        $companyId = CompanyContext::getActiveCompanyId();
        $reviewPage = max(1, min(1000000, (int)($_GET['review_page'] ?? 1)));
        $reviewLimit = 20;
        if ($canReview && $companyId) {
            $invoiceReview = (new BusyDailyInvoiceRepository())->findDaily([
                'company_id' => $companyId,
                'mapping_status' => 'accounts_review',
                'limit' => $reviewLimit,
                'offset' => ($reviewPage - 1) * $reviewLimit,
            ]);
        }
        $this->renderTemplate('dispatch-handoffs', [
            'title' => 'Invoice review',
            'invoice_review' => $invoiceReview,
            'review_page' => $reviewPage,
            'review_limit' => $reviewLimit,
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken(),
            'can_ack_sales' => $this->authService->hasAnyRole(['admin', 'dispatch', 'order_processing']),
            'can_create_accounts' => $this->authService->hasAnyRole(['admin', 'dispatch', 'order_processing', 'accounts']),
            'can_ack_accounts' => $canReview,
        ]);
    }

    /**
     * Dispatch dashboard – queue of pending/partial orders awaiting dispatch.
     */
    public function dispatchDashboard(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'dispatch', 'order_processing'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Dispatch access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('dispatch-dashboard', [
            'title' => 'Dispatch Dashboard',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    /** Full dispatch history with filters, pagination, and reject/transfer actions. */
    public function dispatchHistory(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'dispatch', 'order_processing', 'entry'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Dispatch access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('dispatch-history', [
            'title' => 'History',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    /** Rejected and transferred trucks — dedicated list with date filters. */
    public function dispatchRejectTransfers(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'dispatch', 'order_processing', 'entry'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Dispatch access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('dispatch-reject-transfers', [
            'title' => 'Rejected trucks',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    /** Daily Busy CSV invoices — mapped and unmapped (no portal order). */
    public function dispatchDaily(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'dispatch', 'order_processing', 'entry'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Dispatch access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('dispatch-daily', [
            'title' => "Today's Busy invoices",
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    /** Busy invoice CSV/PDF upload history. */
    public function dispatchUploads(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'dispatch', 'order_processing', 'entry'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Dispatch access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('dispatch-uploads', [
            'title' => 'Upload history',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    /** All individual invoices list (alternative to grouped upload view). */
    public function dispatchInvoices(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'dispatch', 'order_processing', 'entry'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Dispatch access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('dispatch-invoices', [
            'title' => 'All invoices',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    /**
     * Visit requests – marketing raises client visit requests, technical team executes them.
     */
    public function visitRequests(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'marketing', 'technical', 'crm'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Visit requests access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('visit-requests', [
            'title' => 'Visit Requests',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function reports(): void
    {
        $this->requireAuth();
        if ($this->redirectOrderProcessingIfNeeded()) {
            return;
        }
        
        $user = $this->authService->getCurrentUser();
        
        if (!$this->authService->hasAnyRole(['view', 'admin'])) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'You do not have permission to view reports.'
            ]);
            return;
        }
        
        $this->renderTemplate('reports', [
            'title' => 'Reports',
            'user' => $user,
            'active_company' => CompanyContext::getActiveCompany(),
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function dailyDispatchReport(): void
    {
        $this->requireAuth();

        $user = $this->authService->getCurrentUser();
        if (!$this->authService->hasAnyRole(['admin', 'view', 'order_processing', 'dispatch', 'entry'])) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'You do not have permission to view dispatch reports.'
            ]);
            return;
        }

        $this->renderTemplate('reports-daily-dispatch', [
            'title' => 'Daily Dispatch Report',
            'user' => $user,
            'active_company' => CompanyContext::getActiveCompany(),
            'can_view_all_companies' => $this->authService->hasRole('admin'),
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function users(): void
    {
        $this->requireAuth();
        
        $user = $this->authService->getCurrentUser();
        
        // Check permissions
        if (!$this->authService->hasRole('admin')) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'You do not have permission to manage users.'
            ]);
            return;
        }
        
        $this->renderTemplate('users', [
            'title' => 'User Management',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function creditApprovalsPage(): void
    {
        $this->requireAuth();

        $user = $this->authService->getCurrentUser();

        if (!$this->authService->hasRole('admin')) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'Admin access required'
            ]);
            return;
        }

        $this->renderTemplate('admin/credit-approvals', [
            'title' => 'Credit Approvals',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken(),
            'override_id' => 0,
        ]);
    }

    public function creditOverrideDetail(string $id): void
    {
        $this->requireAuth();

        $user = $this->authService->getCurrentUser();

        if (!$this->authService->hasRole('admin')) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'Admin access required'
            ]);
            return;
        }

        $this->renderTemplate('admin/credit-approvals', [
            'title' => 'Credit Approval',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken(),
            'override_id' => (int)$id,
        ]);
    }
    
    public function parties(): void
    {
        $this->requireAuth();
        
        $user = $this->authService->getCurrentUser();
        
        if (!$this->authService->hasAnyRole(['entry', 'admin', 'accounts', 'crm', 'sales', 'marketing'])) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'You do not have permission to manage parties.'
            ]);
            return;
        }
        
        $this->renderTemplate('parties', [
            'title' => 'Party Management',
            'user' => $user,
            'can_delete_parties' => $this->authService->hasRole('admin'),
            'can_open_crm' => $this->authService->hasAnyRole(['entry', 'admin', 'crm', 'sales', 'marketing', 'technical']),
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function partiesImport(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['entry', 'admin', 'accounts', 'crm'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'You do not have permission.']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('parties-import', [
            'title' => 'Import parties',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function adminImportBills(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'accounts'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Admin or Accounts access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('admin/import-bills', [
            'title' => 'Import bills (Busy)',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function products(): void
    {
        $this->requireAuth();
        
        $user = $this->authService->getCurrentUser();
        
        if (!$this->authService->hasAnyRole(['entry', 'admin', 'accounts'])) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'You do not have permission to manage products.'
            ]);
            return;
        }
        
        $this->renderTemplate('products', [
            'title' => 'Product Management',
            'user' => $user,
            'is_admin' => $this->authService->hasRole('admin'),
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function productsImport(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasRole('admin')) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'Admin access required to import products.',
            ]);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('products-import', [
            'title' => 'Import products',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken(),
        ]);
    }
    
    public function analyticsOrders(): void
    {
        $this->requireAuth();
        if ($this->redirectOrderProcessingIfNeeded()) {
            return;
        }
        if (!$this->authService->hasAnyRole(['admin', 'entry', 'view'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Orders analytics access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('analytics-orders', [
            'title' => 'Orders Analytics - JLD Minerals',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function analyticsDispatches(): void
    {
        $this->requireAuth();
        if ($this->redirectOrderProcessingIfNeeded()) {
            return;
        }
        if (!$this->authService->hasAnyRole(['admin', 'entry', 'view'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Orders analytics access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('analytics-dispatches', [
            'title' => 'Dispatches Analytics - JLD Minerals',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function analyticsPending(): void
    {
        $this->requireAuth();
        if ($this->redirectOrderProcessingIfNeeded()) {
            return;
        }
        if (!$this->authService->hasAnyRole(['admin', 'entry', 'view'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Orders analytics access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('analytics-pending', [
            'title' => 'Pending Orders Analytics - JLD Minerals',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function analyticsParties(): void
    {
        $this->requireAuth();
        if ($this->redirectOrderProcessingIfNeeded()) {
            return;
        }
        if (!$this->authService->hasAnyRole(['admin', 'entry', 'view'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Orders analytics access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('analytics-parties', [
            'title' => 'Parties Analytics - JLD Minerals',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function vehicles(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'operator'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Vehicle tracking access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('vehicles', [
            'title' => 'Vehicles',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function tracking(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'operator'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Vehicle tracking access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('tracking', [
            'title' => 'Live Tracking',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken(),
            'mapbox_token' => $_ENV['MAPBOX_ACCESS_TOKEN'] ?? '',
        ]);
    }

    public function wheelseyeData(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'operator'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Vehicle tracking access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('tracking-wheelseye-data', [
            'title' => 'WheelsEye Pulled Data',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function trips(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'operator'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Vehicle tracking access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('trips', [
            'title' => 'Trips',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function geofences(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'operator'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Vehicle tracking access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('geofences', [
            'title' => 'Geofences',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function fuel(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'operator'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Vehicle tracking access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('fuel', [
            'title' => 'Fuel Management',
            'user' => $user,
            'can_delete_fuel_uploads' => $this->authService->hasRole('admin'),
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function dumperAssignment(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'operator'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Vehicle tracking access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('dumper-assignment', [
            'title' => 'Dumper Assignment',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    /**
     * Export Documents (Nepal) – separate module from OMS orders/tracking/admin.
     * Used only for Nepal export: Commercial Invoice, Tax Invoice, Packing List, etc.
     */
    public function exportDocuments(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'accounts'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Export documents access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('export/index', [
            'title' => 'Nepal Export Documents',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    /**
     * TDS classification – Busy outward vouchers by Price slab / Material Centre. Accounts + admin.
     */
    public function tds(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'accounts'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Admin or Accounts access required']);
            return;
        }
        $this->renderTemplate('admin/tds', [
            'title' => 'TDS',
            'user' => $this->authService->getCurrentUser(),
            'can_delete_tds' => $this->authService->hasRole('admin'),
            'csrf_token' => CsrfMiddleware::getToken(),
        ]);
    }

    /**
     * Email & WhatsApp reminders – runs external Python script. Accounts + admin only.
     */
    public function outstanding(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'accounts'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Accounts access required']);
            return;
        }
        $this->renderTemplate('admin/outstanding', [
            'title' => 'Outstanding',
            'user' => $this->authService->getCurrentUser(),
            'csrf_token' => CsrfMiddleware::getToken(),
        ]);
    }

    public function reminders(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'accounts'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Reminders access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        CompanyContext::initializeForUser();
        $this->renderTemplate('admin/reminders', [
            'title' => 'Email & WhatsApp Reminders',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken(),
            'reminder_default_company' => \App\Support\ReminderCompany::fromActiveCompany(),
        ]);
    }

    public function reminderReports(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'accounts'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Reminders access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        CompanyContext::initializeForUser();
        $company = \App\Support\ReminderCompany::fromActiveCompany();
        $this->renderTemplate('admin/reminder-reports', [
            'title' => 'Reminder delivery reports',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken(),
            'reminder_default_company' => $company,
            'reminder_reports' => $company ? \App\Support\ReminderReportStore::listForCompany($company) : [],
        ]);
    }

    /**
     * CRM – Customer Relationship Management (funnel, contacts, activities, samples, receivables).
     * Uses Parties as accounts; no separate leads/deals.
     */
    public function crm(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'crm', 'entry', 'sales', 'marketing'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'CRM access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('crm/index', [
            'title' => 'CRM',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function crmFunnel(): void
    {
        $this->requireAuth();
        header('Location: /crm/deals', true, 302);
        exit;
    }

    public function crmPartyNew(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['entry', 'admin', 'crm', 'sales', 'marketing'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'CRM access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('crm/party-new', [
            'title' => 'Add new company - CRM',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function crmPartyBriefing(string $id): void
    {
        $this->requireAuth();
        if (!(new \App\Services\BriefingPolicy())->can($this->authService->getCurrentUser()['role'] ?? null, \App\Services\BriefingPolicy::VIEW)) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Account briefing is not available for this role.']);
            return;
        }
        $this->renderCrmDealPage('crm/briefing', 'Account briefing', [
            'party_id' => (int)$id,
            'can_write_handover' => $this->authService->hasAnyRole(['admin', 'crm', 'sales']),
        ]);
    }

    public function crmPartyDetail(string $id): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['entry', 'admin', 'crm', 'sales', 'marketing', 'technical'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'CRM access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('crm/party-detail', [
            'title' => 'Party - CRM',
            'user' => $user,
            'party_id' => (int)$id,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function crmImportReceivables(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['entry', 'admin', 'crm'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'CRM access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('crm/import-receivables', [
            'title' => 'Import receivables - CRM',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }

    public function crmDeals(): void
    {
        $this->renderCrmDealPage('crm/deals', 'Deals - CRM');
    }

    public function crmDealNew(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'crm', 'sales', 'entry'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'You do not have permission to capture an enquiry.']);
            return;
        }
        $this->renderCrmDealPage('crm/deal-new', 'New enquiry - CRM');
    }

    public function crmDealDetail(string $id): void
    {
        $this->renderCrmDealPage('crm/deal-detail', 'Deal - CRM', ['deal_id' => (int)$id]);
    }

    public function crmTechnicalQueue(): void
    {
        $this->renderCrmPipelinePage('crm/technical-queue', 'Technical queue - CRM');
    }

    public function crmTechIntakeIndex(): void
    {
        $this->renderCrmPipelinePage('crm/intake-index', 'Technical intake - CRM');
    }

    public function crmTechIntakeWorkbook(string $id): void
    {
        $this->renderCrmPipelinePage('crm/intake', 'Technical intake workbook - CRM', [
            'party_id' => (int)$id,
            'intake_id' => (int)($_GET['intake_id'] ?? 0),
        ]);
    }

    public function crmVisitNew(): void
    {
        $this->renderCrmDealPage('crm/visit-log', 'Log visit', [
            'party_id' => (int)($_GET['party_id'] ?? 0),
            'deal_id' => (int)($_GET['deal_id'] ?? 0),
        ]);
    }

    public function crmVisitsOverdue(): void
    {
        $this->renderCrmDealPage('crm/visits-overdue', 'Overdue follow-ups');
    }

    public function crmDormancy(): void
    {
        $this->renderCrmDealPage('crm/dormancy', 'Dormant accounts');
    }

    public function crmEscalations(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'crm'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Director inbox is for admin and CRM.']);
            return;
        }
        $this->renderCrmPipelinePage('crm/escalations', 'Escalation inbox');
    }

    public function crmForecasts(): void
    {
        $this->renderCrmDealPage('crm/forecast', 'Monthly forecast');
    }

    public function crmForecastActuals(): void
    {
        $this->requireAuth();
        if (!(new \App\Services\ForecastPolicy())->can($this->authService->getCurrentUser()['role'] ?? null, \App\Services\ForecastPolicy::VIEW_ACTUALS)) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Forecast actuals are not available for this role.']);
            return;
        }
        $this->renderTemplate('crm/forecast-actuals', [
            'title' => 'Forecast vs actual',
            'user' => $this->authService->getCurrentUser(),
            'csrf_token' => CsrfMiddleware::getToken(),
        ]);
    }

    public function crmPipeline(): void
    {
        $this->renderCrmDealPage('crm/pipeline', 'Pipeline');
    }

    public function dataFeeds(): void
    {
        $this->renderDataFeedPage('data-feeds/dashboard', 'Data feeds');
    }

    public function dataFeedsUpload(): void
    {
        $this->requireAuth();
        $role = $this->authService->getCurrentUser()['role'] ?? null;
        if (!(new \App\Services\DataFeedPolicy())->can($role, \App\Services\DataFeedPolicy::UPLOAD)) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Data feed upload is not available for this role.']);
            return;
        }
        $this->renderDataFeedPage('data-feeds/upload', 'Upload data feed');
    }

    public function dataFeedsRun(string $id): void
    {
        $this->renderDataFeedPage('data-feeds/run-detail', 'Feed run', ['run_id' => (int)$id]);
    }

    public function dataFeedsUnmatched(): void
    {
        $this->renderDataFeedPage('data-feeds/unmatched', 'Unmatched parties');
    }

    public function payroll(): void
    {
        $this->renderPayrollPage('payroll/index', 'Payroll');
    }

    public function payrollEmployees(): void
    {
        $this->renderPayrollPage('payroll/employees', 'Employees');
    }

    public function payrollAttendance(): void
    {
        $this->renderPayrollPage('payroll/attendance', 'Attendance');
    }

    public function payrollEmployeeDetail(string $id): void
    {
        $this->renderPayrollPage('payroll/employee-detail', 'Employee', ['employee_id' => (int)$id]);
    }

    public function payrollRuns(): void
    {
        $this->renderPayrollPage('payroll/runs', 'Payroll runs');
    }

    public function payrollRunDetail(string $id): void
    {
        $this->renderPayrollPage('payroll/run-detail', 'Payroll run', ['run_id' => (int)$id]);
    }

    public function payrollPayslip(string $runId, string $employeeId): void
    {
        $this->renderPayrollPage('payroll/payslip', 'Payslip', [
            'run_id' => (int)$runId,
            'employee_id' => (int)$employeeId,
        ]);
    }

    public function payrollEstablishments(): void
    {
        $this->renderPayrollPage('payroll/establishments', 'Establishments');
    }

    public function payrollRules(): void
    {
        $this->requireAuth();
        if ($this->authService->hasRole('admin')) {
            http_response_code(302);
            header('Location: /admin/payroll-rules');
            return;
        }
        http_response_code(403);
        $this->renderTemplate('error', [
            'title' => 'Access Denied',
            'message' => 'Payroll rules are maintained by Admin.',
        ]);
    }

    public function adminPayrollRules(): void
    {
        $this->requireAuth();
        if (!$this->authService->hasRole('admin')) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'Admin access required',
            ]);
            return;
        }
        $this->renderTemplate('admin/payroll-rules', [
            'title' => 'Payroll rules',
            'user' => $this->authService->getCurrentUser(),
            'csrf_token' => CsrfMiddleware::getToken(),
        ]);
    }

    private function renderPayrollPage(string $template, string $title, array $extra = []): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'accounts'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Payroll access required']);
            return;
        }
        $this->renderTemplate($template, array_merge([
            'title' => $title,
            'user' => $this->authService->getCurrentUser(),
            'csrf_token' => CsrfMiddleware::getToken(),
        ], $extra));
    }

    private function renderDataFeedPage(string $template, string $title, array $extra = []): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['admin', 'entry', 'crm', 'accounts', 'sales'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Data feed access required']);
            return;
        }
        $this->renderTemplate($template, array_merge([
            'title' => $title,
            'user' => $this->authService->getCurrentUser(),
            'csrf_token' => CsrfMiddleware::getToken()
        ], $extra));
    }

    private function renderCrmDealPage(string $template, string $title, array $extra = []): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['entry', 'admin', 'crm', 'sales', 'marketing'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'CRM access required']);
            return;
        }
        $this->renderTemplate($template, array_merge([
            'title' => $title,
            'user' => $this->authService->getCurrentUser(),
            'csrf_token' => CsrfMiddleware::getToken()
        ], $extra));
    }

    private function renderCrmPipelinePage(string $template, string $title, array $extra = []): void
    {
        $this->requireAuth();
        if (!$this->authService->hasAnyRole(['entry', 'admin', 'crm', 'sales', 'marketing', 'technical'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'CRM access required']);
            return;
        }
        $this->renderTemplate($template, array_merge([
            'title' => $title,
            'user' => $this->authService->getCurrentUser(),
            'csrf_token' => CsrfMiddleware::getToken()
        ], $extra));
    }

    private function requireAuth(): void
    {
        if (!$this->authService->isAuthenticated()) {
            $returnUrl = $_SERVER['REQUEST_URI'] ?? '/dashboard';
            $loginUrl = '/login?redirect=' . urlencode($returnUrl);
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Location: ' . $loginUrl);
            exit;
        }

        CompanyContext::initializeForUser();
    }
    
    public function busyIntegration(): void
    {
        $this->requireAuth();
        
        // Check if user has admin role for integration management
        if (!$this->authService->hasRole('admin')) {
            http_response_code(403);
            $this->renderTemplate('error', [
                'title' => 'Access Denied',
                'message' => 'Admin access required for integration management'
            ]);
            return;
        }
        
        $this->renderTemplate('busy-integration', [
            'title' => 'Busy Integration',
            'user' => $this->authService->getCurrentUser(),
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    public function ordersAnalytics(): void
    {
        $this->requireAuth();
        if ($this->redirectOrderProcessingIfNeeded()) {
            return;
        }
        if (!$this->authService->hasAnyRole(['admin', 'entry', 'view'])) {
            http_response_code(403);
            $this->renderTemplate('error', ['title' => 'Access Denied', 'message' => 'Orders analytics access required']);
            return;
        }
        $user = $this->authService->getCurrentUser();
        $this->renderTemplate('orders-analytics', [
            'title' => 'Orders & Dispatches Analytics',
            'user' => $user,
            'csrf_token' => CsrfMiddleware::getToken()
        ]);
    }
    
    private function redirectOrderProcessingIfNeeded(): bool
    {
        if ($this->authService->hasRole('order_processing')) {
            header('Location: /orders');
            return true;
        }
        return false;
    }
    
    private function renderTemplate(string $template, array $data = []): void
    {
        if ($this->authService->isAuthenticated()) {
            CompanyContext::initializeForUser();
            $companyRepo = new CompanyRepository();
            $data['companies_list'] = array_map(
                static fn($company) => $company->toArray(),
                $companyRepo->findActive()
            );
            $data['active_company'] = CompanyContext::getActiveCompany();
        }

        // Extract data to variables
        extract($data);
        
        // Start output buffering
        ob_start();
        
        // Include the template
        $templatePath = __DIR__ . "/../../templates/{$template}.php";
        
        if (file_exists($templatePath)) {
            include $templatePath;
        } else {
            // Fallback error template
            include __DIR__ . '/../../templates/error.php';
        }
        
        // Get the content and clean the buffer
        $content = ob_get_clean();
        
        // Include the layout
        include __DIR__ . '/../../templates/layout.php';
    }
}

