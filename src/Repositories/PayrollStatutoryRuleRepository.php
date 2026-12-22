<?php

namespace App\Repositories;

use App\Core\Database;
use App\Support\TableSchema;

class PayrollStatutoryRuleRepository
{
    private Database $database;

    public function __construct()
    {
        $this->database = new Database();
    }

    /** @return list<array<string,mixed>> */
    public function listAll(): array
    {
        if (!TableSchema::hasTable('payroll_statutory_rules')) {
            return [];
        }
        $rows = $this->database->fetchAll(
            'SELECT * FROM payroll_statutory_rules ORDER BY rule_key ASC, effective_from DESC'
        );
        return array_map([$this, 'decode'], $rows);
    }

    /**
     * @return array<string, array<string,mixed>>
     */
    public function payloadsForDate(string $asOf): array
    {
        if (!TableSchema::hasTable('payroll_statutory_rules')) {
            return [];
        }
        $rows = $this->database->fetchAll(
            'SELECT rule_key, payload FROM payroll_statutory_rules
             WHERE effective_from <= ?
               AND (effective_to IS NULL OR effective_to >= ?)
             ORDER BY rule_key ASC, effective_from DESC',
            [$asOf, $asOf]
        );
        $picked = [];
        foreach ($rows as $row) {
            $key = (string)$row['rule_key'];
            if (isset($picked[$key])) {
                continue;
            }
            $payload = $row['payload'] ?? [];
            if (is_string($payload)) {
                $decoded = json_decode($payload, true);
                $payload = is_array($decoded) ? $decoded : [];
            }
            $picked[$key] = is_array($payload) ? $payload : [];
        }
        return $picked;
    }

    public function findById(int $id): ?array
    {
        $row = $this->database->fetch('SELECT * FROM payroll_statutory_rules WHERE id = ?', [$id]);
        return $row ? $this->decode($row) : null;
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function create(array $data): array
    {
        $this->database->execute(
            'INSERT INTO payroll_statutory_rules (rule_key, label, effective_from, effective_to, payload, notes)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                (string)$data['rule_key'],
                (string)$data['label'],
                (string)$data['effective_from'],
                $this->nullableDate($data['effective_to'] ?? null),
                json_encode($data['payload'], JSON_UNESCAPED_UNICODE),
                $data['notes'] ?? null,
            ]
        );
        $row = $this->findById((int)$this->database->lastInsertId());
        if (!$row) {
            throw new \RuntimeException('Statutory rule could not be saved.');
        }
        return $row;
    }

    /** @return list<array<string,mixed>> */
    public function listByKey(string $ruleKey): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM payroll_statutory_rules WHERE rule_key = ? ORDER BY effective_from ASC',
            [$ruleKey]
        );
        return array_map([$this, 'decode'], $rows);
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, array $data): ?array
    {
        $existing = $this->findById($id);
        if (!$existing) {
            return null;
        }
        $payload = $data['payload'] ?? $existing['payload'];
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            if (!is_array($decoded)) {
                throw new \InvalidArgumentException('payload must be valid JSON');
            }
            $payload = $decoded;
        }
        if (!is_array($payload)) {
            throw new \InvalidArgumentException('payload must be an object');
        }
        $this->database->execute(
            'UPDATE payroll_statutory_rules
             SET label = ?, effective_from = ?, effective_to = ?, payload = ?, notes = ?
             WHERE id = ?',
            [
                (string)($data['label'] ?? $existing['label']),
                (string)($data['effective_from'] ?? $existing['effective_from']),
                $this->nullableDate($data['effective_to'] ?? $existing['effective_to'] ?? null),
                json_encode($payload, JSON_UNESCAPED_UNICODE),
                $data['notes'] ?? $existing['notes'],
                $id,
            ]
        );
        return $this->findById($id);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function decode(array $row): array
    {
        if (isset($row['payload']) && is_string($row['payload'])) {
            $decoded = json_decode($row['payload'], true);
            $row['payload'] = is_array($decoded) ? $decoded : [];
        }
        return $row;
    }

    private function nullableDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        return (string)$value;
    }
}
