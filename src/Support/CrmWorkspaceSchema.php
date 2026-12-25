<?php

namespace App\Support;

use App\Core\Database;

class CrmWorkspaceSchema
{
    private static bool $applied = false;

    public static function apply(): void
    {
        if (self::$applied) {
            return;
        }
        self::$applied = true;
        $pdo = (new Database())->getConnection();
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS crm_workspace_revisions (
                revision INT NOT NULL PRIMARY KEY
            )"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS crm_workspace_entries (
                bucket VARCHAR(32) NOT NULL,
                id VARCHAR(64) NOT NULL,
                payload LONGTEXT NOT NULL,
                PRIMARY KEY (bucket, id)
            )"
        );
        $dir = dirname(__DIR__, 2) . '/storage/crm_workspace';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
    }
}
