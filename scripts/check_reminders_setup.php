<?php
/**
 * Run on the server to verify reminders .env and script paths:
 *   php scripts/check_reminders_setup.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

$keys = [
    'REMINDERS_SCRIPT_JLD_MINERALS',
    'REMINDERS_SCRIPT_JAICHAND',
    'REMINDERS_SCRIPT',
    'PYTHON_PATH',
];

echo "Project root: {$root}\n";
echo "PHP user: " . (function_exists('posix_getpwuid') && function_exists('posix_geteuid')
    ? (posix_getpwuid(posix_geteuid())['name'] ?? '?')
    : get_current_user()) . "\n";
echo 'open_basedir: ' . (ini_get('open_basedir') ?: '(none)') . "\n\n";

$paths = [];
foreach ($keys as $key) {
    $v = $_ENV[$key] ?? getenv($key);
    echo "{$key}=" . ($v === false || $v === '' ? '(not set)' : $v) . "\n";
    if (is_string($v) && $v !== '') {
        $paths[] = $v;
    }
}

$bundled = $root . '/scripts/send_reminders.py';
$paths[] = $bundled;
$paths[] = $root . '/BusyPayBot/JLD Minerals Private Limited/main.py';
$paths[] = $root . '/BusyPayBot/Jaichand Lal Daga/main.py';
$paths[] = $root . '/BusyPayBot/JLD Minerals Private Limited/config.json';
$paths[] = $root . '/BusyPayBot/Jaichand Lal Daga/config.json';
$paths[] = $root . '/BusyPayBot/JLD Minerals Private Limited/master_contacts.csv';
$paths[] = $root . '/BusyPayBot/Jaichand Lal Daga/master_contacts.csv';

echo "\nPath checks:\n";
$missing = 0;
foreach (array_unique($paths) as $path) {
    $exists = is_file($path);
    $readable = $exists && is_readable($path);
    echo ($exists ? 'OK  ' : 'MISS') . '  ' . $path;
    if ($exists && !$readable) {
        echo '  (not readable by PHP)';
    }
    echo "\n";
    if (!$exists || !$readable) {
        $missing++;
    }
}

$python = \App\Support\ReminderRuntime::pythonBin();
echo "\nPython: {$python}\n";
$versionCmd = escapeshellarg($python) . ' --version';
$versionOut = [];
$versionCode = 1;
@exec($versionCmd . ' 2>&1', $versionOut, $versionCode);
echo ($versionCode === 0 ? 'OK  ' : 'MISS') . '  ' . trim(implode(' ', $versionOut)) . "\n";
if ($versionCode !== 0) {
    $missing++;
}

$importCmd = escapeshellarg($python) . ' -c ' . escapeshellarg('import twilio, reportlab, boto3, pandas, requests');
$importOut = [];
$importCode = 1;
@exec($importCmd . ' 2>&1', $importOut, $importCode);
echo ($importCode === 0 ? 'OK  ' : 'MISS') . "  Python reminder packages\n";
if ($importCode !== 0 && $importOut) {
    echo '      ' . trim(implode("\n      ", $importOut)) . "\n";
}
if ($importCode !== 0) {
    $missing++;
}

foreach ([
    $root . '/storage/reminders_uploads',
    $root . '/storage/reminders_jobs',
    $root . '/storage/reminders_reports',
    $root . '/storage/logs',
] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $writable = is_dir($dir) && is_writable($dir);
    echo ($writable ? 'OK  ' : 'MISS') . '  writable ' . $dir . "\n";
    if (!$writable) {
        $missing++;
    }
}

echo $missing === 0 ? "\nReminders setup looks ready.\n" : "\nReminders setup is incomplete ({$missing} checks failed).\n";
exit($missing === 0 ? 0 : 1);
