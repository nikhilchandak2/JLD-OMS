<?php

namespace App\Services;

use App\Core\Database;
use App\Support\CrmWorkspaceSchema;
use RuntimeException;

class CrmWorkspaceStore
{
    private Database $db;
    private CrmWorkspaceEngine $engine;

    public function __construct(?CrmWorkspaceEngine $engine = null)
    {
        $this->db = new Database();
        $this->engine = $engine ?? new CrmWorkspaceEngine();
        CrmWorkspaceSchema::apply();
    }

    public function engine(): CrmWorkspaceEngine
    {
        return $this->engine;
    }

    /** @return array{state:array,revision:int} */
    public function load(): array
    {
        $revisionRow = $this->db->fetch('SELECT MAX(revision) AS revision FROM crm_workspace_revisions');
        $revision = (int)($revisionRow['revision'] ?? 0);
        $state = $this->engine->emptyState();
        foreach ($this->db->fetchAll('SELECT bucket, id, payload FROM crm_workspace_entries') as $row) {
            $value = json_decode((string)$row['payload'], true);
            if (!is_array($value)) {
                continue;
            }
            if ($row['bucket'] === 'settings') {
                $state['settings'] = $value;
            } else {
                $state[$row['bucket']][] = $value;
            }
        }
        foreach (['records', 'users', 'audit', 'files', 'receipts'] as $bucket) {
            $state[$bucket] = array_values($state[$bucket] ?? []);
        }
        return ['state' => $state, 'revision' => $revision];
    }

    public function persist(array $state, int $revision, array $before): bool
    {
        $this->db->beginTransaction();
        try {
            $this->db->query('INSERT INTO crm_workspace_revisions (revision) VALUES (?)', [$revision + 1]);
            if ($revision === 0 || json_encode($before['settings'] ?? null) !== json_encode($state['settings'] ?? null)) {
                $this->upsert('settings', 'main', $state['settings'] ?? []);
            }
            foreach (['users', 'records', 'audit', 'files', 'receipts'] as $bucket) {
                $previous = [];
                foreach ($before[$bucket] ?? [] as $row) {
                    if (isset($row['id'])) {
                        $previous[$row['id']] = $row;
                    }
                }
                foreach ($state[$bucket] ?? [] as $row) {
                    $id = (string)($row['id'] ?? '');
                    if ($id === '') {
                        continue;
                    }
                    if (json_encode($previous[$id] ?? null) !== json_encode($row)) {
                        $this->upsert($bucket, $id, $row);
                    }
                }
            }
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            $this->db->rollback();
            if (str_contains($e->getMessage(), 'Duplicate') || str_contains($e->getMessage(), '1062')) {
                return false;
            }
            throw $e;
        }
    }

    public function filePath(string $id): string
    {
        return dirname(__DIR__, 2) . '/storage/crm_workspace/' . preg_replace('/[^a-zA-Z0-9._-]/', '', $id);
    }

    public function putFile(string $id, string $tmpPath): void
    {
        $dest = $this->filePath($id);
        if (!move_uploaded_file($tmpPath, $dest) && !rename($tmpPath, $dest) && !copy($tmpPath, $dest)) {
            throw new RuntimeException('The file could not be stored.');
        }
    }

    public function deleteFile(string $id): void
    {
        $path = $this->filePath($id);
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function upsert(string $bucket, string $id, array $payload): void
    {
        $this->db->query(
            'INSERT INTO crm_workspace_entries (bucket, id, payload) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE payload = VALUES(payload)',
            [$bucket, $id, json_encode($payload, JSON_UNESCAPED_UNICODE)]
        );
    }
}
