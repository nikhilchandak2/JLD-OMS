<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\CrmWorkspaceEngine;
use App\Services\CrmWorkspaceIdentity;
use App\Services\CrmWorkspaceStore;
use App\Services\GoogleAuthService;
use App\Middleware\CsrfMiddleware;

class CrmWorkspaceController
{
    private AuthService $auth;
    private CrmWorkspaceStore $store;
    private CrmWorkspaceIdentity $identity;
    private CrmWorkspaceEngine $engine;

    public function __construct()
    {
        $this->auth = new AuthService();
        $this->store = new CrmWorkspaceStore();
        $this->identity = new CrmWorkspaceIdentity();
        $this->engine = $this->store->engine();
    }

    public function workspace(): void
    {
        $ctx = $this->context();
        if ($ctx === null) {
            return;
        }
        $google = new GoogleAuthService();
        $this->json([
            'state' => $this->engine->view($ctx['state'], $ctx['user']),
            'user' => $this->cleanUser($ctx['user']),
            'csrf' => CsrfMiddleware::getToken(),
            'googleAuth' => [
                'configured' => $google->isConfigured(),
                'domains' => $google->allowedDomains(),
                'redirectUri' => $google->redirectUri(),
            ],
        ]);
    }

    public function change(): void
    {
        $ctx = $this->context();
        if ($ctx === null) {
            return;
        }
        $multipart = str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
        $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > ($multipart ? 9 * 1024 * 1024 : 300000)) {
            $this->json(['error' => 'Form too large.'], 413);
            return;
        }
        $file = $multipart ? ($_FILES['file'] ?? null) : null;
        $cmd = $multipart
            ? json_decode((string)($_POST['command'] ?? ''), true)
            : json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($cmd)) {
            $this->json(['error' => 'The CRM change could not be read.'], 400);
            return;
        }
        if ($multipart && (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 8 * 1024 * 1024 || (($cmd['values']['kind'] ?? '') !== 'document') || !empty($cmd['action']))) {
            $this->json(['error' => 'Choose a library document up to 8 MB.'], 400);
            return;
        }
        try {
            $result = $this->engine->apply($ctx['state'], $ctx['user'], $cmd);
        } catch (\Throwable $e) {
            $this->json(['error' => $e->getMessage()], 400);
            return;
        }
        $uploaded = null;
        if ($file) {
            $document = $this->findRecord($result['state'], (string)$result['id']);
            $director = in_array($ctx['user']['role'] ?? '', ['Administrator', 'Management'], true);
            if (($document['kind'] ?? '') !== 'document' || (!$director && ($document['owner'] ?? '') !== $ctx['user']['id'])) {
                $this->json(['error' => 'Upload permission required.'], 403);
                return;
            }
            $uploaded = $this->uuid();
            $this->store->putFile($uploaded, $file['tmp_name']);
            $result['state']['files'][] = [
                'id' => $uploaded,
                'record' => $document['id'],
                'name' => $file['name'],
                'type' => $file['type'] ?: 'application/octet-stream',
                'size' => (int)$file['size'],
                'by' => $ctx['user']['id'],
                'created' => gmdate('c'),
            ];
        }
        if (!$this->store->persist($result['state'], $ctx['revision'], $ctx['state'])) {
            if ($uploaded) {
                $this->store->deleteFile($uploaded);
            }
            $this->json(['error' => 'Another update was saved. Refresh and retry.'], 409);
            return;
        }
        if (in_array($cmd['action'] ?? '', ['user', 'member'], true) && is_array($cmd['values'] ?? null)) {
            try {
                $this->identity->syncMemberToOms($cmd['values'], (string)($ctx['user']['email'] ?? ''));
            } catch (\Throwable $e) {
                // Keep CRM member change even if OMS user sync hits a transient DB constraint
            }
        }
        $this->json([
            'id' => $result['id'] ?? null,
            'state' => $this->engine->view($result['state'], $ctx['user']),
        ]);
    }

    public function file(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $this->download();
            return;
        }
        $ctx = $this->context();
        if ($ctx === null) {
            return;
        }
        $recordId = (string)($_GET['record'] ?? '');
        $record = $this->findRecord($ctx['state'], $recordId);
        $director = in_array($ctx['user']['role'] ?? '', ['Administrator', 'Management'], true);
        if (!$record || !$this->engine->canSee($ctx['state'], $ctx['user'], $record) || !empty($record['archived']) || (($record['kind'] ?? '') === 'document' && !$director && ($record['owner'] ?? '') !== $ctx['user']['id'])) {
            $this->json(['error' => 'File access denied.'], 403);
            return;
        }
        $file = $_FILES['file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 8 * 1024 * 1024) {
            $this->json(['error' => 'Choose a file up to 8 MB.'], 400);
            return;
        }
        $key = $this->uuid();
        $this->store->putFile($key, $file['tmp_name']);
        $before = $ctx['state'];
        $ctx['state']['files'][] = [
            'id' => $key,
            'record' => $recordId,
            'name' => $file['name'],
            'size' => (int)$file['size'],
            'type' => $file['type'] ?: 'application/octet-stream',
            'by' => $ctx['user']['id'],
            'created' => gmdate('c'),
        ];
        if (!$this->store->persist($ctx['state'], $ctx['revision'], $before)) {
            $this->store->deleteFile($key);
            $this->json(['error' => 'Workspace changed. Retry the upload.'], 409);
            return;
        }
        $this->json([
            'file' => $ctx['state']['files'][array_key_last($ctx['state']['files'])],
            'state' => $this->engine->view($ctx['state'], $ctx['user']),
        ]);
    }

    public function unlock(): void
    {
        $ctx = $this->context();
        if ($ctx === null) {
            return;
        }
        $this->json(['unlocked' => true]);
    }

    public function lock(): void
    {
        $this->json(['locked' => true]);
    }

    public function legacy(string ...$ignored): void
    {
        if (!$this->auth->isAuthenticated()) {
            header('Location: /login?redirect=' . urlencode('/crm'));
            exit;
        }
        header('Location: /crm', true, 302);
        exit;
    }

    public function appDownloadPage(): void
    {
        require dirname(__DIR__, 2) . '/templates/crm/app-download.php';
    }

    public function appApk(): void
    {
        $path = dirname(__DIR__, 2) . '/public/downloads/jld-crm.apk';
        if (!is_file($path)) {
            http_response_code(404);
            echo 'The CRM Android app is not available yet.';
            return;
        }
        header('Content-Type: application/vnd.android.package-archive');
        header('Content-Disposition: attachment; filename="jld-crm.apk"');
        header('Content-Length: ' . (string)filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        readfile($path);
    }

    public function page(): void
    {
        if (!$this->auth->isAuthenticated()) {
            header('Location: /login?redirect=' . urlencode('/crm'));
            exit;
        }
        $user = $this->auth->getCurrentUser();
        if (!$this->identity->canOpenCrm($user['role'] ?? null)) {
            http_response_code(403);
            echo 'CRM access required';
            return;
        }
        $csrf_token = CsrfMiddleware::getToken();
        $oms_home = $this->identity->homeForRole($user['role'] ?? null);
        require dirname(__DIR__, 2) . '/templates/crm/workspace.php';
    }

    private function download(): void
    {
        $ctx = $this->context();
        if ($ctx === null) {
            return;
        }
        $id = (string)($_GET['id'] ?? '');
        $file = null;
        foreach ($ctx['state']['files'] as $row) {
            if (($row['id'] ?? '') === $id) {
                $file = $row;
                break;
            }
        }
        $record = $file ? $this->findRecord($ctx['state'], (string)$file['record']) : null;
        if (!$file || !$record || !$this->engine->canSee($ctx['state'], $ctx['user'], $record)) {
            $this->json(['error' => 'File unavailable.'], 404);
            return;
        }
        $path = $this->store->filePath($id);
        if (!is_file($path)) {
            $this->json(['error' => 'File unavailable.'], 404);
            return;
        }
        $before = $ctx['state'];
        $marked = $this->engine->markFileOpened($ctx['state'], $ctx['user'], $file);
        if (count($marked['receipts'] ?? []) !== count($before['receipts'] ?? []) && !$this->store->persist($marked, $ctx['revision'], $before)) {
            $this->json(['error' => 'Workspace changed. Reopen the file.'], 409);
            return;
        }
        $inline = (($_GET['preview'] ?? '') === '1') && in_array($file['type'] ?? '', ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'text/plain'], true);
        header('Content-Type: ' . ($inline ? $file['type'] : 'application/octet-stream'));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename*=UTF-8\'\'' . rawurlencode((string)$file['name']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
    }

    /** @return array{state:array,user:array,revision:int}|null */
    private function context(): ?array
    {
        if (!$this->auth->isAuthenticated()) {
            $this->json(['error' => 'Sign in with your OMS account to access the live workspace.'], 401);
            return null;
        }
        $oms = $this->auth->getCurrentUser();
        if (!$this->identity->canOpenCrm($oms['role'] ?? null)) {
            $this->json(['error' => 'Your account has no active workspace membership.'], 403);
            return null;
        }
        $loaded = $this->store->load();
        $original = $loaded['state'];
        $state = $this->identity->sync($original);
        if (json_encode($original['users'] ?? []) !== json_encode($state['users'] ?? [])
            || json_encode($original['settings']['areas'] ?? null) !== json_encode($state['settings']['areas'] ?? null)) {
            if ($this->store->persist($state, $loaded['revision'], $original)) {
                $loaded['revision']++;
                $original = $state;
            } else {
                $loaded = $this->store->load();
                $state = $this->identity->sync($loaded['state']);
                $original = $loaded['state'];
            }
        }
        $state = $this->identity->attachOrderFeed($state);
        try {
            $scheduled = $this->engine->scheduledWork($state);
            $worked = $scheduled['state'];
            unset($worked['orderFeed']);
            $compare = $original;
            unset($state['orderFeed']);
            if (json_encode($compare['records'] ?? []) !== json_encode($worked['records'] ?? [])
                || json_encode($compare['audit'] ?? []) !== json_encode($worked['audit'] ?? [])) {
                if ($this->store->persist($worked, $loaded['revision'], $original)) {
                    $loaded['revision']++;
                }
            }
            $state = $this->identity->attachOrderFeed($worked);
        } catch (\Throwable $e) {
            $state = $this->identity->attachOrderFeed($state);
        }
        $member = $this->identity->memberForSession($state, $oms);
        if ($member === null) {
            $this->json(['error' => 'Your account has no active workspace membership.'], 403);
            return null;
        }
        return ['state' => $state, 'user' => $member, 'revision' => $loaded['revision']];
    }

    private function findRecord(array $state, string $id): ?array
    {
        foreach ($state['records'] as $record) {
            if (($record['id'] ?? '') === $id) {
                return $record;
            }
        }
        return null;
    }

    private function cleanUser(array $user): array
    {
        return [
            'id' => $user['id'],
            'name' => $user['name'],
            'role' => $user['role'],
            'email' => $user['email'],
            'area' => $user['area'] ?? '',
            'manager' => $user['manager'] ?? '',
            'active' => $user['active'] ?? true,
        ];
    }

    private function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        header('Cache-Control: private, no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    private function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
