<?php

namespace App\Services;

use App\Core\Database;
use App\Models\CrmContact;
use App\Repositories\AuditLogRepository;
use App\Repositories\CrmContactRepository;
use App\Repositories\CrmTechIntakeRepository;
use App\Repositories\PartyRepository;

class TechIntakeService
{
    private const RAW_TABLE = 'crm_tech_intake_raw_materials';
    private const PHYSICAL_TABLE = 'crm_tech_intake_physical';
    private const CHEMICAL_TABLE = 'crm_tech_intake_chemical';
    private const ACTIONS_TABLE = 'crm_tech_intake_actions';

    private const RAW_COLUMNS = [
        'raw_material', 'grade_spec', 'function_application', 'supplier', 'origin_country',
        'qty_month', 'qty_unit', 'currency', 'cfr_price', 'destination_port', 'moq',
        'lead_time_days', 'payment_terms', 'quote_date', 'valid_until', 'packaging',
        'current_stock', 'supply_quality_concerns', 'target_cfr_price', 'spec_links', 'demand_remarks',
    ];
    private const PHYSICAL_COLUMNS = [
        'material_body', 'material_id_grade', 'supplier_lot', 'test_date', 'moisture_pct',
        'density', 'viscosity_value', 'viscosity_unit', 'residue_pct', 'sieve_size_um',
        'plasticity_method', 'dry_mor_mpa', 'drying_shrinkage_pct', 'firing_shrinkage_pct',
        'loi_pct', 'fired_mor_mpa', 'water_absorption_pct', 'lab_l', 'lab_a', 'lab_b',
        'test_conditions', 'report_link',
    ];
    private const CHEMICAL_COLUMNS = [
        'material_body', 'material_id_grade', 'supplier_lot', 'test_date', 'sio2', 'al2o3',
        'k2o', 'na2o', 'cao', 'fe2o3', 'tio2', 'mgo', 'loi_pct', 'reported_total', 'te_value',
        'te_definition', 'material_type', 'moisture_pct', 'test_method_basis', 'coa_link',
    ];
    private const ACTION_COLUMNS = [
        'material_line_id', 'issue', 'priority', 'next_action', 'owner_name', 'opened_date',
        'due_date', 'status', 'result_evidence', 'customer_acceptance', 'closed_date',
    ];
    private const NUMERIC_COLUMNS = [
        'qty_month', 'cfr_price', 'moq', 'lead_time_days', 'current_stock', 'target_cfr_price',
        'moisture_pct', 'density', 'viscosity_value', 'residue_pct', 'sieve_size_um',
        'dry_mor_mpa', 'drying_shrinkage_pct', 'firing_shrinkage_pct', 'loi_pct', 'fired_mor_mpa',
        'water_absorption_pct', 'lab_l', 'lab_a', 'lab_b', 'sio2', 'al2o3', 'k2o', 'na2o',
        'cao', 'fe2o3', 'tio2', 'mgo', 'reported_total', 'te_value',
    ];

    private Database $database;
    private CrmTechIntakeRepository $intakes;
    private PartyRepository $parties;
    private CrmContactRepository $contacts;
    private AuditLogRepository $audit;
    private TechIntakePolicy $policy;
    /** @var array<string,mixed> */
    private array $config;

    public function __construct()
    {
        $this->database = new Database();
        $this->intakes = new CrmTechIntakeRepository();
        $this->parties = new PartyRepository();
        $this->contacts = new CrmContactRepository();
        $this->audit = new AuditLogRepository();
        $this->policy = new TechIntakePolicy();
        $this->config = require dirname(__DIR__, 2) . '/config/crm_tech_intake.php';
    }

    /** @param array{id:?int,role:?string} $actor */
    public function meta(array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, TechIntakePolicy::VIEW);

        return [
            'contact_slots' => $this->config['contact_slots'],
            'profile_groups' => $this->config['profile_groups'],
            'process_groups' => $this->config['process_groups'],
            'raw_material_columns' => $this->config['raw_material_columns'],
            'action_columns' => $this->config['action_columns'],
            'production_params' => $this->config['production_params'],
            'physical_columns' => $this->config['physical_columns'],
            'chemical_columns' => $this->config['chemical_columns'],
            'can_edit' => $this->policy->can($actor['role'] ?? null, TechIntakePolicy::EDIT),
        ];
    }

    /** @param array{id:?int,role:?string} $actor */
    public function searchParties(string $query, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, TechIntakePolicy::VIEW);

        return $this->intakes->searchParties($query);
    }

    /** @param array{id:?int,role:?string} $actor */
    public function list(string $query, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, TechIntakePolicy::VIEW);
        $rows = $this->intakes->listRecent(80, $query);
        foreach ($rows as &$row) {
            $row['completeness_pct'] = $this->completenessForIntake((int)$row['id'])['overall_pct'];
        }
        unset($row);

        return $rows;
    }

    /**
     * @param array{id:?int,role:?string} $actor
     * @return array<string,mixed>
     */
    public function ensureForParty(int $partyId, array $actor, ?string $siteLabel = null): array
    {
        $this->policy->assertCan($actor['role'] ?? null, TechIntakePolicy::EDIT);
        $party = $this->parties->findById($partyId);
        if ($party === null) {
            throw new TechIntakeException('Party not found.');
        }

        $existing = $this->intakes->listByParty($partyId);
        $label = trim((string)$siteLabel);
        if ($label === '') {
            if ($existing !== []) {
                return $this->workbook((int)$existing[0]['id'], $actor);
            }
            $label = 'Main plant';
        } else {
            foreach ($existing as $row) {
                if (strcasecmp((string)$row['site_label'], $label) === 0) {
                    return $this->workbook((int)$row['id'], $actor);
                }
            }
        }

        $this->database->beginTransaction();
        try {
            $id = $this->intakes->create($partyId, $label, $actor['id'] ?? null);
            $this->seedDefaults($id, $party->toArray());
            $this->audit->log($actor['id'] ?? null, 'crm_tech_intakes', $id, 'CREATE', null, [
                'party_id' => $partyId,
                'site_label' => $label,
            ]);
            $this->database->commit();
        } catch (\Throwable $e) {
            $this->database->rollback();
            throw $e;
        }

        return $this->workbook($id, $actor);
    }

    /** @param array{id:?int,role:?string} $actor */
    public function workbook(int $intakeId, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, TechIntakePolicy::VIEW);
        $intake = $this->requireIntake($intakeId);
        $raw = array_map([$this, 'presentRawMaterial'], $this->intakes->rows(self::RAW_TABLE, $intakeId));
        $productionStored = $this->intakes->productionByKey($intakeId);
        $production = [];
        foreach ($this->config['production_params'] as $param) {
            $stored = $productionStored[$param['key']] ?? [];
            $production[] = [
                'param_key' => $param['key'],
                'stage' => $param['stage'],
                'label' => $param['label'],
                'unit' => $param['unit'],
                'actual_value' => $stored['actual_value'] ?? '',
                'target_value' => $stored['target_value'] ?? '',
                'notes' => $stored['notes'] ?? '',
            ];
        }

        $contacts = $this->decodeContacts($intake['contacts_json'] ?? null);
        $profileFields = $this->intakes->fieldsForSheet($intakeId, 'profile');
        $processFields = $this->intakes->fieldsForSheet($intakeId, 'process');

        return [
            'intake' => [
                'id' => (int)$intake['id'],
                'party_id' => (int)$intake['party_id'],
                'party_name' => $intake['party_name'],
                'site_label' => $intake['site_label'],
                'status' => $intake['status'],
                'review_date' => $intake['review_date'],
                'next_review_date' => $intake['next_review_date'],
                'updated_at' => $intake['updated_at'],
                'updated_by_name' => $intake['updated_by_name'] ?? null,
                'sites' => array_map(static fn($r) => [
                    'id' => (int)$r['id'],
                    'site_label' => $r['site_label'],
                    'updated_at' => $r['updated_at'],
                ], $this->intakes->listByParty((int)$intake['party_id'])),
            ],
            'contacts' => $contacts,
            'profile_fields' => $profileFields,
            'process_fields' => $processFields,
            'raw_materials' => $raw,
            'production' => $production,
            'physical' => $this->intakes->rows(self::PHYSICAL_TABLE, $intakeId),
            'chemical' => $this->intakes->rows(self::CHEMICAL_TABLE, $intakeId),
            'actions' => $this->intakes->rows(self::ACTIONS_TABLE, $intakeId),
            'completeness' => $this->completeness($profileFields, $processFields, $raw, $production, $contacts, $intakeId),
            'can_edit' => $this->policy->can($actor['role'] ?? null, TechIntakePolicy::EDIT),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @param array{id:?int,role:?string} $actor
     */
    public function saveSheet(int $intakeId, string $sheet, array $input, array $actor): array
    {
        $this->policy->assertCan($actor['role'] ?? null, TechIntakePolicy::EDIT);
        $this->requireIntake($intakeId);

        switch ($sheet) {
            case 'profile':
                $this->saveProfile($intakeId, $input, $actor);
                break;
            case 'process':
                $this->saveProcess($intakeId, $input, $actor);
                break;
            case 'raw_materials':
                $this->saveRowSheet($intakeId, self::RAW_TABLE, self::RAW_COLUMNS, $input, 'RM-', 'material_code');
                break;
            case 'physical':
                $this->saveRowSheet($intakeId, self::PHYSICAL_TABLE, self::PHYSICAL_COLUMNS, $input, null, null);
                break;
            case 'chemical':
                $this->saveRowSheet($intakeId, self::CHEMICAL_TABLE, self::CHEMICAL_COLUMNS, $input, null, null);
                break;
            case 'actions':
                $this->saveRowSheet($intakeId, self::ACTIONS_TABLE, self::ACTION_COLUMNS, $input, 'ACT-', 'action_code');
                break;
            case 'production':
                $this->saveProduction($intakeId, $input);
                break;
            default:
                throw new TechIntakeException('Unknown intake sheet.');
        }

        $this->intakes->updateIntake($intakeId, ['updated_by_user_id' => $actor['id'] ?? null]);
        $this->audit->log($actor['id'] ?? null, 'crm_tech_intakes', $intakeId, 'UPDATE', null, ['sheet' => $sheet]);

        return $this->workbook($intakeId, $actor);
    }

    /** @param array<string,mixed> $party */
    private function seedDefaults(int $intakeId, array $party): void
    {
        $profile = [
            'company_legal_name' => (string)($party['name'] ?? ''),
            'plant_site_address' => trim((string)($party['factory_locations'] ?? '') . "\n" . (string)($party['address'] ?? '')),
            'industry_end_markets' => (string)($party['industry_type'] ?? ''),
            'products_manufactured' => (string)($party['products_introduced'] ?? ''),
            'monthly_finished_output' => (string)($party['production_capacity'] ?? ''),
        ];
        $this->intakes->upsertFields($intakeId, 'profile', $profile);

        $order = 0;
        foreach ($this->config['default_physical_materials'] as $name) {
            $this->intakes->insertRow(self::PHYSICAL_TABLE, [
                'intake_id' => $intakeId,
                'sort_order' => $order++,
                'material_body' => $name,
            ]);
        }
        $order = 0;
        foreach ($this->config['default_chemical_materials'] as $name) {
            $this->intakes->insertRow(self::CHEMICAL_TABLE, [
                'intake_id' => $intakeId,
                'sort_order' => $order++,
                'material_body' => $name,
            ]);
        }
    }

    /**
     * @param array<string,mixed> $input
     * @param array{id:?int,role:?string} $actor
     */
    private function saveProfile(int $intakeId, array $input, array $actor): void
    {
        $allowed = $this->fieldKeys($this->config['profile_groups']);
        $fields = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $input['fields'] ?? [])) {
                $fields[$key] = $input['fields'][$key];
            }
        }
        if ($fields !== []) {
            $this->intakes->upsertFields($intakeId, 'profile', $fields);
        }

        $patch = ['updated_by_user_id' => $actor['id'] ?? null];
        if (array_key_exists('site_label', $input)) {
            $label = trim((string)$input['site_label']);
            $patch['site_label'] = $label === '' ? 'Main plant' : $label;
        }
        foreach (['review_date', 'next_review_date'] as $dateKey) {
            if (array_key_exists($dateKey, $input)) {
                $patch[$dateKey] = $this->nullableDate($input[$dateKey]);
            }
        }
        if (isset($input['contacts']) && is_array($input['contacts'])) {
            $contacts = $this->normalizeContacts($input['contacts']);
            $patch['contacts_json'] = json_encode($contacts);
            $this->syncContacts((int)$this->requireIntake($intakeId)['party_id'], $contacts, $actor);
        }
        $this->intakes->updateIntake($intakeId, $patch);
    }

    /**
     * @param array<string,mixed> $input
     * @param array{id:?int,role:?string} $actor
     */
    private function saveProcess(int $intakeId, array $input, array $actor): void
    {
        $allowed = $this->fieldKeys($this->config['process_groups']);
        $fields = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $input['fields'] ?? [])) {
                $fields[$key] = $input['fields'][$key];
            }
        }
        if ($fields !== []) {
            $this->intakes->upsertFields($intakeId, 'process', $fields);
        }
        $this->intakes->updateIntake($intakeId, ['updated_by_user_id' => $actor['id'] ?? null]);
    }

    /**
     * @param list<string> $columns
     * @param array<string,mixed> $input
     */
    private function saveRowSheet(int $intakeId, string $table, array $columns, array $input, ?string $codePrefix, ?string $codeColumn): void
    {
        $rows = $input['rows'] ?? [];
        if (!is_array($rows)) {
            throw new TechIntakeException('rows must be an array.');
        }
        $deleteIds = $input['deleted_ids'] ?? [];
        if (is_array($deleteIds)) {
            foreach ($deleteIds as $id) {
                $this->intakes->deleteRow($table, (int)$id, $intakeId);
            }
        }

        $sort = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $data = ['sort_order' => $sort++];
            foreach ($columns as $column) {
                if (!array_key_exists($column, $row)) {
                    continue;
                }
                $data[$column] = $this->normalizeCell($column, $row[$column]);
            }
            $id = (int)($row['id'] ?? 0);
            if ($id > 0) {
                $this->intakes->updateRow($table, $id, $intakeId, $data);
                continue;
            }
            $data['intake_id'] = $intakeId;
            if ($codePrefix !== null && $codeColumn !== null) {
                $data[$codeColumn] = $this->intakes->nextCode($table, $intakeId, $codeColumn, $codePrefix);
            }
            $this->intakes->insertRow($table, $data);
        }
    }

    /** @param array<string,mixed> $input */
    private function saveProduction(int $intakeId, array $input): void
    {
        $params = $input['params'] ?? [];
        if (!is_array($params)) {
            throw new TechIntakeException('params must be an array.');
        }
        $allowed = [];
        foreach ($this->config['production_params'] as $param) {
            $allowed[$param['key']] = true;
        }
        foreach ($params as $key => $values) {
            $key = (string)$key;
            if (!isset($allowed[$key]) || !is_array($values)) {
                continue;
            }
            $actual = $this->nullableString($values['actual_value'] ?? null);
            $target = $this->nullableString($values['target_value'] ?? null);
            $notes = $this->nullableString($values['notes'] ?? null);
            $this->intakes->upsertProduction($intakeId, $key, $actual, $target, $notes);
        }
    }

    /**
     * @param array<string,mixed> $contacts
     * @param array{id:?int,role:?string} $actor
     */
    private function syncContacts(int $partyId, array $contacts, array $actor): void
    {
        $existing = $this->contacts->findByParty($partyId);
        foreach ($this->config['contact_slots'] as $slot => $meta) {
            if (empty($meta['sync_to_crm'])) {
                continue;
            }
            $person = $contacts[$slot] ?? [];
            $name = trim((string)($person['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $crmRole = (string)$meta['crm_role'];
            $payload = [
                'name' => $name,
                'role' => $crmRole,
                'phone' => trim((string)($person['phone'] ?? '')),
                'email' => trim((string)($person['email'] ?? '')),
                'influence_level' => $meta['influence'] ?? 'unknown',
                'context_notes' => trim((string)($person['role'] ?? '')),
            ];
            $match = null;
            foreach ($existing as $contact) {
                if ($contact->role === $crmRole) {
                    $match = $contact;
                    break;
                }
            }
            if ($match !== null) {
                $this->contacts->update($match->id, $payload);
                continue;
            }
            $model = new CrmContact(array_merge($payload, [
                'party_id' => $partyId,
                'is_primary' => $slot === 'decision_maker' ? 1 : 0,
                'introduced_by_user_id' => $actor['id'] ?? null,
                'introduced_on' => date('Y-m-d'),
            ]));
            $created = $this->contacts->create($model);
            if ($created) {
                $existing[] = $created;
            }
        }
    }

    /** @param array<string,mixed> $row */
    private function presentRawMaterial(array $row): array
    {
        $qty = $row['qty_month'] !== null && $row['qty_month'] !== '' ? (float)$row['qty_month'] : null;
        $price = $row['cfr_price'] !== null && $row['cfr_price'] !== '' ? (float)$row['cfr_price'] : null;
        $row['monthly_cfr_value'] = ($qty !== null && $price !== null) ? round($qty * $price, 4) : null;

        return $row;
    }

    /**
     * @param array<string,string> $profile
     * @param array<string,string> $process
     * @param list<array<string,mixed>> $raw
     * @param list<array<string,mixed>> $production
     * @param array<string,mixed> $contacts
     * @return array<string,mixed>
     */
    private function completeness(array $profile, array $process, array $raw, array $production, array $contacts, int $intakeId): array
    {
        $profileTotal = count($this->fieldKeys($this->config['profile_groups'])) + 2 + (count($this->config['contact_slots']) * 1);
        $profileFilled = $this->countFilled($profile);
        foreach (array_keys($this->config['contact_slots']) as $slot) {
            if (trim((string)($contacts[$slot]['name'] ?? '')) !== '') {
                $profileFilled++;
            }
        }
        $intake = $this->intakes->findById($intakeId);
        if (trim((string)($intake['review_date'] ?? '')) !== '') {
            $profileFilled++;
        }
        if (trim((string)($intake['next_review_date'] ?? '')) !== '') {
            $profileFilled++;
        }

        $processKeys = $this->fieldKeys($this->config['process_groups']);
        $processFilled = $this->countFilled($process);

        $rawFilled = 0;
        foreach ($raw as $row) {
            if (trim((string)($row['raw_material'] ?? '')) !== '') {
                $rawFilled++;
            }
        }
        $prodFilled = 0;
        foreach ($production as $row) {
            if (trim((string)($row['actual_value'] ?? '')) !== '' || trim((string)($row['target_value'] ?? '')) !== '') {
                $prodFilled++;
            }
        }
        $physical = $this->intakes->rows(self::PHYSICAL_TABLE, $intakeId);
        $chemical = $this->intakes->rows(self::CHEMICAL_TABLE, $intakeId);
        $physFilled = $this->countLabRows($physical);
        $chemFilled = $this->countLabRows($chemical);
        $actions = $this->intakes->rows(self::ACTIONS_TABLE, $intakeId);
        $actionFilled = 0;
        foreach ($actions as $row) {
            if (trim((string)($row['issue'] ?? '')) !== '') {
                $actionFilled++;
            }
        }

        $sections = [
            'profile' => ['filled' => $profileFilled, 'total' => $profileTotal],
            'raw_materials' => ['filled' => $rawFilled, 'total' => max(1, $rawFilled)],
            'process' => ['filled' => $processFilled, 'total' => count($processKeys)],
            'actions' => ['filled' => $actionFilled, 'total' => max(1, $actionFilled)],
            'production' => ['filled' => $prodFilled, 'total' => count($this->config['production_params'])],
            'physical' => ['filled' => $physFilled, 'total' => max(count($this->config['default_physical_materials']), $physFilled)],
            'chemical' => ['filled' => $chemFilled, 'total' => max(count($this->config['default_chemical_materials']), $chemFilled)],
        ];
        $filled = 0;
        $total = 0;
        foreach ($sections as $section) {
            $filled += $section['filled'];
            $total += $section['total'];
        }

        return [
            'sections' => $sections,
            'overall_pct' => $total > 0 ? (int)round(100 * $filled / $total) : 0,
        ];
    }

    private function completenessForIntake(int $intakeId): array
    {
        $profile = $this->intakes->fieldsForSheet($intakeId, 'profile');
        $process = $this->intakes->fieldsForSheet($intakeId, 'process');
        $raw = $this->intakes->rows(self::RAW_TABLE, $intakeId);
        $productionStored = $this->intakes->productionByKey($intakeId);
        $production = [];
        foreach ($this->config['production_params'] as $param) {
            $stored = $productionStored[$param['key']] ?? [];
            $production[] = [
                'actual_value' => $stored['actual_value'] ?? '',
                'target_value' => $stored['target_value'] ?? '',
            ];
        }
        $intake = $this->intakes->findById($intakeId);

        return $this->completeness(
            $profile,
            $process,
            $raw,
            $production,
            $this->decodeContacts($intake['contacts_json'] ?? null),
            $intakeId
        );
    }

    /** @param list<array<string,mixed>> $rows */
    private function countLabRows(array $rows): int
    {
        $n = 0;
        foreach ($rows as $row) {
            foreach ($row as $key => $value) {
                if (in_array($key, ['id', 'intake_id', 'sort_order', 'material_body', 'created_at', 'updated_at'], true)) {
                    continue;
                }
                if (trim((string)$value) !== '') {
                    $n++;
                    break;
                }
            }
        }

        return $n;
    }

    /** @param array<string,string> $fields */
    private function countFilled(array $fields): int
    {
        $n = 0;
        foreach ($fields as $value) {
            if (trim((string)$value) !== '') {
                $n++;
            }
        }

        return $n;
    }

    /** @param list<array<string,mixed>> $groups @return list<string> */
    private function fieldKeys(array $groups): array
    {
        $keys = [];
        foreach ($groups as $group) {
            foreach ($group['fields'] as $field) {
                $keys[] = $field['key'];
            }
        }

        return $keys;
    }

    /** @return array<string,array{name:string,role:string,email:string,phone:string}> */
    private function decodeContacts(mixed $json): array
    {
        $decoded = is_string($json) ? json_decode($json, true) : (is_array($json) ? $json : []);
        $out = [];
        foreach (array_keys($this->config['contact_slots']) as $slot) {
            $row = is_array($decoded[$slot] ?? null) ? $decoded[$slot] : [];
            $out[$slot] = [
                'name' => (string)($row['name'] ?? ''),
                'role' => (string)($row['role'] ?? ''),
                'email' => (string)($row['email'] ?? ''),
                'phone' => (string)($row['phone'] ?? ''),
            ];
        }

        return $out;
    }

    /** @param array<string,mixed> $input @return array<string,array{name:string,role:string,email:string,phone:string}> */
    private function normalizeContacts(array $input): array
    {
        $out = [];
        foreach (array_keys($this->config['contact_slots']) as $slot) {
            $row = is_array($input[$slot] ?? null) ? $input[$slot] : [];
            $out[$slot] = [
                'name' => trim((string)($row['name'] ?? '')),
                'role' => trim((string)($row['role'] ?? '')),
                'email' => trim((string)($row['email'] ?? '')),
                'phone' => trim((string)($row['phone'] ?? '')),
            ];
        }

        return $out;
    }

    private function normalizeCell(string $column, mixed $value): mixed
    {
        if ($value === '' || $value === null) {
            return null;
        }
        if (in_array($column, self::NUMERIC_COLUMNS, true)) {
            if (!is_numeric($value)) {
                return null;
            }
            return $column === 'lead_time_days' ? (int)$value : (float)$value;
        }
        if (str_ends_with($column, '_date') || $column === 'valid_until') {
            return $this->nullableDate($value);
        }

        return is_string($value) ? trim($value) : $value;
    }

    private function nullableDate(mixed $value): ?string
    {
        $text = trim((string)$value);
        if ($text === '') {
            return null;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
            throw new TechIntakeException('Dates must be yyyy-mm-dd.');
        }

        return $text;
    }

    private function nullableString(mixed $value): ?string
    {
        $text = trim((string)$value);

        return $text === '' ? null : $text;
    }

    /** @return array<string,mixed> */
    private function requireIntake(int $intakeId): array
    {
        if (!$this->intakes->isReady()) {
            throw new TechIntakeException('Technical intake tables are not installed. Run migrations.');
        }
        $row = $this->intakes->findById($intakeId);
        if ($row === null) {
            throw new TechIntakeException('Intake workbook not found.');
        }

        return $row;
    }
}
