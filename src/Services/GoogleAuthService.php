<?php

namespace App\Services;

use App\Core\Database;

class GoogleAuthService
{
    private const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
    private const USERINFO_ENDPOINT = 'https://openidconnect.googleapis.com/v1/userinfo';
    private const STATE_TTL_SECONDS = 600;
    private const EXCHANGE_TTL_SECONDS = 90;

    private Database $db;
    private bool $schemaEnsured = false;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? new Database();
    }

    public function isConfigured(): bool
    {
        return $this->clientId() !== '' && $this->clientSecret() !== '';
    }

    public function clientId(): string
    {
        return trim((string)($_ENV['GOOGLE_CLIENT_ID'] ?? getenv('GOOGLE_CLIENT_ID') ?: ''));
    }

    public function clientSecret(): string
    {
        return trim((string)($_ENV['GOOGLE_CLIENT_SECRET'] ?? getenv('GOOGLE_CLIENT_SECRET') ?: ''));
    }

    /** @return list<string> */
    public function allowedDomains(): array
    {
        $raw = trim((string)($_ENV['GOOGLE_ALLOWED_DOMAINS'] ?? getenv('GOOGLE_ALLOWED_DOMAINS') ?: 'jldminerals.com'));
        if ($raw === '' || $raw === '*') {
            return [];
        }
        $domains = [];
        foreach (explode(',', $raw) as $part) {
            $d = strtolower(trim($part));
            if ($d !== '') {
                $domains[] = ltrim($d, '@');
            }
        }
        return array_values(array_unique($domains));
    }

    public function redirectUri(): string
    {
        $explicit = trim((string)($_ENV['GOOGLE_REDIRECT_URI'] ?? getenv('GOOGLE_REDIRECT_URI') ?: ''));
        if ($explicit !== '') {
            return $explicit;
        }
        $appUrl = rtrim(trim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: '')), '/');
        if ($appUrl !== '' && preg_match('#^https?://#i', $appUrl)) {
            return $appUrl . '/auth/google/callback';
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $host = $_SERVER['HTTP_HOST'] ?? 'oms.jldminerals.com';
        return ($https ? 'https://' : 'http://') . $host . '/auth/google/callback';
    }

    public function sanitizeRedirect(?string $redirect, string $fallback = '/crm'): string
    {
        $r = trim((string)$redirect);
        if ($r === '' || $r[0] !== '/' || str_starts_with($r, '//') || str_contains($r, "\r") || str_contains($r, "\n")) {
            return $fallback;
        }
        return $r;
    }

    public function buildAuthorizationUrl(string $redirect = '/crm', bool $isMobileApp = false): string
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Google Sign-In is not configured on this server yet.');
        }

        $safeRedirect = $this->sanitizeRedirect($redirect, '/crm');
        $state = bin2hex(random_bytes(24));

        if ($isMobileApp) {
            $this->storeHandshake($state, 'state', [
                'redirect' => $safeRedirect,
                'app' => true,
            ], self::STATE_TTL_SECONDS);
        } else {
            $_SESSION['google_oauth_state'] = $state;
            $_SESSION['google_oauth_redirect'] = $safeRedirect;
            $_SESSION['google_oauth_created'] = time();
        }

        $params = [
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
            'access_type' => 'online',
        ];

        $domains = $this->allowedDomains();
        if (count($domains) === 1) {
            $params['hd'] = $domains[0];
        }

        return self::AUTH_ENDPOINT . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Validates state, exchanges authorization code, verifies Google email & domain.
     *
     * @return array{email:string,name:string,redirect:string,app:bool}
     */
    public function verifyCallback(string $code, string $state): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Google Sign-In is not configured on this server.');
        }
        if ($code === '' || $state === '') {
            throw new \RuntimeException('Missing Google sign-in response parameters.');
        }

        $meta = $this->consumeState($state);
        if ($meta === null) {
            throw new \RuntimeException('Sign-in session expired or invalid. Please try again.');
        }

        $tokenResponse = $this->httpPostForm(self::TOKEN_ENDPOINT, [
            'code' => $code,
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        $accessToken = (string)($tokenResponse['access_token'] ?? '');
        $idToken = (string)($tokenResponse['id_token'] ?? '');
        if ($accessToken === '' || $idToken === '') {
            $err = (string)($tokenResponse['error_description'] ?? $tokenResponse['error'] ?? 'Could not exchange Google authorization code.');
            throw new \RuntimeException($err);
        }

        // Verify id_token audience matches our client ID
        $claims = $this->decodeJwtPayload($idToken);
        if (!$claims || ($claims['aud'] ?? '') !== $this->clientId()) {
            throw new \RuntimeException('Google token audience mismatch.');
        }
        $issuer = (string)($claims['iss'] ?? '');
        if (!in_array($issuer, ['https://accounts.google.com', 'accounts.google.com'], true)) {
            throw new \RuntimeException('Unexpected Google token issuer.');
        }

        // Fetch authoritative userinfo from Google using the verified access token
        $profile = $this->httpGetJson(self::USERINFO_ENDPOINT, $accessToken);
        $email = strtolower(trim((string)($profile['email'] ?? $claims['email'] ?? '')));
        $verified = (bool)($profile['email_verified'] ?? $claims['email_verified'] ?? false);
        $name = trim((string)($profile['name'] ?? $claims['name'] ?? ''));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Google did not return a valid email address.');
        }
        if (!$verified) {
            throw new \RuntimeException('Your Google email address is not verified.');
        }

        $domains = $this->allowedDomains();
        if (!empty($domains)) {
            $at = strrpos($email, '@');
            $emailDomain = $at !== false ? substr($email, $at + 1) : '';
            if (!in_array($emailDomain, $domains, true)) {
                $allowedList = implode(', ', array_map(fn($d) => '@' . $d, $domains));
                throw new \RuntimeException("Please sign in with your company Google account ({$allowedList}).");
            }
        }

        return [
            'email' => $email,
            'name' => $name,
            'redirect' => $this->sanitizeRedirect((string)($meta['redirect'] ?? '/crm'), '/crm'),
            'app' => !empty($meta['app']),
        ];
    }

    /**
     * Issues a 90-second single-use token for handing off Google login from Chrome Custom Tabs back into Android WebView.
     */
    public function createAppExchangeToken(string $email, string $redirect = '/crm'): string
    {
        $raw = bin2hex(random_bytes(32));
        $this->storeHandshake($raw, 'exchange', [
            'email' => strtolower(trim($email)),
            'redirect' => $this->sanitizeRedirect($redirect, '/crm'),
        ], self::EXCHANGE_TTL_SECONDS);
        return $raw;
    }

    /**
     * Consumes and deletes a single-use Android app exchange token.
     *
     * @return array{email:string,redirect:string}|null
     */
    public function consumeAppExchangeToken(string $rawToken): ?array
    {
        if ($rawToken === '' || strlen($rawToken) < 32) {
            return null;
        }
        $payload = $this->consumeHandshake($rawToken, 'exchange');
        if (!$payload || empty($payload['email'])) {
            return null;
        }
        return [
            'email' => (string)$payload['email'],
            'redirect' => $this->sanitizeRedirect((string)($payload['redirect'] ?? '/crm'), '/crm'),
        ];
    }

    /** @return array{redirect:string,app:bool}|null */
    private function consumeState(string $state): ?array
    {
        $sessionState = (string)($_SESSION['google_oauth_state'] ?? '');
        $sessionCreated = (int)($_SESSION['google_oauth_created'] ?? 0);
        if ($sessionState !== '' && hash_equals($sessionState, $state)) {
            $redirect = (string)($_SESSION['google_oauth_redirect'] ?? '/crm');
            unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_redirect'], $_SESSION['google_oauth_created']);
            if ($sessionCreated > 0 && (time() - $sessionCreated) <= self::STATE_TTL_SECONDS) {
                return ['redirect' => $redirect, 'app' => false];
            }
            return null;
        }

        $payload = $this->consumeHandshake($state, 'state');
        if ($payload !== null) {
            return [
                'redirect' => (string)($payload['redirect'] ?? '/crm'),
                'app' => !empty($payload['app']),
            ];
        }
        return null;
    }

    private function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }
        $this->db->execute(
            'CREATE TABLE IF NOT EXISTS google_oauth_handshakes (
                token_hash CHAR(64) NOT NULL PRIMARY KEY,
                purpose VARCHAR(20) NOT NULL,
                payload_json TEXT NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_google_oauth_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $this->schemaEnsured = true;
    }

    private function storeHandshake(string $rawToken, string $purpose, array $payload, int $ttlSeconds): void
    {
        $this->ensureSchema();
        $nowUtc = gmdate('Y-m-d H:i:s');
        $this->db->execute('DELETE FROM google_oauth_handshakes WHERE expires_at < ?', [$nowUtc]);
        $hash = hash('sha256', $rawToken);
        $expires = gmdate('Y-m-d H:i:s', time() + $ttlSeconds);
        $this->db->execute(
            'INSERT INTO google_oauth_handshakes (token_hash, purpose, payload_json, expires_at)
             VALUES (?, ?, ?, ?)',
            [$hash, $purpose, json_encode($payload, JSON_UNESCAPED_SLASHES), $expires]
        );
    }

    private function consumeHandshake(string $rawToken, string $purpose): ?array
    {
        $this->ensureSchema();
        $hash = hash('sha256', $rawToken);
        $row = $this->db->fetch(
            'SELECT payload_json, expires_at FROM google_oauth_handshakes WHERE token_hash = ? AND purpose = ?',
            [$hash, $purpose]
        );
        if (!$row) {
            return null;
        }
        $this->db->execute('DELETE FROM google_oauth_handshakes WHERE token_hash = ?', [$hash]);
        if (strtotime((string)$row['expires_at'] . ' UTC') < time()) {
            return null;
        }
        $decoded = json_decode((string)$row['payload_json'], true);
        return is_array($decoded) ? $decoded : null;
    }

    private function decodeJwtPayload(string $jwt): ?array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }
        $b64 = strtr($parts[1], '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $json = base64_decode($b64, true);
        if ($json === false) {
            return null;
        }
        $data = json_decode($json, true);
        return is_array($data) ? $data : null;
    }

    private function httpPostForm(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new \RuntimeException('Could not reach Google authentication service: ' . $err);
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    private function httpGetJson(string $url, string $bearerToken): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $bearerToken,
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new \RuntimeException('Could not verify Google profile: ' . $err);
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }
}
