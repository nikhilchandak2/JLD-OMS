<?php

namespace App\Repositories;

use App\Core\Database;

class DataFeedRepository
{
    private Database $database;
    private array $config;

    public function __construct()
    {
        $this->database = new Database();
        $this->config = require dirname(__DIR__, 2) . '/config/data_feeds.php';
    }

    public function findById(int $id): ?array
    {
        if (!\App\Support\TableSchema::hasTable('data_feeds')) {
            return null;
        }
        return $this->database->fetch("SELECT * FROM data_feeds WHERE id = ?", [$id]);
    }

    public function findByKeyAndCompany(string $feedKey, int $companyId): ?array
    {
        if (!\App\Support\TableSchema::hasTable('data_feeds')) {
            return null;
        }
        return $this->database->fetch(
            "SELECT * FROM data_feeds WHERE feed_key = ? AND company_id = ?",
            [$feedKey, $companyId]
        );
    }

    public function listAll(): array
    {
        if (!\App\Support\TableSchema::hasTable('data_feeds')) {
            return [];
        }
        return $this->database->fetchAll(
            "SELECT f.*, c.name AS company_name, c.code AS company_code, u.name AS owner_name
             FROM data_feeds f
             JOIN companies c ON c.id = f.company_id
             LEFT JOIN users u ON u.id = f.owner_user_id
             WHERE " . (\App\Support\TableSchema::hasColumn('companies', 'status') ? "c.status = 'active'" : '1=1') . "
             ORDER BY f.feed_key, c.name"
        );
    }

    public function listActiveByKey(string $feedKey): array
    {
        if (!\App\Support\TableSchema::hasTable('data_feeds')) {
            return [];
        }
        $companyActive = \App\Support\TableSchema::hasColumn('companies', 'status')
            ? "AND c.status = 'active'"
            : '';
        return $this->database->fetchAll(
            "SELECT f.*, c.name AS company_name, c.code AS company_code
             FROM data_feeds f
             JOIN companies c ON c.id = f.company_id
             WHERE f.feed_key = ? AND f.is_active = 1 {$companyActive}
             ORDER BY c.name",
            [$feedKey]
        );
    }

    public function update(int $id, array $fields): void
    {
        $allowed = ['owner_user_id', 'deadline_local_time', 'is_active', 'display_name'];
        $sets = [];
        $params = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields)) {
                $sets[] = "{$key} = ?";
                $params[] = $fields[$key];
            }
        }
        if ($sets === []) {
            return;
        }
        $params[] = $id;
        $this->database->execute("UPDATE data_feeds SET " . implode(', ', $sets) . " WHERE id = ?", $params);
    }

    /** Check the whole group once. Existing feeds, including disabled ones, stay untouched. */
    public function ensureForAllCompanies(): void
    {
        if (!\App\Support\TableSchema::hasTable('data_feeds')) {
            return;
        }
        $keys = array_keys($this->config['feeds']);
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $active = \App\Support\TableSchema::hasColumn('companies', 'status') ? "WHERE c.status = 'active'" : '';
        $missing = $this->database->fetchAll(
            "SELECT c.id, c.name FROM companies c
             LEFT JOIN data_feeds f ON f.company_id = c.id AND f.feed_key IN ({$placeholders})
             {$active}
             GROUP BY c.id, c.name HAVING COUNT(DISTINCT f.feed_key) < ?",
            [...$keys, count($keys)]
        );
        foreach ($missing as $company) {
            $this->ensureForCompany((int)$company['id'], $company['name']);
        }
    }

    public function ensureForCompany(int $companyId, ?string $companyName = null): void
    {
        if (!\App\Support\TableSchema::hasTable('data_feeds')) {
            return;
        }
        if ($companyName === null) {
            $row = $this->database->fetch("SELECT name FROM companies WHERE id = ?", [$companyId]);
            $companyName = $row['name'] ?? ('Company ' . $companyId);
        }

        foreach ($this->config['feeds'] as $feedKey => $meta) {
            $existing = $this->findByKeyAndCompany($feedKey, $companyId);
            if ($existing) {
                continue;
            }
            $this->database->execute(
                "INSERT INTO data_feeds (feed_key, display_name, owner_user_id, deadline_local_time, company_id, is_active)
                 VALUES (?, ?, NULL, ?, ?, 1) ON DUPLICATE KEY UPDATE id = id",
                [
                    $feedKey,
                    $companyName . ' — ' . $meta['display_name'],
                    $meta['deadline_local_time'],
                    $companyId,
                ]
            );
        }
    }
}
