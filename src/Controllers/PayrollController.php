<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\PayrollAuthorizationException;
use App\Services\PayrollException;
use App\Services\PayrollService;
use App\Support\CompanyContext;

class PayrollController
{
    private AuthService $authService;
    private PayrollService $payroll;
    /** @var array<string,mixed>|null */
    private ?array $cachedInput = null;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->payroll = new PayrollService();
    }

    public function dashboard(): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->payroll->dashboard($actor, $this->companyId()),
        ]);
    }

    public function establishment(): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->payroll->getEstablishment($actor, $this->companyId()),
        ]);
    }

    public function saveEstablishment(): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->payroll->saveEstablishment($this->input(), $actor, $this->companyId()),
            'message' => 'Establishment saved.',
        ]);
    }

    public function rules(): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->payroll->listRules($actor),
            'fields' => $this->payroll->ruleFields($actor),
        ]);
    }

    public function createRule(): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->payroll->createRule($this->input(), $actor),
            'message' => 'Dated rule saved.',
        ]);
    }

    public function updateRule(string $id): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->payroll->updateRule((int)$id, $this->input(), $actor),
            'message' => 'Rule updated.',
        ]);
    }

    /**
     * @param callable(array{id:int,role:?string}):array<string,mixed> $handler
     */
    private function run(callable $handler): void
    {
        header('Content-Type: application/json');
        $user = $this->authService->getCurrentUser();
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Authentication required']);
            return;
        }
        $actor = ['id' => (int)$user['id'], 'role' => $user['role'] ?? null];
        try {
            $payload = $handler($actor);
            echo json_encode(array_merge(['success' => true], $payload));
        } catch (PayrollAuthorizationException $e) {
            http_response_code(403);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (PayrollException $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage(), 'details' => $e->getDetails()]);
        } catch (\Throwable $e) {
            error_log($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            http_response_code(500);
            echo json_encode(['error' => 'Failed to process the request']);
        }
    }

    /** @return array<string,mixed> */
    private function input(): array
    {
        if ($this->cachedInput !== null) {
            return $this->cachedInput;
        }
        $raw = file_get_contents('php://input');
        $decoded = $raw === false || $raw === '' ? null : json_decode($raw, true);
        $this->cachedInput = is_array($decoded) ? $decoded : $_POST;
        return $this->cachedInput;
    }

    private function companyId(): ?int
    {
        $fromQuery = isset($_GET['company_id']) ? (int)$_GET['company_id'] : 0;
        if ($fromQuery > 0) {
            return $fromQuery;
        }
        $fromBody = (int)($this->input()['company_id'] ?? 0);
        if ($fromBody > 0) {
            return $fromBody;
        }
        $active = CompanyContext::getActiveCompanyId();
        return $active;
    }
}
