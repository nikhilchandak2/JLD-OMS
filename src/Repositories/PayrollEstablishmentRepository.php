<?php

namespace App\Repositories;

use App\Core\Database;
use App\Support\TableSchema;

class PayrollEstablishmentRepository
{
    private Database $database;

    public function __construct()
    {
        $this->database = new Database();
    }

    public function findByCompanyId(int $companyId): ?array
    {
        if (!TableSchema::hasTable('payroll_establishments')) {
            return null;
        }
        $row = $this->database->fetch(
            'SELECT * FROM payroll_establishments WHERE company_id = ?',
            [$companyId]
        );
        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function listWithCompanies(): array
    {
        if (!TableSchema::hasTable('payroll_establishments')) {
            return [];
        }
        return $this->database->fetchAll(
            'SELECT pe.*, c.name AS company_name, c.code AS company_code
             FROM payroll_establishments pe
             INNER JOIN companies c ON c.id = pe.company_id
             ORDER BY c.name ASC'
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function upsertForCompany(int $companyId, array $data): array
    {
        $existing = $this->findByCompanyId($companyId);
        $fields = [
            'legal_form' => (string)($data['legal_form'] ?? 'company'),
            'establishment_type' => (string)($data['establishment_type'] ?? 'commercial'),
            'state' => strtoupper((string)($data['state'] ?? 'RJ')),
            'pf_code' => $this->nullableString($data['pf_code'] ?? null),
            'esi_code' => $this->nullableString($data['esi_code'] ?? null),
            'pf_registered' => !empty($data['pf_registered']) ? 1 : 0,
            'esi_registered' => !empty($data['esi_registered']) ? 1 : 0,
            'gratuity_registered' => !empty($data['gratuity_registered']) ? 1 : 0,
            'esi_override' => !empty($data['esi_override']) ? 1 : 0,
            'da_mode' => (string)($data['da_mode'] ?? 'percent'),
            'da_percent' => (float)($data['da_percent'] ?? 0),
            'da_amount' => (float)($data['da_amount'] ?? 0),
            'mw_industry' => (string)($data['mw_industry'] ?? 'commercial'),
            'bonus_percent' => (float)($data['bonus_percent'] ?? 8.33),
            'bonus_annual_only' => !empty($data['bonus_annual_only']) ? 1 : 0,
            'notes' => $this->nullableString($data['notes'] ?? null),
        ];

        if ($existing) {
            $this->database->execute(
                'UPDATE payroll_establishments SET
                    legal_form = ?, establishment_type = ?, state = ?,
                    pf_code = ?, esi_code = ?, pf_registered = ?, esi_registered = ?,
                    gratuity_registered = ?, esi_override = ?, da_mode = ?, da_percent = ?,
                    da_amount = ?, mw_industry = ?, bonus_percent = ?, bonus_annual_only = ?, notes = ?
                 WHERE company_id = ?',
                [
                    $fields['legal_form'], $fields['establishment_type'], $fields['state'],
                    $fields['pf_code'], $fields['esi_code'], $fields['pf_registered'], $fields['esi_registered'],
                    $fields['gratuity_registered'], $fields['esi_override'], $fields['da_mode'], $fields['da_percent'],
                    $fields['da_amount'], $fields['mw_industry'], $fields['bonus_percent'], $fields['bonus_annual_only'], $fields['notes'],
                    $companyId,
                ]
            );
        } else {
            $this->database->execute(
                'INSERT INTO payroll_establishments (
                    company_id, legal_form, establishment_type, state, pf_code, esi_code,
                    pf_registered, esi_registered, gratuity_registered, esi_override,
                    da_mode, da_percent, da_amount, mw_industry, bonus_percent, bonus_annual_only, notes
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $companyId, $fields['legal_form'], $fields['establishment_type'], $fields['state'],
                    $fields['pf_code'], $fields['esi_code'], $fields['pf_registered'], $fields['esi_registered'],
                    $fields['gratuity_registered'], $fields['esi_override'], $fields['da_mode'], $fields['da_percent'],
                    $fields['da_amount'], $fields['mw_industry'], $fields['bonus_percent'], $fields['bonus_annual_only'], $fields['notes'],
                ]
            );
        }

        $saved = $this->findByCompanyId($companyId);
        return $saved ?? [];
    }

    public function updateHeadcount(int $companyId, int $count): void
    {
        $this->database->execute(
            'UPDATE payroll_establishments SET employee_count_snapshot = ? WHERE company_id = ?',
            [$count, $companyId]
        );
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string)$value);
        return $text === '' ? null : $text;
    }
}
