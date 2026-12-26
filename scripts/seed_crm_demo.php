<?php
/**
 * Seeds (or clears) illustrative JLD Minerals CRM demo records in the CRM workspace ONLY.
 * Does not touch OMS orders, dispatch, parties, products, accounts, or users tables.
 *
 * Usage:
 *   php scripts/seed_crm_demo.php          # insert/update demo CRM records mapped to real OMS users
 *   php scripts/seed_crm_demo.php --clear  # remove only the seeded demo CRM records
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\Core\Database;
use App\Services\CrmWorkspaceEngine;
use App\Services\CrmWorkspaceIdentity;
use App\Services\CrmWorkspaceStore;

$root = dirname(__DIR__);
$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->load();
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Kolkata');

$clear = in_array('--clear', $argv ?? [], true);
$prefix = 'demo-seed-';

$store = new CrmWorkspaceStore();
$db = new Database();

if ($clear) {
    $loaded = $store->load();
    $db->beginTransaction();
    try {
        $stmt = $db->query('DELETE FROM crm_workspace_entries WHERE id LIKE ?', [$prefix . '%']);
        $removed = $stmt->rowCount();
        $db->query('INSERT INTO crm_workspace_revisions (revision) VALUES (?)', [$loaded['revision'] + 1]);
        $db->commit();
    } catch (\Throwable $e) {
        $db->rollback();
        fwrite(STDERR, "Failed to clear CRM demo data: " . $e->getMessage() . "\n");
        exit(1);
    }
    $store->deleteFile($prefix . 'guide-file');
    echo "Cleared {$removed} CRM demo entries (revision " . ($loaded['revision'] + 1) . ").\n";
    exit(0);
}

$node = CrmWorkspaceEngine::nodeBinary();
if ($node === null) {
    fwrite(STDERR, "Node.js is required to generate CRM demo records.\n");
    exit(1);
}

$exportScript = $root . '/scripts/crm_demo_export.mjs';
$proc = proc_open([$node, $exportScript], [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
], $pipes, $root);
if (!is_resource($proc)) {
    fwrite(STDERR, "Could not start Node.js demo exporter.\n");
    exit(1);
}
fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($proc);
if ($exitCode !== 0 || !$stdout) {
    fwrite(STDERR, "Demo export failed: " . trim((string)$stderr) . "\n");
    exit(1);
}

$demo = json_decode($stdout, true);
if (!is_array($demo) || empty($demo['records'])) {
    fwrite(STDERR, "Invalid demo dataset.\n");
    exit(1);
}

$identity = new CrmWorkspaceIdentity();
$loaded = $store->load();
$before = $loaded['state'];
$state = $identity->sync($before);

$activeUsers = array_values(array_filter($state['users'], static fn(array $u): bool => !empty($u['active'])));
if ($activeUsers === []) {
    fwrite(STDERR, "No active OMS users with CRM access found.\n");
    exit(1);
}

$admins = array_values(array_filter($activeUsers, static fn(array $u): bool => in_array($u['role'] ?? '', ['Administrator', 'Management'], true)));
$sales = array_values(array_filter($activeUsers, static fn(array $u): bool => in_array($u['role'] ?? '', ['Sales', 'Sales manager'], true)));
$tech = array_values(array_filter($activeUsers, static fn(array $u): bool => ($u['role'] ?? '') === 'Technical'));

$primaryAdmin = $admins[0] ?? $activeUsers[0];
$salesPool = $sales !== [] ? $sales : [$primaryAdmin];
$managerUser = $admins[0] ?? $salesPool[0];
$techUser = $tech[0] ?? null;

// Map each demo customer to a real sales user round-robin so every sales/marketing login sees demo data.
$customerOwner = [];
$customerArea = [];
$customerIds = [];
$idx = 0;
foreach ($demo['records'] as $rec) {
    if (($rec['kind'] ?? '') === 'customer') {
        $oldId = (string)$rec['id'];
        $assigned = $salesPool[$idx % count($salesPool)];
        $customerOwner[$oldId] = $assigned['id'];
        $customerArea[$oldId] = !empty($assigned['area']) ? (string)$assigned['area'] : ((string)($rec['area'] ?? 'Gujarat'));
        $customerIds[$oldId] = $prefix . $oldId;
        $idx++;
    }
}

// Build complete ID map so all cross-references (customer, opportunity, source, linked, record) stay valid.
$idMap = [];
foreach ($demo['records'] as $rec) {
    $oldId = (string)$rec['id'];
    $idMap[$oldId] = $prefix . $oldId;
}

$mapUser = static function (?string $oldUser, ?string $oldCustomerId) use ($customerOwner, $primaryAdmin, $managerUser, $techUser, $salesPool): string {
    if ($oldCustomerId !== null && isset($customerOwner[$oldCustomerId])) {
        if ($oldUser === 'demo-admin') {
            return $primaryAdmin['id'];
        }
        if ($oldUser === 'demo-manager') {
            return $managerUser['id'];
        }
        if ($oldUser === 'demo-tech' && $techUser !== null) {
            return $techUser['id'];
        }
        return $customerOwner[$oldCustomerId];
    }
    return match ($oldUser) {
        'demo-admin' => $primaryAdmin['id'],
        'demo-manager' => $managerUser['id'],
        'demo-tech' => $techUser['id'] ?? $primaryAdmin['id'],
        'demo-sales2' => $salesPool[1 % count($salesPool)]['id'],
        'demo-north' => $salesPool[2 % count($salesPool)]['id'],
        default => $salesPool[0]['id'],
    };
};

// Keep any existing real records; replace only previously seeded demo-seed-* records.
$existingRealRecords = array_values(array_filter(
    $state['records'] ?? [],
    static fn(array $r): bool => !str_starts_with((string)($r['id'] ?? ''), $prefix)
));
$existingRealFiles = array_values(array_filter(
    $state['files'] ?? [],
    static fn(array $f): bool => !str_starts_with((string)($f['id'] ?? ''), $prefix)
));

$seededRecords = [];
foreach ($demo['records'] as $rec) {
    $oldId = (string)$rec['id'];
    $kind = (string)($rec['kind'] ?? '');
    $oldCust = $kind === 'customer' ? $oldId : (isset($rec['customer']) ? (string)$rec['customer'] : null);

    $rec['id'] = $idMap[$oldId];
    $rec['demoSeed'] = true;

    if ($kind === 'customer') {
        $ownerId = $customerOwner[$oldId];
        $rec['owner'] = $ownerId;
        $rec['by'] = $primaryAdmin['id'];
        $rec['area'] = $customerArea[$oldId];
        $collabs = [];
        if ($techUser !== null && !empty($rec['collaborators'])) {
            $collabs[] = $techUser['id'];
        }
        $rec['collaborators'] = $collabs;
    } elseif ($kind === 'document') {
        $rec['owner'] = $primaryAdmin['id'];
        $rec['by'] = $primaryAdmin['id'];
        $rec['audience'] = ['Sales', 'Sales manager', 'Technical', 'Management', 'Administrator'];
    } else {
        $rec['owner'] = $mapUser(isset($rec['owner']) ? (string)$rec['owner'] : null, $oldCust);
        $rec['by'] = $mapUser(isset($rec['by']) ? (string)$rec['by'] : null, $oldCust);
        if (!empty($rec['assignedBy'])) {
            $rec['assignedBy'] = $mapUser((string)$rec['assignedBy'], $oldCust);
        }
    }

    foreach (['customer', 'opportunity', 'source', 'linked'] as $refField) {
        if (!empty($rec[$refField]) && isset($idMap[(string)$rec[$refField]])) {
            $rec[$refField] = $idMap[(string)$rec[$refField]];
        }
    }

    $seededRecords[] = $rec;
}

$seededFiles = [];
foreach ($demo['files'] ?? [] as $file) {
    $newFileId = $prefix . preg_replace('/^demo-/', '', (string)$file['id']);
    $oldRecord = (string)($file['record'] ?? '');
    $file['id'] = $newFileId;
    $file['record'] = $idMap[$oldRecord] ?? ($prefix . $oldRecord);
    $file['by'] = $primaryAdmin['id'];
    $content = "JLD Minerals - Field Visit Training Notes (Demo Document)\n\n"
        . "1. Confirm customer kiln type, clay grade, and monthly consumption.\n"
        . "2. Record sample dispatch reference and target lab evaluation date.\n"
        . "3. Log visit outcome and next follow-up task before leaving the plant.\n";
    file_put_contents($store->filePath($newFileId), $content);
    $file['size'] = strlen($content);
    $seededFiles[] = $file;
}

$state['records'] = array_merge($existingRealRecords, $seededRecords);
$state['files'] = array_merge($existingRealFiles, $seededFiles);

// Merge demo production types & clay grades into settings without overwriting existing custom items.
$existingTypes = $state['settings']['types'] ?? [];
foreach ($demo['settings']['types'] ?? [] as $t) {
    if (!in_array($t, $existingTypes, true)) {
        $existingTypes[] = $t;
    }
}
$state['settings']['types'] = $existingTypes;

$existingProducts = $state['settings']['products'] ?? [];
foreach ($demo['settings']['products'] ?? [] as $p) {
    if (!in_array($p, $existingProducts, true)) {
        $existingProducts[] = $p;
    }
}
$state['settings']['products'] = $existingProducts;

if (!$store->persist($state, $loaded['revision'], $before)) {
    fwrite(STDERR, "Workspace changed concurrently; rerun the seeder.\n");
    exit(1);
}

$counts = [];
foreach ($seededRecords as $r) {
    $k = (string)($r['kind'] ?? 'other');
    $counts[$k] = ($counts[$k] ?? 0) + 1;
}
ksort($counts);

echo "Seeded " . count($seededRecords) . " CRM demo records (revision " . ($loaded['revision'] + 1) . ") across " . count($salesPool) . " sales/owner account(s):\n";
foreach ($counts as $k => $n) {
    echo "  - {$k}: {$n}\n";
}
echo "Library files seeded: " . count($seededFiles) . "\n";
echo "To remove only demo data later: php scripts/seed_crm_demo.php --clear\n";
