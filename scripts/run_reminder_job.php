<?php
/**
 * Process one OMS reminders job on this server.
 *
 * Usage: php scripts/run_reminder_job.php <jobId>
 */
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

$jobId = $argv[1] ?? '';
if (!\App\Support\ReminderRuntime::isJobId($jobId)) {
    fwrite(STDERR, "Job id required\n");
    exit(1);
}

$jobsDir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'reminders_jobs';
$reportsDir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'reminders_reports';
@mkdir($jobsDir, 0775, true);
@mkdir($reportsDir, 0775, true);

$jobPath = $jobsDir . DIRECTORY_SEPARATOR . $jobId . '.json';
if (!is_file($jobPath)) {
    fwrite(STDERR, "Job not found\n");
    exit(1);
}

$writeJob = static function (array $job) use ($jobPath): void {
    file_put_contents($jobPath, json_encode($job, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
};

$claim = fopen($jobPath, 'c+');
if ($claim === false || !flock($claim, LOCK_EX)) {
    fwrite(STDERR, "Could not claim job\n");
    exit(1);
}
$claimedRaw = stream_get_contents($claim);
$job = is_string($claimedRaw) && $claimedRaw !== '' ? json_decode($claimedRaw, true) : null;
if (!is_array($job)) {
    flock($claim, LOCK_UN);
    fclose($claim);
    fwrite(STDERR, "Invalid job file\n");
    exit(1);
}

$status = (string) ($job['status'] ?? '');
if ($status === 'completed' || $status === 'failed' || $status === 'running') {
    flock($claim, LOCK_UN);
    fclose($claim);
    exit(0);
}

$job['status'] = 'running';
$job['started_at'] = gmdate('c');
$job['heartbeat_at'] = $job['started_at'];
$job['runner'] = ['id' => 'oms-server', 'ip' => 'local'];
$job['output'] = "OMS started reminder processing...\n";
ftruncate($claim, 0);
rewind($claim);
fwrite($claim, json_encode($job, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
fflush($claim);
flock($claim, LOCK_UN);
fclose($claim);

$company = (string) ($job['company'] ?? '');
$csvPath = (string) ($job['csv']['path'] ?? '');
$scriptPath = \App\Support\ReminderRuntime::resolveScript($company);
$python = \App\Support\ReminderRuntime::pythonBin();

if ($scriptPath === null || !is_file($csvPath)) {
    $job['status'] = 'failed';
    $job['success'] = false;
    $job['completed_at'] = gmdate('c');
    $job['exit_code'] = 1;
    $job['output'] = $scriptPath === null
        ? 'BusyPayBot main.py was not found on this OMS server.'
        : 'Uploaded CSV is missing.';
    $writeJob($job);
    exit(1);
}

$companyDir = dirname($scriptPath);
$configPath = $companyDir . DIRECTORY_SEPARATOR . 'config.json';
$contactsPath = $companyDir . DIRECTORY_SEPARATOR . 'master_contacts.csv';
if (!is_file($configPath) || !is_file($contactsPath)) {
    $job['status'] = 'failed';
    $job['success'] = false;
    $job['completed_at'] = gmdate('c');
    $job['exit_code'] = 1;
    $missing = [];
    if (!is_file($configPath)) {
        $missing[] = 'config.json';
    }
    if (!is_file($contactsPath)) {
        $missing[] = 'master_contacts.csv';
    }
    $job['output'] = 'Reminder setup is incomplete on this OMS server. Missing: ' . implode(', ', $missing) . '.';
    $writeJob($job);
    exit(1);
}

$lockPath = $jobsDir . DIRECTORY_SEPARATOR . 'lock_' . preg_replace('/[^a-z0-9_]/', '', $company) . '.lock';
$lock = fopen($lockPath, 'c');
if ($lock === false || !flock($lock, LOCK_EX)) {
    $job['status'] = 'failed';
    $job['success'] = false;
    $job['completed_at'] = gmdate('c');
    $job['exit_code'] = 1;
    $job['output'] = 'Could not lock this company while reminders were running.';
    $writeJob($job);
    exit(1);
}

$startedAt = time();
$cmd = [$python, '-u', $scriptPath, $csvPath];
$descriptor = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

putenv('PYTHONUNBUFFERED=1');
putenv('PYTHONIOENCODING=utf-8');

$proc = proc_open($cmd, $descriptor, $pipes, $companyDir);
if (!is_resource($proc)) {
    $job['status'] = 'failed';
    $job['success'] = false;
    $job['completed_at'] = gmdate('c');
    $job['exit_code'] = 1;
    $job['output'] = 'Could not start Python reminders script. Check PYTHON_PATH and that proc_open is allowed for PHP CLI.';
    $writeJob($job);
    flock($lock, LOCK_UN);
    fclose($lock);
    exit(1);
}

fclose($pipes[0]);
stream_set_blocking($pipes[1], false);
stream_set_blocking($pipes[2], false);

$output = '';
$lastWrite = 0;
while (true) {
    $chunk = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    if (is_string($chunk) && $chunk !== '') {
        $output .= $chunk;
    }
    if (is_string($err) && $err !== '') {
        $output .= $err;
    }
    $statusInfo = proc_get_status($proc);
    if (time() - $lastWrite >= 2) {
        $job['heartbeat_at'] = gmdate('c');
        $job['output'] = $output !== '' ? $output : "OMS is sending reminders...\n";
        $writeJob($job);
        $lastWrite = time();
    }
    if (!$statusInfo['running']) {
        $restOut = stream_get_contents($pipes[1]);
        $restErr = stream_get_contents($pipes[2]);
        if (is_string($restOut)) {
            $output .= $restOut;
        }
        if (is_string($restErr)) {
            $output .= $restErr;
        }
        break;
    }
    usleep(300000);
}

fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($proc);

$reportPath = null;
$outputDir = $companyDir . DIRECTORY_SEPARATOR . 'output';
if (is_dir($outputDir)) {
    $reports = glob($outputDir . DIRECTORY_SEPARATOR . 'delivery_report_*.pdf') ?: [];
    usort($reports, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    if (!empty($reports[0]) && is_file($reports[0]) && filemtime($reports[0]) >= ($startedAt - 5)) {
        $dest = $reportsDir . DIRECTORY_SEPARATOR . $jobId . '.pdf';
        if (@copy($reports[0], $dest)) {
            $reportPath = $dest;
        }
    }
}

$job['status'] = $exitCode === 0 ? 'completed' : 'failed';
$job['success'] = $exitCode === 0;
$job['completed_at'] = gmdate('c');
$job['heartbeat_at'] = $job['completed_at'];
$job['exit_code'] = $exitCode;
$job['output'] = trim($output) !== '' ? $output : '(no output)';
$job['report'] = $reportPath ? ['path' => $reportPath] : null;
$writeJob($job);

flock($lock, LOCK_UN);
fclose($lock);
exit($exitCode === 0 ? 0 : 1);
