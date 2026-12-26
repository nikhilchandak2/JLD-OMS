<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\GoogleAuthService;

class AuthController
{
    private AuthService $authService;
    
    public function __construct()
    {
        $this->authService = new AuthService();
    }
    
    public function login(): void
    {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }
        
        // Get input data
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';
        
        // Validate input
        if (empty($email) || empty($password)) {
            http_response_code(400);
            echo json_encode(['error' => 'Email and password are required']);
            return;
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid email format']);
            return;
        }
        
        // Attempt login
        $result = $this->authService->login($email, $password);
        
        if ($result['success']) {
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => $result['message'],
                'user' => $result['user']
            ]);
        } else {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'error' => $result['message']
            ]);
        }
    }
    
    public function logout(): void
    {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }
        
        $this->authService->logout();
        
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Logged out successfully'
        ]);
    }
    
    /**
     * Debug: check if session is valid (no auth required).
     * GET /api/session-status - use after login to verify session persists.
     */
    public function sessionStatus(): void
    {
        header('Content-Type: application/json');
        $authenticated = $this->authService->isAuthenticated();
        $user = $this->authService->getCurrentUser();
        echo json_encode([
            'authenticated' => $authenticated,
            'has_session' => isset($_SESSION['user_id']),
            'user_name' => $authenticated ? ($user['name'] ?? null) : null,
        ]);
    }
    
    public function me(): void
    {
        header('Content-Type: application/json');
        
        $user = $this->authService->getCurrentUser();
        
        if ($user) {
            echo json_encode([
                'success' => true,
                'user' => $user
            ]);
        } else {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'error' => 'Not authenticated'
            ]);
        }
    }
    
    public function requestPasswordReset(): void
    {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }
        
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $email = trim($input['email'] ?? '');
        
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Valid email is required']);
            return;
        }
        
        $token = $this->authService->generatePasswordResetToken($email);
        
        // Always return success for security (don't reveal if email exists)
        echo json_encode([
            'success' => true,
            'message' => 'If the email exists, a password reset link has been sent'
        ]);
        
        // In a real application, you would send an email with the token here
        // For demo purposes, we'll log it
        if ($token) {
            error_log("Password reset token for {$email}: {$token}");
        }
    }
    
    public function resetPassword(): void
    {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }
        
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        
        $token = $input['token'] ?? '';
        $password = $input['password'] ?? '';
        $confirmPassword = $input['confirm_password'] ?? '';
        
        // Validate input
        if (empty($token) || empty($password) || empty($confirmPassword)) {
            http_response_code(400);
            echo json_encode(['error' => 'Token, password, and confirmation are required']);
            return;
        }
        
        if ($password !== $confirmPassword) {
            http_response_code(400);
            echo json_encode(['error' => 'Passwords do not match']);
            return;
        }
        
        if (strlen($password) < 8) {
            http_response_code(400);
            echo json_encode(['error' => 'Password must be at least 8 characters long']);
            return;
        }
        
        // Reset password
        $success = $this->authService->resetPassword($token, $password);
        
        if ($success) {
            echo json_encode([
                'success' => true,
                'message' => 'Password reset successfully'
            ]);
        } else {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Invalid or expired reset token'
            ]);
        }
    }

    public function googleRedirect(): void
    {
        $google = new GoogleAuthService();
        $isApp = (($_GET['app'] ?? '') === '1')
            || str_contains((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'JLDCrmApp');
        $defaultRedirect = $isApp ? '/crm' : '';
        $redirect = $google->sanitizeRedirect((string)($_GET['redirect'] ?? ''), $defaultRedirect ?: '/crm');

        if (!$google->isConfigured()) {
            $this->failGoogleLogin('Google Sign-In is not configured on this server yet.', $redirect, $isApp);
            return;
        }

        try {
            $url = $google->buildAuthorizationUrl($redirect, $isApp);
            header('Location: ' . $url);
            exit;
        } catch (\Throwable $e) {
            $this->failGoogleLogin($e->getMessage(), $redirect, $isApp);
        }
    }

    public function googleCallback(): void
    {
        $google = new GoogleAuthService();
        $oauthError = trim((string)($_GET['error'] ?? ''));
        if ($oauthError !== '') {
            $msg = $oauthError === 'access_denied'
                ? 'Google sign-in was cancelled.'
                : ('Google sign-in failed: ' . $oauthError);
            $this->failGoogleLogin($msg, '/crm', false);
            return;
        }

        $code = trim((string)($_GET['code'] ?? ''));
        $state = trim((string)($_GET['state'] ?? ''));

        try {
            $verified = $google->verifyCallback($code, $state);
        } catch (\Throwable $e) {
            $this->failGoogleLogin($e->getMessage(), '/crm', false);
            return;
        }

        $isApp = !empty($verified['app']);
        $redirect = (string)$verified['redirect'];

        if ($isApp) {
            // Validate OMS user exists & is active before issuing app exchange token
            $probe = $this->authService->canLoginByVerifiedEmail($verified['email']);
            if (!$probe['success']) {
                $this->failGoogleLogin((string)$probe['message'], $redirect, true);
                return;
            }
            $exchangeToken = $google->createAppExchangeToken($verified['email'], $redirect);
            header('Location: jldcrm://auth?token=' . urlencode($exchangeToken));
            exit;
        }

        $result = $this->authService->loginByVerifiedEmail($verified['email']);
        if (!$result['success']) {
            $this->failGoogleLogin((string)$result['message'], $redirect, false);
            return;
        }

        $target = $this->resolvePostLoginRedirect($redirect, (string)($result['user']['role'] ?? ''));
        header('Location: ' . $target);
        exit;
    }

    public function googleAppExchange(): void
    {
        $google = new GoogleAuthService();
        $token = trim((string)($_GET['token'] ?? ''));
        $payload = $google->consumeAppExchangeToken($token);
        if (!$payload) {
            $this->failGoogleLogin('Google sign-in link expired. Please tap Continue with Google again.', '/crm', false);
            return;
        }

        $result = $this->authService->loginByVerifiedEmail($payload['email']);
        if (!$result['success']) {
            $this->failGoogleLogin((string)$result['message'], $payload['redirect'], false);
            return;
        }

        header('Location: ' . $payload['redirect']);
        exit;
    }

    private function resolvePostLoginRedirect(string $requested, string $role): string
    {
        if ($requested !== '' && $requested !== '/' && str_starts_with($requested, '/')) {
            return $requested;
        }
        return match ($role) {
            'admin' => '/dashboard',
            'accounts' => '/admin/outstanding',
            'dispatch' => '/dispatch',
            'operator' => '/vehicles',
            'crm', 'sales', 'marketing', 'technical' => '/crm',
            default => '/orders',
        };
    }

    private function failGoogleLogin(string $message, string $redirect, bool $isApp): void
    {
        if ($isApp) {
            header('Location: jldcrm://auth?error=' . urlencode($message));
            exit;
        }
        $_SESSION['google_login_error'] = $message;
        $qs = $redirect !== '' ? ('?redirect=' . urlencode($redirect)) : '';
        header('Location: /login' . $qs);
        exit;
    }
}




