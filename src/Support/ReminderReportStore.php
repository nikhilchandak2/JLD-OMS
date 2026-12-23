<?php

namespace App\Support;

/**
 * Finds reminder delivery-report PDFs for a company, including reports that
 * were generated but not copied onto the job record.
 */
class ReminderReportStore
{
    public static function jobsDir(): string
    {
        return ReminderRuntime::projectRoot() . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'reminders_jobs';
    }

    public static function reportsDir(): string
    {
        return ReminderRuntime::projectRoot() . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'reminders_reports';
    }

    public static function storedPath(string $jobId): string
    {
        return self::reportsDir() . DIRECTORY_SEPARATOR . $jobId . '.pdf';
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listForCompany(string $company): array
    {
        if (!ReminderCompany::isValid($company)) {
            return [];
        }

        $rows = [];
        foreach (glob(self::jobsDir() . DIRECTORY_SEPARATOR . '*.json') ?: [] as $path) {
            $job = json_decode((string) file_get_contents($path), true);
            if (!is_array($job) || ($job['company'] ?? '') !== $company) {
                continue;
            }
            $jobId = (string) ($job['id'] ?? '');
            if (!ReminderRuntime::isJobId($jobId)) {
                continue;
            }
            $pdf = self::ensureStored($job);
            $when = (string) ($job['completed_at'] ?? $job['started_at'] ?? $job['created_at'] ?? '');
            $rows[] = [
                'id' => $jobId,
                'company' => $company,
                'status' => (string) ($job['status'] ?? ''),
                'created_at' => (string) ($job['created_at'] ?? ''),
                'started_at' => (string) ($job['started_at'] ?? ''),
                'completed_at' => (string) ($job['completed_at'] ?? ''),
                'sort_at' => $when,
                'csv_name' => (string) ($job['csv']['original_name'] ?? ''),
                'report_available' => $pdf !== null,
                'open_url' => $pdf !== null ? '/api/reminders/jobs/' . rawurlencode($jobId) . '/report' : null,
                'download_url' => $pdf !== null ? '/api/reminders/jobs/' . rawurlencode($jobId) . '/report?download=1' : null,
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            return strcmp((string) $b['sort_at'], (string) $a['sort_at']);
        });

        return $rows;
    }

    /**
     * @param array<string,mixed> $job
     */
    public static function ensureStored(array $job): ?string
    {
        $jobId = (string) ($job['id'] ?? '');
        if (!ReminderRuntime::isJobId($jobId)) {
            return null;
        }

        $stored = self::storedPath($jobId);
        if (is_file($stored)) {
            return $stored;
        }

        $existing = (string) ($job['report']['path'] ?? '');
        if ($existing !== '' && is_file($existing)) {
            return self::copyIntoStore($existing, $stored) ? $stored : $existing;
        }

        $found = self::findGeneratedPdf($job);
        if ($found === null) {
            return null;
        }

        return self::copyIntoStore($found, $stored) ? $stored : $found;
    }

    /**
     * @param array<string,mixed> $job
     */
    public static function findGeneratedPdf(array $job): ?string
    {
        $fromOutput = self::pathFromJobOutput((string) ($job['output'] ?? ''));
        if ($fromOutput !== null) {
            return $fromOutput;
        }

        $company = (string) ($job['company'] ?? '');
        $companyDir = ReminderRuntime::companyDir($company);
        if ($companyDir === null) {
            return null;
        }
        $outputDir = $companyDir . DIRECTORY_SEPARATOR . 'output';
        if (!is_dir($outputDir)) {
            return null;
        }

        $start = self::timestamp($job['started_at'] ?? $job['created_at'] ?? null);
        $end = self::timestamp($job['completed_at'] ?? $job['heartbeat_at'] ?? null);
        if ($start === null) {
            return null;
        }
        $end = $end ?? ($start + 6 * 3600);

        $best = null;
        $bestDelta = null;
        foreach (glob($outputDir . DIRECTORY_SEPARATOR . 'delivery_report_*.pdf') ?: [] as $path) {
            if (!is_file($path)) {
                continue;
            }
            $mtime = filemtime($path);
            if ($mtime === false || $mtime < ($start - 30) || $mtime > ($end + 180)) {
                continue;
            }
            $delta = abs($mtime - $end);
            if ($bestDelta === null || $delta < $bestDelta) {
                $best = $path;
                $bestDelta = $delta;
            }
        }

        return $best;
    }

    private static function pathFromJobOutput(string $output): ?string
    {
        if ($output === '') {
            return null;
        }
        if (!preg_match_all('/(?:Full path:\s*|Delivery report saved:\s*|Creating delivery report:\s*)([^\r\n]+delivery_report_[0-9_]+\.pdf)/i', $output, $matches)) {
            return null;
        }
        $candidates = array_reverse($matches[1]);
        foreach ($candidates as $raw) {
            $path = trim($raw, " \t\"'");
            if ($path !== '' && is_file($path)) {
                return $path;
            }
            $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
            if (is_file($normalized)) {
                return $normalized;
            }
        }
        return null;
    }

    private static function copyIntoStore(string $source, string $dest): bool
    {
        @mkdir(dirname($dest), 0775, true);
        return @copy($source, $dest) && is_file($dest);
    }

    private static function timestamp(mixed $value): ?int
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $ts = strtotime($value);
        return $ts === false ? null : $ts;
    }
}
