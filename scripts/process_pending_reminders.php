<?php
/**
 * Cron fallback: start workers for pending reminder jobs.
 * Example: * * * * * php /var/www/oms/scripts/process_pending_reminders.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

$jobsDir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'reminders_jobs';
if (!is_dir($jobsDir)) {
    exit(0);
}

foreach (glob($jobsDir . DIRECTORY_SEPARATOR . '*.json') ?: [] as $path) {
    $job = json_decode((string) file_get_contents($path), true);
    if (!is_array($job) || ($job['status'] ?? '') !== 'pending') {
        continue;
    }
    $id = (string) ($job['id'] ?? '');
    if ($id !== '') {
        \App\Support\ReminderRuntime::startWorker($id);
    }
}
