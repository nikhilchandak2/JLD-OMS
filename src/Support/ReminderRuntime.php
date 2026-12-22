<?php

namespace App\Support;

/**
 * Resolves BusyPayBot paths and starts the OMS reminder worker.
 */
class ReminderRuntime
{
    public static function projectRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function companyDir(string $company): ?string
    {
        $root = self::projectRoot();
        $map = [
            'jld_minerals' => $root . DIRECTORY_SEPARATOR . 'BusyPayBot' . DIRECTORY_SEPARATOR . 'JLD Minerals Private Limited',
            'jaichand' => $root . DIRECTORY_SEPARATOR . 'BusyPayBot' . DIRECTORY_SEPARATOR . 'Jaichand Lal Daga',
        ];
        return $map[$company] ?? null;
    }

    public static function pythonBin(): string
    {
        $value = $_ENV['PYTHON_PATH'] ?? $_SERVER['PYTHON_PATH'] ?? getenv('PYTHON_PATH');
        $value = is_string($value) ? trim($value) : '';
        if ($value !== '') {
            return $value;
        }
        return PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3';
    }

    /** @return list<string> */
    public static function scriptCandidates(string $company): array
    {
        $root = self::projectRoot();
        $candidates = [];

        $envKey = $company === 'jaichand' ? 'REMINDERS_SCRIPT_JAICHAND' : 'REMINDERS_SCRIPT_JLD_MINERALS';
        $env = $_ENV[$envKey] ?? getenv($envKey);
        if (is_string($env) && trim($env) !== '') {
            $candidates[] = trim($env);
        }

        $dir = self::companyDir($company);
        if ($dir !== null) {
            $candidates[] = $dir . DIRECTORY_SEPARATOR . 'main.py';
        }

        if (PHP_OS_FAMILY === 'Windows') {
            if ($company === 'jld_minerals') {
                $candidates[] = 'C:/BusyPayBot/JLD Minerals Private Limited/main.py';
            } elseif ($company === 'jaichand') {
                $candidates[] = 'C:/BusyPayBot/Jaichand Lal Daga/main.py';
            }
        } else {
            if ($company === 'jld_minerals') {
                $candidates[] = '/var/www/oms/BusyPayBot/JLD Minerals Private Limited/main.py';
                $candidates[] = '/var/www/tracking/BusyPayBot/JLD Minerals Private Limited/main.py';
                $candidates[] = '/var/www/busypaybot/jld-minerals/main.py';
            } elseif ($company === 'jaichand') {
                $candidates[] = '/var/www/oms/BusyPayBot/Jaichand Lal Daga/main.py';
                $candidates[] = '/var/www/tracking/BusyPayBot/Jaichand Lal Daga/main.py';
                $candidates[] = '/var/www/busypaybot/jaichand/main.py';
            }
        }

        $resolved = [];
        foreach ($candidates as $path) {
            if ($path[0] !== '/' && !preg_match('#^[A-Za-z]:[/\\\\]#', $path)) {
                $path = $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
            }
            $resolved[] = $path;
        }
        return array_values(array_unique($resolved));
    }

    public static function resolveScript(string $company): ?string
    {
        foreach (self::scriptCandidates($company) as $path) {
            $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
            if (is_file($normalized)) {
                $real = realpath($normalized);
                return $real !== false ? $real : $normalized;
            }
        }
        return null;
    }

    public static function phpBin(): string
    {
        $env = $_ENV['PHP_CLI_PATH'] ?? getenv('PHP_CLI_PATH');
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }
        $bin = PHP_BINARY ?: 'php';
        if (PHP_OS_FAMILY === 'Windows' && stripos($bin, 'php-cgi') !== false) {
            $cli = dirname($bin) . DIRECTORY_SEPARATOR . 'php.exe';
            if (is_file($cli)) {
                return $cli;
            }
        }
        if (PHP_SAPI !== 'cli') {
            $base = strtolower(basename($bin));
            if ($base !== 'php' && $base !== 'php.exe') {
                $cliGuess = PHP_OS_FAMILY === 'Windows'
                    ? dirname($bin) . DIRECTORY_SEPARATOR . 'php.exe'
                    : dirname($bin) . DIRECTORY_SEPARATOR . 'php';
                if (is_file($cliGuess)) {
                    return $cliGuess;
                }
                return 'php';
            }
        }
        return $bin;
    }

    public static function functionDisabled(string $name): bool
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return in_array($name, $disabled, true);
    }

    public static function isJobId(string $jobId): bool
    {
        return (bool) preg_match('/^[a-f0-9]{32}$/', $jobId);
    }

    public static function startWorker(string $jobId): bool
    {
        if (!self::isJobId($jobId)) {
            return false;
        }

        $root = self::projectRoot();
        $php = self::phpBin();
        $script = $root . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'run_reminder_job.php';
        if (!is_file($script)) {
            return false;
        }

        $logDir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        @mkdir($logDir, 0775, true);
        $log = $logDir . DIRECTORY_SEPARATOR . 'reminders_worker.log';

        if (PHP_OS_FAMILY === 'Windows') {
            if (self::functionDisabled('popen') && self::functionDisabled('exec')) {
                return false;
            }
            $cmd = 'start /B "" ' . escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($jobId)
                . ' >> ' . escapeshellarg($log) . ' 2>&1';
            if (!self::functionDisabled('popen')) {
                $handle = @popen($cmd, 'r');
                if ($handle === false) {
                    return false;
                }
                pclose($handle);
                return true;
            }
            @exec($cmd);
            return true;
        }

        if (self::functionDisabled('exec')) {
            return false;
        }

        $cmd = escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($jobId)
            . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
        @exec($cmd, $unused, $code);
        return $code === 0;
    }
}
