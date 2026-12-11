<?php

declare(strict_types=1);

namespace Tests\Unit;

require_once __DIR__ . '/AssertsTrait.php';
require_once __DIR__ . '/FakeExternalSupport.php';

use App\Config\ConfigRepository;
use App\Contracts\DatabaseConnectionInterface;
use App\Http\Middleware\AdminAccessGuard;
use App\Http\Request;
use App\Service\SystemAlertService;
use DateTimeImmutable;
use PDO;

/** Fake database: ping() result and canned fetchOne rows; everything else is unused here. */
final class FakeAlertDb implements DatabaseConnectionInterface
{
    /** @param array<string, mixed>|null $row */
    public function __construct(private bool $up, private ?array $row = null) {}
    public function pdo(): PDO { throw new \LogicException('not used'); }
    public function fetchAll(string $sql, array $params = []): array { return []; }
    public function fetchOne(string $sql, array $params = []): ?array { return $this->row; }
    public function execute(string $sql, array $params = []): int { return 0; }
    public function lastInsertId(?string $sequenceName = null): string { return '0'; }
    public function transactional(callable $callback): mixed { return $callback(); }
    public function ping(): bool { return $this->up; }
}

final class AlertAndAdminTest
{
    use AssertsTrait;

    /** @param array<string, mixed> $app */
    private function service(bool $dbUp, array $app = [], ?array $row = null): SystemAlertService
    {
        $dir = sys_get_temp_dir() . '/dhhs_alert_test_' . bin2hex(random_bytes(4));
        mkdir($dir);
        $config = new ConfigRepository([
            'app'      => $app + ['env' => 'local', 'api_key' => '', 'debug' => false, 'log_path' => $dir . '/app.log'],
            'ml'       => ['python_bin' => PHP_BINARY, 'data_dir' => $dir],   // no bundle in the temp dir
            'external' => ['stale_after_days' => 120],
        ]);

        return new SystemAlertService(new FakeAlertDb($dbUp, $row), $config, new FakeExternalRepository());
    }

    /** @return list<string> */
    private function ids(array $payload): array
    {
        return array_map(static fn (array $a): string => $a['id'], $payload['alerts']);
    }

    public function testDatabaseOutageIsCriticalAndOverallOutage(): void
    {
        $out = $this->service(false)->collect(false, new DateTimeImmutable('2026-12-10'));

        $this->assertTrue(in_array('db-down', $this->ids($out), true), 'Expected db-down alert.');
        $this->assertSame('critical', $out['alerts'][0]['severity']);   // most severe first
        $this->assertSame('outage', $out['summary']['overall']);
    }

    public function testMissingModelBundleRaisesCritical(): void
    {
        $out = $this->service(true, [], ['total' => 0, 'last_24h' => 0, 'high_24h' => 0])->collect(false);

        $this->assertTrue(in_array('model-missing', $this->ids($out), true), 'Expected model-missing alert.');
        $this->assertTrue(in_array('no-predictions', $this->ids($out), true), 'Expected no-predictions info alert.');
    }

    public function testHighRiskActivityIsReportedWithCounts(): void
    {
        $out = $this->service(true, [], ['total' => 50, 'last_24h' => 10, 'high_24h' => 3])->collect(false);
        $titles = array_column($out['alerts'], 'title');

        $this->assertTrue(in_array('3 high/critical-risk encounters in the last 24 hours', $titles, true), 'Expected high-risk count in title.');
    }

    public function testSecurityPostureAlertsAreHiddenFromPublicFeed(): void
    {
        $svc = $this->service(true, ['debug' => true], ['total' => 1, 'last_24h' => 0, 'high_24h' => 0]);

        $public = $this->ids($svc->collect(false));
        $admin  = $this->ids($svc->collect(true));

        $this->assertTrue(!in_array('security-no-api-key', $public, true), 'Public feed must not reveal that the API key is unset.');
        $this->assertTrue(!in_array('security-debug-on', $public, true), 'Public feed must not reveal debug mode.');
        $this->assertTrue(in_array('security-no-api-key', $admin, true), 'Admin feed should include the API key notice.');
        $this->assertTrue(in_array('security-debug-on', $admin, true), 'Admin feed should include the debug notice.');
    }

    public function testProductionWithoutApiKeyIsCritical(): void
    {
        $out = $this->service(true, ['env' => 'production'], ['total' => 1, 'last_24h' => 0, 'high_24h' => 0])->collect(true);
        $sec = array_values(array_filter($out['alerts'], static fn (array $a): bool => $a['id'] === 'security-no-api-key'));

        $this->assertSame('critical', $sec[0]['severity'] ?? null);
    }

    // ---- Admin access matrix (GET included) -------------------------------------------------

    private function guard(string $env, string $key): AdminAccessGuard
    {
        return new AdminAccessGuard(new ConfigRepository(['app' => ['env' => $env, 'api_key' => $key]]));
    }

    private function req(string $method = 'GET', string $ip = '127.0.0.1', array $headers = [], array $cookies = []): Request
    {
        return new Request($method, '/api/admin/overview', [], [], $headers, [], $ip, $cookies);
    }

    public function testAdminAllowedOnLoopbackInLocalWithoutKey(): void
    {
        $this->assertSame(AdminAccessGuard::ALLOWED, $this->guard('local', '')->decide($this->req()));
    }

    public function testAdminDisabledFromRemoteHostEvenInLocal(): void
    {
        $this->assertSame(AdminAccessGuard::DISABLED, $this->guard('local', '')->decide($this->req('GET', '10.0.0.5')));
    }

    public function testAdminDisabledInProductionWithoutKey(): void
    {
        $this->assertSame(AdminAccessGuard::DISABLED, $this->guard('production', '')->decide($this->req()));
    }

    public function testAdminRequiresKeyForGetWhenConfigured(): void
    {
        $guard = $this->guard('production', 's3cret-key');

        $this->assertSame(AdminAccessGuard::UNAUTHENTICATED, $guard->decide($this->req('GET')));
        $this->assertSame(AdminAccessGuard::UNAUTHENTICATED, $guard->decide($this->req('GET', '127.0.0.1', ['x-api-key' => 'wrong'])));
        $this->assertSame(AdminAccessGuard::ALLOWED, $guard->decide($this->req('GET', '1.2.3.4', ['x-api-key' => 's3cret-key'])));
        $this->assertSame(AdminAccessGuard::ALLOWED, $guard->decide($this->req('GET', '1.2.3.4', ['authorization' => 'Bearer s3cret-key'])));
    }

    public function testAdminSessionCookieIsDerivedNotRawKey(): void
    {
        $guard = $this->guard('production', 's3cret-key');
        $token = AdminAccessGuard::sessionToken('s3cret-key');

        $this->assertTrue($token !== 's3cret-key', 'Cookie value must not be the raw key.');
        $this->assertSame(AdminAccessGuard::ALLOWED, $guard->decide($this->req('GET', '1.2.3.4', [], [AdminAccessGuard::COOKIE => $token])));
        $this->assertSame(AdminAccessGuard::UNAUTHENTICATED, $guard->decide($this->req('GET', '1.2.3.4', [], [AdminAccessGuard::COOKIE => 's3cret-key'])));
        $this->assertTrue(str_contains($guard->sessionCookie(false), 'HttpOnly; SameSite=Strict'), 'Cookie must be HttpOnly + SameSite=Strict.');
    }
}
