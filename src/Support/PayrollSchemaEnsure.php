<?php

namespace App\Support;

use App\Core\Database;
use Throwable;

/**
 * Idempotent payroll tables + statutory seed so a live DB that has not run
 * migrate.php still grows the module on the next request.
 */
class PayrollSchemaEnsure
{
    private static bool $applied = false;

    public static function apply(): void
    {
        if (self::$applied) {
            return;
        }
        self::$applied = true;

        try {
            $db = new Database();
            $pdo = $db->getConnection();
            self::createTables($pdo);
            self::seedRules($pdo);
            self::seedEstablishments($pdo);
            TableSchema::forget();
        } catch (Throwable $e) {
            error_log('PayrollSchemaEnsure: ' . $e->getMessage());
        }
    }

    private static function createTables(\PDO $pdo): void
    {
        $path = dirname(__DIR__, 2) . '/database/migrations/057_payroll.sql';
        if (!is_readable($path)) {
            return;
        }
        $sql = (string)file_get_contents($path);
        $sql = preg_replace('~/\*[\s\S]*?\*/~', '', $sql) ?? $sql;
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            try {
                $pdo->exec($statement);
            } catch (Throwable $e) {
                $msg = $e->getMessage();
                $ignorable = stripos($msg, 'already exists') !== false
                    || stripos($msg, 'Duplicate') !== false;
                if (!$ignorable) {
                    error_log('PayrollSchemaEnsure DDL: ' . $msg);
                }
            }
        }
    }

    private static function seedRules(\PDO $pdo): void
    {
        if (!self::tableExists($pdo, 'payroll_statutory_rules')) {
            return;
        }
        $count = (int)$pdo->query('SELECT COUNT(*) FROM payroll_statutory_rules')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO payroll_statutory_rules (rule_key, label, effective_from, effective_to, payload, notes)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach (PayrollStatutoryDefaults::rows() as $row) {
            $stmt->execute([
                $row['rule_key'],
                $row['label'],
                $row['effective_from'],
                $row['effective_to'],
                json_encode($row['payload'], JSON_UNESCAPED_UNICODE),
                $row['notes'],
            ]);
        }
    }

    private static function seedEstablishments(\PDO $pdo): void
    {
        if (!self::tableExists($pdo, 'payroll_establishments') || !self::tableExists($pdo, 'companies')) {
            return;
        }

        $defaults = [
            'JAICHAND_LAL_DAGA' => ['proprietorship', 'commercial', 'commercial'],
            'JLD_MINERALS_PRIVATE_LIMITED' => ['company', 'factory', 'factory'],
            'JL_DAGA_MINES_MINERALS' => ['partnership', 'mine', 'mining'],
        ];

        $insert = $pdo->prepare(
            'INSERT INTO payroll_establishments
                (company_id, legal_form, establishment_type, state, da_mode, mw_industry, bonus_percent)
             SELECT c.id, ?, ?, \'RJ\', \'percent\', ?, 8.33
             FROM companies c
             LEFT JOIN payroll_establishments pe ON pe.company_id = c.id
             WHERE c.code = ? AND pe.id IS NULL'
        );
        foreach ($defaults as $code => [$legal, $type, $industry]) {
            try {
                $insert->execute([$legal, $type, $industry, $code]);
            } catch (Throwable $e) {
                error_log('PayrollSchemaEnsure establishment seed: ' . $e->getMessage());
            }
        }
    }

    private static function tableExists(\PDO $pdo, string $table): bool
    {
        $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
        return $stmt !== false && $stmt->fetch() !== false;
    }
}
