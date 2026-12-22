<?php

namespace App\Support;

use App\Services\AuthService;

/**
 * Fleet pages already require admin or operator. APIs use the same gate.
 */
class FleetAccess
{
    public static function require(AuthService $auth): bool
    {
        $user = $auth->getCurrentUser();
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Unauthorized']);
            return false;
        }
        if (!$auth->hasAnyRole(['admin', 'operator'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Fleet access required']);
            return false;
        }

        return true;
    }
}
