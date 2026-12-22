<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\DispatchService;
use App\Services\DispatchTransferService;
use App\Repositories\OrderRepository;
use App\Support\CompanyContext;
use App\Support\IndianDate;

class DispatchController
{
    private AuthService $authService;
    private DispatchService $dispatchService;
    private DispatchTransferService $dispatchTransferService;
    private OrderRepository $orderRepository;
    
    public function __construct()
    {
        $this->authService = new AuthService();
        $this->dispatchService = new DispatchService();
        $this->dispatchTransferService = new DispatchTransferService();
        $this->orderRepository = new OrderRepository();
    }
    
    public function index(): void
    {
        header('Content-Type: application/json');

        if (!$this->requireDispatchReadAccess()) {
            return;
        }
        
        // Get query parameters
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        $limit = max(1, min($limit, 200));
        $offset = max(0, $offset);
        $status = isset($_GET['status']) ? trim((string)$_GET['status']) : null;
        if ($status !== null && $status !== '' && !in_array($status, ['active', 'rejected', 'transferred'], true)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid status filter']);
            return;
        }

        $orderId = isset($_GET['order_id']) ? max(0, (int)$_GET['order_id']) : null;
        $orderNo = isset($_GET['order_no']) ? trim((string)$_GET['order_no']) : '';
        if (!$orderId && $orderNo !== '') {
            $order = (new OrderRepository())->findByOrderNo($orderNo);
            $companyId = CompanyContext::getActiveCompanyId();
            $orderId = ($order && ($companyId === null || $order->companyId === $companyId))
                ? $order->id
                : -1;
        }

        $filters = CompanyContext::mergeFilter([
            'order_id' => $orderId,
            'start_date' => $_GET['start_date'] ?? null,
            'end_date' => $_GET['end_date'] ?? null,
            'status' => $status !== '' ? $status : null,
            'limit' => $limit,
            'offset' => $offset
        ]);
        
        try {
            $dispatches = $this->dispatchService->getDispatches($filters);
            $total = $this->dispatchService->getDispatchesCount($filters);
            
            echo json_encode([
                'success' => true,
                'data' => array_map(fn($dispatch) => $dispatch->toArray(), $dispatches),
                'pagination' => [
                    'total' => $total,
                    'limit' => $filters['limit'],
                    'offset' => $filters['offset'],
                    'has_more' => ($filters['offset'] + $filters['limit']) < $total
                ]
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    /** GET /api/dispatch/pending – dispatch dashboard queue + summary. */
    public function pending(): void
    {
        header('Content-Type: application/json');

        $user = $this->authService->getCurrentUser();
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Authentication required']);
            return;
        }

        if (!$this->authService->hasAnyRole(['admin', 'dispatch', 'order_processing'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Dispatch access required']);
            return;
        }

        try {
            $data = $this->dispatchService->getDispatchQueue();
            echo json_encode(['success' => true, 'data' => $data]);
        } catch (\Exception $e) {
            error_log('Failed to fetch dispatch queue: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Failed to fetch dispatch queue']);
        }
    }

    public function create(int $orderId): void
    {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }
        
        $user = $this->authService->getCurrentUser();
        if (!$user || !$this->authService->hasAnyRole(['entry', 'admin', 'order_processing', 'dispatch'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Insufficient permissions']);
            return;
        }

        $isMultipart = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data');
        $input = $isMultipart ? $_POST : (json_decode(file_get_contents('php://input'), true) ?? $_POST);

        if ($isMultipart && !empty($input['truck_eway_bills']) && is_string($input['truck_eway_bills'])) {
            $decoded = json_decode($input['truck_eway_bills'], true);
            if (is_array($decoded)) {
                $input['truck_eway_bills'] = $decoded;
            }
        }
        
        $requiredFields = ['dispatch_date', 'dispatch_qty_trucks', 'product_rate'];
        $errors = [];
        
        foreach ($requiredFields as $field) {
            if ($field === 'product_rate') {
                if (!isset($input[$field]) || $input[$field] === '' || !is_numeric($input[$field]) || (float)$input[$field] <= 0) {
                    $errors[] = 'Product rate per ton is required';
                }
                continue;
            }
            if (empty($input[$field])) {
                $errors[] = ucfirst(str_replace('_', ' ', $field)) . ' is required';
            }
        }
        
        if (!empty($input['dispatch_qty_trucks']) && (!is_numeric($input['dispatch_qty_trucks']) || $input['dispatch_qty_trucks'] <= 0)) {
            $errors[] = 'Dispatch quantity must be a positive number';
        }

        if (!empty($input['product_rate']) && (!is_numeric($input['product_rate']) || (float)$input['product_rate'] <= 0)) {
            $errors[] = 'Product rate per ton must be a positive number';
        }
        
        if (!empty($input['dispatch_date']) && !$this->isValidDate($input['dispatch_date'])) {
            $errors[] = 'Valid dispatch date is required (DD/MM/YYYY or YYYY-MM-DD)';
        }
        
        if (!empty($errors)) {
            http_response_code(400);
            echo json_encode(['error' => 'Validation failed', 'details' => $errors]);
            return;
        }

        $ewayFiles = [];
        if ($isMultipart) {
            foreach ($_FILES as $key => $file) {
                if (preg_match('/^eway_file_(\d+)$/', (string)$key, $m)) {
                    $ewayFiles[(int)$m[1]] = $file;
                }
            }
        }
        
        try {
            $order = $this->orderRepository->findById($orderId);
            if (!$order || !$this->orderBelongsToActiveCompany($order)) {
                http_response_code(404);
                echo json_encode(['error' => 'Order not found']);
                return;
            }
            $dispatchData = [
                'order_id' => $orderId,
                'dispatch_date' => IndianDate::toStorage($input['dispatch_date']),
                'dispatch_qty_trucks' => (int)$input['dispatch_qty_trucks'],
                'product_rate' => (float)$input['product_rate'],
                'rawana_no' => $input['rawana_no'] ?? null,
                'eway_bill_no' => $input['eway_bill_no'] ?? null,
                'truck_eway_bills' => $input['truck_eway_bills'] ?? null,
                'remarks' => $input['remarks'] ?? null,
                'dispatched_by' => $user['id']
            ];
            
            $dispatches = $this->dispatchService->createManualDispatch($dispatchData, $ewayFiles);
            $count = count($dispatches);
            
            http_response_code(201);
            echo json_encode([
                'success' => true,
                'message' => $count > 1
                    ? "{$count} truck dispatches created (one E-way bill per truck)."
                    : 'Dispatch created successfully',
                'data' => array_map(fn($d) => $d->toArray(), $dispatches),
                'count' => $count,
            ]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }

    /** GET /api/dispatches/{id}/eway-bill-file — download uploaded E-way bill document. */
    public function downloadEwayBillFile(int $id): void
    {
        if (!$this->requireDispatchReadAccess()) {
            return;
        }

        $dispatch = $this->dispatchService->getDispatchById($id);
        if (!$dispatch || empty($dispatch->ewayBillFilePath) || !$this->dispatchBelongsToActiveCompany($dispatch)) {
            http_response_code(404);
            echo json_encode(['error' => 'E-way bill file not found']);
            return;
        }

        $fileService = new \App\Services\EwayBillFileService();
        if (!$fileService->isReadable($dispatch->ewayBillFilePath)) {
            http_response_code(404);
            echo json_encode(['error' => 'E-way bill file missing on server']);
            return;
        }

        $absolute = $fileService->getAbsolutePath($dispatch->ewayBillFilePath);
        $ext = strtolower(pathinfo($absolute, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="eway-bill-' . $dispatch->id . '.' . $ext . '"');
        header('Content-Length: ' . filesize($absolute));
        readfile($absolute);
        exit;
    }
    
    public function show(int $id): void
    {
        header('Content-Type: application/json');

        if (!$this->requireDispatchReadAccess()) {
            return;
        }
        
        try {
            $dispatch = $this->dispatchService->getDispatchById($id);
            
            if (!$dispatch || !$this->dispatchBelongsToActiveCompany($dispatch)) {
                http_response_code(404);
                echo json_encode(['error' => 'Dispatch not found']);
                return;
            }
            
            echo json_encode([
                'success' => true,
                'data' => $dispatch->toArray()
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function update(int $id): void
    {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }
        
        // Check permissions
        $user = $this->authService->getCurrentUser();
        if (!$user || !$this->authService->hasAnyRole(['entry', 'admin', 'order_processing', 'dispatch'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Insufficient permissions']);
            return;
        }
        
        // Get input data
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid JSON data']);
            return;
        }
        
        try {
            $existing = $this->dispatchService->getDispatchById($id);
            if (!$existing || !$this->dispatchBelongsToActiveCompany($existing)) {
                http_response_code(404);
                echo json_encode(['error' => 'Dispatch not found']);
                return;
            }
            $updateData = [];
            
            // Only update provided fields
            if (isset($input['dispatch_date']) && $this->isValidDate($input['dispatch_date'])) {
                $updateData['dispatch_date'] = IndianDate::toStorage($input['dispatch_date']);
            }
            
            if (isset($input['dispatch_qty_trucks']) && is_numeric($input['dispatch_qty_trucks']) && $input['dispatch_qty_trucks'] > 0) {
                $updateData['dispatch_qty_trucks'] = (int)$input['dispatch_qty_trucks'];
            }

            if (isset($input['product_rate']) && is_numeric($input['product_rate']) && (float)$input['product_rate'] > 0) {
                $updateData['product_rate'] = (float)$input['product_rate'];
            }

            if (array_key_exists('loading_weight_tons', $input)) {
                if ($input['loading_weight_tons'] === null || $input['loading_weight_tons'] === '') {
                    $updateData['loading_weight_tons'] = null;
                } elseif (is_numeric($input['loading_weight_tons']) && (float)$input['loading_weight_tons'] > 0) {
                    $updateData['loading_weight_tons'] = (float)$input['loading_weight_tons'];
                } else {
                    http_response_code(400);
                    echo json_encode(['error' => 'Loading weight must be a positive number (metric tons)']);
                    return;
                }
            }
            
            if (array_key_exists('rawana_no', $input)) {
                $updateData['rawana_no'] = $input['rawana_no'];
            }

            if (array_key_exists('eway_bill_no', $input)) {
                $updateData['eway_bill_no'] = $input['eway_bill_no'];
            }
            
            if (isset($input['remarks'])) {
                $updateData['remarks'] = $input['remarks'];
            }
            
            if (empty($updateData)) {
                http_response_code(400);
                echo json_encode(['error' => 'No valid fields to update']);
                return;
            }
            
            $updatedDispatch = $this->dispatchService->updateDispatch($id, $updateData);
            
            echo json_encode([
                'success' => true,
                'message' => 'Dispatch updated successfully',
                'data' => $updatedDispatch->toArray()
            ]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function delete(int $id): void
    {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }
        
        // Destructive: admin only — dispatch/ops must not hard-delete records.
        $user = $this->authService->getCurrentUser();
        if (!$user || !$this->authService->hasRole('admin')) {
            http_response_code(403);
            echo json_encode(['error' => 'Only an admin can delete dispatches. Contact admin if deletion is required.']);
            return;
        }
        
        try {
            $existing = $this->dispatchService->getDispatchById($id);
            if (!$existing || !$this->dispatchBelongsToActiveCompany($existing)) {
                http_response_code(404);
                echo json_encode(['error' => 'Dispatch not found']);
                return;
            }
            $success = $this->dispatchService->deleteDispatch($id);
            
            if ($success) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Dispatch deleted successfully'
                ]);
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Dispatch not found']);
            }
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }

    /** GET /api/dispatch-transfers — rejected / transferred truck records. */
    public function transferRecords(): void
    {
        header('Content-Type: application/json');

        if (!$this->requireDispatchReadAccess()) {
            return;
        }

        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        $limit = max(1, min($limit, 200));
        $offset = max(0, $offset);

        $actionType = isset($_GET['action_type']) ? trim((string)$_GET['action_type']) : null;
        if ($actionType !== null && $actionType !== ''
            && !in_array($actionType, ['transfer', 'replacement', 'credit_note'], true)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid action_type filter']);
            return;
        }

        $filters = CompanyContext::mergeFilter([
            'order_id' => isset($_GET['order_id']) ? max(0, (int)$_GET['order_id']) : null,
            'start_date' => $_GET['start_date'] ?? null,
            'end_date' => $_GET['end_date'] ?? null,
            'action_type' => $actionType !== '' ? $actionType : null,
            'limit' => $limit,
            'offset' => $offset,
        ]);

        try {
            $result = $this->dispatchTransferService->listTransferRecords($filters);
            echo json_encode([
                'success' => true,
                'data' => $result['rows'],
                'pagination' => [
                    'total' => $result['total'],
                    'limit' => $limit,
                    'offset' => $offset,
                    'has_more' => ($offset + $limit) < $result['total'],
                ],
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }

    /** GET /api/dispatches/{id}/transfer-targets — pending orders for reject-transfer workflow. */
    public function transferTargets(int $id): void
    {
        header('Content-Type: application/json');

        if (!$this->requireDispatchWriteAccess()) {
            return;
        }

        $dispatch = $this->dispatchService->getDispatchById($id);
        if (!$dispatch || !$this->dispatchBelongsToActiveCompany($dispatch)) {
            http_response_code(404);
            echo json_encode(['error' => 'Dispatch not found']);
            return;
        }

        try {
            $targets = $this->dispatchTransferService->getTransferTargets(
                (int)$dispatch->orderId,
                CompanyContext::getActiveCompanyId()
            );
            echo json_encode(['success' => true, 'data' => $targets]);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }

    /** POST /api/dispatches/{id}/reject-transfer — party rejected truck: credit note and/or transfer. */
    public function rejectTransfer(int $id): void
    {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }

        $user = $this->authService->getCurrentUser();
        if (!$user || !$this->requireDispatchWriteAccess()) {
            return;
        }

        $input = $this->parseRejectTransferInput();
        if (empty($input['action'])) {
            http_response_code(400);
            echo json_encode(['error' => 'action is required (transfer, credit_note, or replacement)']);
            return;
        }

        $invoiceFile = null;
        if (!empty($_FILES['invoice_file'])
            && ($_FILES['invoice_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $invoiceFile = $_FILES['invoice_file'];
        }

        try {
            $existing = $this->dispatchService->getDispatchById($id);
            if (!$existing || !$this->dispatchBelongsToActiveCompany($existing)) {
                http_response_code(404);
                echo json_encode(['error' => 'Dispatch not found']);
                return;
            }
            $result = $this->dispatchTransferService->handleRejection($id, $input, (int)$user['id'], $invoiceFile);
            echo json_encode([
                'success' => true,
                'message' => $result['message'] ?? 'Dispatch rejection processed',
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    private function parseRejectTransferInput(): array
    {
        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            $input = json_decode(file_get_contents('php://input'), true) ?? [];
        } else {
            $input = $_POST;
            if (isset($input['issue_credit_note'])) {
                $input['issue_credit_note'] = filter_var($input['issue_credit_note'], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return is_array($input) ? $input : [];
    }

    private function isValidDate(string $date): bool
    {
        return \App\Support\IndianDate::isValid($date);
    }

    private function requireDispatchReadAccess(): bool
    {
        $user = $this->authService->getCurrentUser();
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Authentication required']);
            return false;
        }

        if (!$this->authService->hasAnyRole(['admin', 'order_processing', 'entry', 'view', 'sales', 'dispatch'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Dispatch access required']);
            return false;
        }

        return true;
    }

    private function requireDispatchWriteAccess(): bool
    {
        $user = $this->authService->getCurrentUser();
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Authentication required']);
            return false;
        }

        if (!$this->authService->hasAnyRole(['admin', 'dispatch', 'order_processing', 'entry'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Dispatch write access required']);
            return false;
        }

        return true;
    }

    private function dispatchBelongsToActiveCompany(\App\Models\Dispatch $dispatch): bool
    {
        $order = $this->orderRepository->findById((int)$dispatch->orderId);

        return $order !== null && $this->orderBelongsToActiveCompany($order);
    }

    private function orderBelongsToActiveCompany(\App\Models\Order $order): bool
    {
        $activeCompanyId = CompanyContext::getActiveCompanyId();

        return $activeCompanyId === null || (int)$order->companyId === $activeCompanyId;
    }
}




