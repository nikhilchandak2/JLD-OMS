<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\TechIntakeAuthorizationException;
use App\Services\TechIntakeException;
use App\Services\TechIntakeService;

class CrmTechIntakeController
{
    private AuthService $authService;
    private TechIntakeService $intake;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->intake = new TechIntakeService();
    }

    public function meta(): void
    {
        $this->run(fn(array $actor) => ['data' => $this->intake->meta($actor)]);
    }

    public function parties(): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->intake->searchParties((string)($_GET['q'] ?? ''), $actor),
        ]);
    }

    public function index(): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->intake->list((string)($_GET['q'] ?? ''), $actor),
        ]);
    }

    public function ensure(string $partyId): void
    {
        $this->run(function (array $actor) use ($partyId) {
            $input = $this->input();
            $workbook = $this->intake->ensureForParty(
                (int)$partyId,
                $actor,
                isset($input['site_label']) ? (string)$input['site_label'] : null
            );
            http_response_code(isset($input['site_label']) ? 201 : 200);

            return ['data' => $workbook];
        });
    }

    public function show(string $id): void
    {
        $this->run(fn(array $actor) => ['data' => $this->intake->workbook((int)$id, $actor)]);
    }

    public function saveSheet(string $id, string $sheet): void
    {
        $this->run(fn(array $actor) => [
            'data' => $this->intake->saveSheet((int)$id, $sheet, $this->input(), $actor),
            'message' => 'Saved.',
        ]);
    }

    private function input(): array
    {
        $raw = file_get_contents('php://input');
        $decoded = $raw === false || $raw === '' ? null : json_decode($raw, true);

        return is_array($decoded) ? $decoded : $_POST;
    }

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
            echo json_encode(array_merge(['success' => true], $handler($actor)));
        } catch (TechIntakeAuthorizationException $e) {
            http_response_code(403);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (TechIntakeException $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            error_log($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            http_response_code(500);
            echo json_encode(['error' => 'Failed to process the request', 'message' => $e->getMessage()]);
        }
    }
}
