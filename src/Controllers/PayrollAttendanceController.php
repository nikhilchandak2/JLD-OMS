<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\PayrollAttendanceService;
use App\Services\PayrollAuthorizationException;
use App\Services\PayrollException;
use App\Support\CompanyContext;

class PayrollAttendanceController
{
    private AuthService $authService;
    private PayrollAttendanceService $attendance;
    /** @var array<string,mixed>|null */
    private ?array $cachedInput = null;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->attendance = new PayrollAttendanceService();
    }

    public function show(): void
    {
        $this->run(function (array $actor) {
            [$year, $month] = $this->periodFromRequest();
            return ['data' => $this->attendance->sheet($actor, $year, $month, $this->companyId())];
        });
    }

    public function save(): void
    {
        $this->run(function (array $actor) {
            $input = $this->input();
            [$year, $month] = $this->periodFromRequest($input);
            $rows = $input['employees'] ?? $input['rows'] ?? [];
            if (!is_array($rows)) {
                $rows = [];
            }
            return [
                'data' => $this->attendance->save($actor, $year, $month, $rows, $this->companyId()),
                'message' => 'Attendance saved. Recalculate the month to refresh payslips.',
            ];
        });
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

    /**
     * @param array<string,mixed>|null $input
     * @return array{0:int,1:int}
     */
    private function periodFromRequest(?array $input = null): array
    {
        $year = (int)($_GET['year'] ?? ($input['year'] ?? $input['period_year'] ?? 0));
        $month = (int)($_GET['month'] ?? ($input['month'] ?? $input['period_month'] ?? 0));
        if ($year <= 0 || $month <= 0) {
            $period = (string)($_GET['period'] ?? ($input['period'] ?? ''));
            if (preg_match('/^(\d{4})-(\d{2})$/', $period, $m)) {
                $year = (int)$m[1];
                $month = (int)$m[2];
            }
        }
        if ($year <= 0 || $month <= 0) {
            $today = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kolkata'));
            $year = (int)$today->format('Y');
            $month = (int)$today->format('n');
        }
        return [$year, $month];
    }

    private function companyId(): ?int
    {
        if (isset($_GET['company_id']) && (int)$_GET['company_id'] > 0) {
            return (int)$_GET['company_id'];
        }
        return CompanyContext::getActiveCompanyId();
    }
}
