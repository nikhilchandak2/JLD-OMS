<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\PayrollAuthorizationException;
use App\Services\PayrollException;
use App\Services\PayrollRunService;
use App\Support\CompanyContext;

class PayrollRunController
{
    private AuthService $authService;
    private PayrollRunService $runs;
    /** @var array<string,mixed>|null */
    private ?array $cachedInput = null;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->runs = new PayrollRunService();
    }

    public function index(): void
    {
        $this->run(fn(array $actor) => ['data' => $this->runs->listRuns($actor, $this->companyId())]);
    }

    public function create(): void
    {
        $this->run(function (array $actor) {
            $input = $this->input();
            $year = (int)($input['year'] ?? $input['period_year'] ?? 0);
            $month = (int)($input['month'] ?? $input['period_month'] ?? 0);
            $row = $this->runs->createRun($year, $month, $actor, $this->companyId(), $input['notes'] ?? null);
            http_response_code(201);
            return ['data' => $row, 'message' => 'Payroll calculated for all employees with saved salary.'];
        });
    }

    public function show(string $id): void
    {
        $this->run(fn(array $actor) => ['data' => $this->runs->getRun((int)$id, $actor)]);
    }

    public function process(string $id): void
    {
        $this->run(function (array $actor) use ($id) {
            $lines = $this->input()['lines'] ?? [];
            if (!is_array($lines)) {
                $lines = [];
            }
            return [
                'data' => $this->runs->processRun((int)$id, $lines, $actor),
                'message' => 'Payroll processed.',
            ];
        });
    }

    public function lock(string $id): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->runs->lockRun((int)$id, $actor),
            'message' => 'Payroll run locked.',
        ]);
    }

    public function payslip(string $runId, string $employeeId): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->runs->getPayslip((int)$runId, (int)$employeeId, $actor),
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
        if (isset($_GET['company_id']) && (int)$_GET['company_id'] > 0) {
            return (int)$_GET['company_id'];
        }
        return CompanyContext::getActiveCompanyId();
    }
}
