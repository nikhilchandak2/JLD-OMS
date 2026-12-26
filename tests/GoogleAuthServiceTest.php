<?php

namespace Tests;

use App\Services\CrmWorkspaceIdentity;
use App\Services\GoogleAuthService;
use PHPUnit\Framework\TestCase;

class GoogleAuthServiceTest extends TestCase
{
    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (['GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'GOOGLE_ALLOWED_DOMAINS', 'GOOGLE_REDIRECT_URI'] as $k) {
            $this->savedEnv[$k] = $_ENV[$k] ?? null;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $k => $v) {
            if ($v === null) {
                unset($_ENV[$k]);
                putenv($k);
            } else {
                $_ENV[$k] = $v;
                putenv("$k=$v");
            }
        }
    }

    public function testConfigAndAuthorizationUrlUseJldDomainHint(): void
    {
        $_ENV['GOOGLE_CLIENT_ID'] = 'test-client-id.apps.googleusercontent.com';
        $_ENV['GOOGLE_CLIENT_SECRET'] = 'test-client-secret';
        $_ENV['GOOGLE_ALLOWED_DOMAINS'] = 'jldminerals.com';
        $_ENV['GOOGLE_REDIRECT_URI'] = 'https://oms.jldminerals.com/auth/google/callback';

        $service = new GoogleAuthService();
        $this->assertTrue($service->isConfigured());
        $this->assertSame(['jldminerals.com'], $service->allowedDomains());
        $this->assertSame('https://oms.jldminerals.com/auth/google/callback', $service->redirectUri());

        $url = $service->buildAuthorizationUrl('/crm', false);
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str((string)parse_url($url, PHP_URL_QUERY), $params);
        $this->assertSame('test-client-id.apps.googleusercontent.com', $params['client_id'] ?? null);
        $this->assertSame('https://oms.jldminerals.com/auth/google/callback', $params['redirect_uri'] ?? null);
        $this->assertSame('jldminerals.com', $params['hd'] ?? null);
        $this->assertNotEmpty($params['state'] ?? '');
    }

    public function testSanitizeRedirectBlocksOpenRedirects(): void
    {
        $service = new GoogleAuthService();
        $this->assertSame('/crm', $service->sanitizeRedirect('/crm'));
        $this->assertSame('/orders', $service->sanitizeRedirect('/orders'));
        $this->assertSame('/crm', $service->sanitizeRedirect('https://evil.example/phish'));
        $this->assertSame('/crm', $service->sanitizeRedirect('//evil.example/phish'));
        $this->assertSame('/crm', $service->sanitizeRedirect(''));
    }

    public function testAppExchangeTokenIsSingleUse(): void
    {
        $service = new GoogleAuthService();
        $token = $service->createAppExchangeToken('nikhil.chandak@jldminerals.com', '/crm');
        $this->assertGreaterThanOrEqual(64, strlen($token));

        $first = $service->consumeAppExchangeToken($token);
        $this->assertNotNull($first);
        $this->assertSame('nikhil.chandak@jldminerals.com', $first['email']);
        $this->assertSame('/crm', $first['redirect']);

        // Second attempt must fail (single-use)
        $this->assertNull($service->consumeAppExchangeToken($token));
    }

    public function testCrmIdentityExcludesSystemIntegrationAndMapsRoles(): void
    {
        $identity = new CrmWorkspaceIdentity();
        $this->assertSame('admin', $identity->mapCrmRoleToOms('Administrator'));
        $this->assertSame('crm', $identity->mapCrmRoleToOms('Management'));
        $this->assertSame('sales', $identity->mapCrmRoleToOms('Sales'));
        $this->assertSame('technical', $identity->mapCrmRoleToOms('Technical'));

        $synced = $identity->sync([
            'users' => [
                ['id' => 'oms-99', 'email' => 'system@jldminerals.com', 'name' => 'System Integration', 'role' => 'Administrator', 'active' => true],
            ],
            'settings' => [],
        ]);
        $emails = array_map(fn($u) => strtolower((string)$u['email']), $synced['users']);
        $this->assertNotContains('system@jldminerals.com', $emails);
    }
}
