<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\ConfigInterface;
use App\Contracts\LoggerInterface;
use App\Contracts\ResponseInterface;
use App\Http\JsonResponse;
use App\Http\Request;

final readonly class ApiSecurityMiddleware
{
    public function __construct(
        private ConfigInterface $config,
        private LoggerInterface $logger
    ) {}

    /**
     * Validates incoming API requests before router dispatch.
     * Returns a short-circuit ResponseInterface on rejection, or null to continue.
     */
    public function handle(Request $request, string $requestId): ?ResponseInterface
    {
        if (!headers_sent()) {
            header("X-Request-Id: {$requestId}");
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        }

        // Enforce JSON Content-Type on mutating API calls
        if ($request->isApiRequest() && in_array($request->method, ['POST', 'PUT', 'PATCH'], true)) {
            $contentType = strtolower($request->headers['content-type'] ?? '');
            if (!str_contains($contentType, 'application/json')) {
                return new JsonResponse([
                    'status'     => 'unsupported_media_type',
                    'message'    => 'API write endpoints require Content-Type: application/json.',
                    'request_id' => $requestId,
                ], 415);
            }
        }

        // Require API key for state-mutating endpoints when API_AUTH_KEY is configured
        $configuredKey = trim((string) $this->config->get('app.api_key', ''));
        if ($configuredKey !== '' && $request->isApiRequest() && $request->method !== 'GET') {
            $providedKey = $this->extractToken($request);
            $cookie = $request->cookies[AdminAccessGuard::COOKIE] ?? '';
            $cookieOk = $cookie !== '' && hash_equals(AdminAccessGuard::sessionToken($configuredKey), $cookie);

            if (!$cookieOk && ($providedKey === '' || !hash_equals($configuredKey, $providedKey))) {
                $this->logger->warning('Unauthorized API mutation attempt blocked.', [
                    'request_id' => $requestId,
                    'path'       => $request->path,
                    'method'     => $request->method,
                ]);

                return new JsonResponse([
                    'status'     => 'unauthorized',
                    'message'    => 'Missing or invalid X-API-Key / Bearer token.',
                    'request_id' => $requestId,
                ], 401);
            }
        }

        return null;
    }

    private function extractToken(Request $request): string
    {
        $apiKeyHeader = trim($request->headers['x-api-key'] ?? '');
        if ($apiKeyHeader !== '') {
            return $apiKeyHeader;
        }

        $authHeader = trim($request->headers['authorization'] ?? '');
        if (stripos($authHeader, 'Bearer ') === 0) {
            return trim(substr($authHeader, 7));
        }

        return '';
    }
}
