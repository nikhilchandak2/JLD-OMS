<?php

namespace App\Services;

use RuntimeException;

/**
 * Runs the zip CRM rules in Node using the original core.js.
 * That keeps live OMS behaviour identical to the sales workspace source.
 */
class CrmWorkspaceEngine
{
    public function emptyState(): array
    {
        return $this->run(['op' => 'empty'])['state'];
    }

    public function view(array $state, array $user): array
    {
        return $this->run(['op' => 'view', 'state' => $state, 'user' => $user])['state'];
    }

    public function apply(array $state, array $user, array $cmd, ?string $now = null): array
    {
        $payload = ['op' => 'apply', 'state' => $state, 'user' => $user, 'cmd' => $cmd];
        if ($now !== null) {
            $payload['now'] = $now;
        }
        return $this->run($payload);
    }

    public function scheduledWork(array $state, ?string $now = null): array
    {
        return $this->run(['op' => 'scheduled', 'state' => $state, 'now' => $now ?? gmdate('c')]);
    }

    public function canSee(array $state, array $user, ?array $record): bool
    {
        if ($record === null) {
            return false;
        }
        return (bool)($this->run(['op' => 'canSee', 'state' => $state, 'user' => $user, 'record' => $record, 'id' => $record['id'] ?? ''])['ok'] ?? false);
    }

    public function markFileOpened(array $state, array $user, array $file, ?string $now = null): array
    {
        return $this->run([
            'op' => 'markFileOpened',
            'state' => $state,
            'user' => $user,
            'file' => $file,
            'now' => $now ?? gmdate('c'),
        ])['state'];
    }

    public static function nodeBinary(): ?string
    {
        static $cached = false;
        static $found = null;
        if ($cached) {
            return $found;
        }
        $cached = true;
        foreach (['node', 'node.exe'] as $bin) {
            $out = [];
            $code = 1;
            exec(escapeshellcmd($bin) . ' -v', $out, $code);
            if ($code === 0) {
                $found = $bin;
                return $found;
            }
        }
        return null;
    }

    private function run(array $payload): array
    {
        $node = self::nodeBinary();
        if ($node === null) {
            throw new RuntimeException('Node.js is required to run the CRM workspace rules.');
        }
        $script = dirname(__DIR__, 2) . '/scripts/crm_workspace_engine.mjs';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open([$node, $script], $descriptors, $pipes, dirname(__DIR__, 2));
        if (!is_resource($process)) {
            throw new RuntimeException('CRM engine could not start.');
        }
        fwrite($pipes[0], json_encode($payload, JSON_UNESCAPED_UNICODE));
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $decoded = json_decode((string)$stdout, true);
        if (!is_array($decoded)) {
            throw new RuntimeException($stderr !== '' ? trim($stderr) : 'CRM engine returned an unreadable response.');
        }
        if ($code !== 0 || isset($decoded['error'])) {
            throw new RuntimeException((string)($decoded['error'] ?? 'CRM engine failed.'));
        }
        return $decoded;
    }
}
