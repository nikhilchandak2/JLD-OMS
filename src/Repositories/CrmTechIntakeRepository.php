<?php

namespace App\Repositories;

use App\Core\Database;
use App\Support\TableSchema;

class CrmTechIntakeRepository
{
    private Database $database;

    public function __construct()
    {
        $this->database = new Database();
    }

    public function isReady(): bool
    {
        return TableSchema::hasTable('crm_tech_intakes');
    }

    public function findById(int $id): ?array
    {
        if (!$this->isReady() || $id <= 0) {
            return null;
        }
        return $this->database->fetch(
            "SELECT i.*, p.name AS party_name, p.address AS party_address,
                    p.industry_type AS party_industry, p.factory_locations AS party_factory_locations,
                    cu.name AS updated_by_name
             FROM crm_tech_intakes i
             INNER JOIN parties p ON p.id = i.party_id
             LEFT JOIN users cu ON cu.id = i.updated_by_user_id
             WHERE i.id = ?",
            [$id]
        );
    }

    /** @return list<array<string,mixed>> */
    public function listByParty(int $partyId): array
    {
        if (!$this->isReady() || $partyId <= 0) {
            return [];
        }
        return $this->database->fetchAll(
            "SELECT i.*, p.name AS party_name
             FROM crm_tech_intakes i
             INNER JOIN parties p ON p.id = i.party_id
             WHERE i.party_id = ?
             ORDER BY i.updated_at DESC, i.id DESC",
            [$partyId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function listRecent(int $limit = 80, string $query = ''): array
    {
        if (!$this->isReady()) {
            return [];
        }
        $limit = max(1, min(200, $limit));
        $sql = "SELECT i.*, p.name AS party_name,
                       (SELECT COUNT(*) FROM crm_tech_intake_actions a
                         WHERE a.intake_id = i.id AND a.status <> 'Closed') AS open_actions
                FROM crm_tech_intakes i
                INNER JOIN parties p ON p.id = i.party_id";
        $params = [];
        $query = trim($query);
        if ($query !== '') {
            $sql .= " WHERE p.name LIKE ? OR i.site_label LIKE ?";
            $like = '%' . $query . '%';
            $params = [$like, $like];
        }
        $sql .= " ORDER BY i.updated_at DESC LIMIT {$limit}";

        return $this->database->fetchAll($sql, $params);
    }

    public function create(int $partyId, string $siteLabel, ?int $userId): int
    {
        $this->database->execute(
            "INSERT INTO crm_tech_intakes (party_id, site_label, status, created_by_user_id, updated_by_user_id)
             VALUES (?, ?, 'open', ?, ?)",
            [$partyId, $siteLabel, $userId, $userId]
        );

        return (int)$this->database->lastInsertId();
    }

    public function updateIntake(int $id, array $data): void
    {
        $allowed = ['site_label', 'status', 'review_date', 'next_review_date', 'contacts_json', 'updated_by_user_id'];
        $sets = [];
        $values = [];
        foreach ($allowed as $column) {
            if (array_key_exists($column, $data)) {
                $sets[] = "{$column} = ?";
                $values[] = $data[$column];
            }
        }
        if ($sets === []) {
            return;
        }
        $values[] = $id;
        $this->database->execute(
            "UPDATE crm_tech_intakes SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE id = ?",
            $values
        );
    }

    /** @return array<string,string> */
    public function fieldsForSheet(int $intakeId, string $sheetKey): array
    {
        if (!TableSchema::hasTable('crm_tech_intake_fields')) {
            return [];
        }
        $rows = $this->database->fetchAll(
            "SELECT field_key, value_text FROM crm_tech_intake_fields WHERE intake_id = ? AND sheet_key = ?",
            [$intakeId, $sheetKey]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string)$row['field_key']] = (string)($row['value_text'] ?? '');
        }

        return $out;
    }

    /** @param array<string,string|null> $fields */
    public function upsertFields(int $intakeId, string $sheetKey, array $fields): void
    {
        foreach ($fields as $key => $value) {
            $text = $value === null ? '' : trim((string)$value);
            $this->database->execute(
                "INSERT INTO crm_tech_intake_fields (intake_id, sheet_key, field_key, value_text)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE value_text = VALUES(value_text), updated_at = NOW()",
                [$intakeId, $sheetKey, $key, $text === '' ? null : $text]
            );
        }
    }

    /** @return list<array<string,mixed>> */
    public function rows(string $table, int $intakeId): array
    {
        if (!TableSchema::hasTable($table)) {
            return [];
        }
        return $this->database->fetchAll(
            "SELECT * FROM `{$table}` WHERE intake_id = ? ORDER BY sort_order ASC, id ASC",
            [$intakeId]
        );
    }

    public function insertRow(string $table, array $data): int
    {
        $columns = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $this->database->execute(
            "INSERT INTO `{$table}` (" . implode(', ', $columns) . ") VALUES ({$placeholders})",
            array_values($data)
        );

        return (int)$this->database->lastInsertId();
    }

    public function updateRow(string $table, int $id, int $intakeId, array $data): void
    {
        if ($data === []) {
            return;
        }
        $sets = [];
        $values = [];
        foreach ($data as $column => $value) {
            $sets[] = "`{$column}` = ?";
            $values[] = $value;
        }
        $values[] = $id;
        $values[] = $intakeId;
        $this->database->execute(
            "UPDATE `{$table}` SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE id = ? AND intake_id = ?",
            $values
        );
    }

    public function deleteRow(string $table, int $id, int $intakeId): void
    {
        $this->database->execute(
            "DELETE FROM `{$table}` WHERE id = ? AND intake_id = ?",
            [$id, $intakeId]
        );
    }

    public function nextCode(string $table, int $intakeId, string $column, string $prefix): string
    {
        $row = $this->database->fetch(
            "SELECT COUNT(*) AS c FROM `{$table}` WHERE intake_id = ?",
            [$intakeId]
        );
        $n = (int)($row['c'] ?? 0) + 1;

        return $prefix . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
    }

    /** @return array<string,array<string,mixed>> */
    public function productionByKey(int $intakeId): array
    {
        if (!TableSchema::hasTable('crm_tech_intake_production')) {
            return [];
        }
        $rows = $this->database->fetchAll(
            "SELECT * FROM crm_tech_intake_production WHERE intake_id = ?",
            [$intakeId]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string)$row['param_key']] = $row;
        }

        return $out;
    }

    public function upsertProduction(int $intakeId, string $paramKey, ?string $actual, ?string $target, ?string $notes): void
    {
        $this->database->execute(
            "INSERT INTO crm_tech_intake_production (intake_id, param_key, actual_value, target_value, notes)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                actual_value = VALUES(actual_value),
                target_value = VALUES(target_value),
                notes = VALUES(notes),
                updated_at = NOW()",
            [$intakeId, $paramKey, $actual, $target, $notes]
        );
    }

    /** @return list<array<string,mixed>> */
    public function searchParties(string $query, int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $query = trim($query);
        if ($query === '') {
            return $this->database->fetchAll(
                "SELECT id, name, region, industry_type FROM parties WHERE is_active = 1 ORDER BY name ASC LIMIT {$limit}"
            );
        }
        $like = '%' . $query . '%';
        return $this->database->fetchAll(
            "SELECT id, name, region, industry_type FROM parties
             WHERE is_active = 1 AND (name LIKE ? OR contact_person LIKE ?)
             ORDER BY name ASC LIMIT {$limit}",
            [$like, $like]
        );
    }
}
