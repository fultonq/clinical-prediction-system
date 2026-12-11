<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\ConfigInterface;
use App\Http\Request;

/**
 * Access policy for /admin and /api/admin/*. Applies to EVERY method (GET included), because the
 * admin area exposes logs, configuration posture and pipeline control.
 *
 *  - API_AUTH_KEY set   -> key required (X-API-Key / Bearer header, or the session cookie issued by /admin/login)
 *  - key empty + local  -> allowed from loopback addresses only
 *  - key empty + other  -> admin disabled (fail closed)
 */
final readonly class AdminAccessGuard
{
    public const COOKIE = 'dhhs_admin';
    public const ALLOWED = 'allowed';
    public const UNAUTHENTICATED = 'unauthenticated';
    public const DISABLED = 'disabled';

    public function __construct(private ConfigInterface $config) {}

    public function decide(Request $request): string
    {
        $key = trim((string) $this->config->get('app.api_key', ''));

        if ($key === '') {
            $local = strtolower((string) $this->config->get('app.env', 'production')) === 'local';

            return ($local && $request->isLoopback()) ? self::ALLOWED : self::DISABLED;
        }

        $header = trim($request->headers['x-api-key'] ?? '');
        if ($header === '') {
            $auth = trim($request->headers['authorization'] ?? '');
            $header = stripos($auth, 'Bearer ') === 0 ? trim(substr($auth, 7)) : '';
        }
        if ($header !== '' && hash_equals($key, $header)) {
            return self::ALLOWED;
        }

        $cookie = $request->cookies[self::COOKIE] ?? '';
        if ($cookie !== '' && hash_equals(self::sessionToken($key), $cookie)) {
            return self::ALLOWED;
        }

        return self::UNAUTHENTICATED;
    }

    public function usesKey(): bool
    {
        return trim((string) $this->config->get('app.api_key', '')) !== '';
    }

    public function verifyKey(string $candidate): bool
    {
        $key = trim((string) $this->config->get('app.api_key', ''));

        return $key !== '' && $candidate !== '' && hash_equals($key, $candidate);
    }

    /** Derived value stored in the cookie, so the raw key never sits in the browser. */
    public static function sessionToken(string $key): string
    {
        return hash_hmac('sha256', 'dhhs-admin-session', $key);
    }

    public function sessionCookie(bool $secure): string
    {
        $key = trim((string) $this->config->get('app.api_key', ''));

        return sprintf(
            '%s=%s; Path=/; Max-Age=28800; HttpOnly; SameSite=Strict%s',
            self::COOKIE,
            self::sessionToken($key),
            $secure ? '; Secure' : ''
        );
    }

    public function expiredCookie(): string
    {
        return self::COOKIE . '=; Path=/; Max-Age=0; HttpOnly; SameSite=Strict';
    }
}
