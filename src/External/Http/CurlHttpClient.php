<?php

declare(strict_types=1);

namespace App\External\Http;

use App\Contracts\HttpClientInterface;
use App\External\ExternalDataException;
use JsonException;

/**
 * Minimal cURL JSON client restricted to an HTTPS host allowlist.
 * TLS verification is always on, and redirects are never followed because a redirect
 * could leave the allowlist.
 */
final readonly class CurlHttpClient implements HttpClientInterface
{
    /** @param list<string> $allowedHosts */
    public function __construct(
        private array $allowedHosts,
        private int $timeoutSeconds = 60
    ) {}

    public function getJson(string $url, array $query = [], ?array $jsonBody = null): array
    {
        $this->assertAllowed($url);

        if ($query !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new ExternalDataException('Failed to initialise cURL.');
        }

        $headers = ['Accept: application/json'];
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            // Deliberately generic: no application, project or environment identifiers leave this host.
            CURLOPT_USERAGENT      => 'open-data-client/1.0',
        ];

        if ($jsonBody !== null) {
            try {
                $options[CURLOPT_POSTFIELDS] = json_encode($jsonBody, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new ExternalDataException('Failed to encode request body: ' . $e->getMessage(), 0, $e);
            }
            $options[CURLOPT_POST] = true;
            $headers[] = 'Content-Type: application/json';
        }

        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        $host = $this->hostOf($url);
        if ($body === false) {
            throw new ExternalDataException("Network error contacting {$host}: {$error}");
        }
        if ($status < 200 || $status >= 300) {
            throw new ExternalDataException("{$host} returned HTTP {$status}.");
        }

        try {
            $decoded = json_decode((string) $body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ExternalDataException("Malformed JSON from {$host}: " . $e->getMessage(), 0, $e);
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function assertAllowed(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme !== 'https') {
            throw new ExternalDataException('Only HTTPS sources are permitted.');
        }
        if (!in_array($host, array_map('strtolower', $this->allowedHosts), true)) {
            throw new ExternalDataException("Host '{$host}' is not on the external data allowlist.");
        }
    }

    private function hostOf(string $url): string
    {
        return (string) (parse_url($url, PHP_URL_HOST) ?: 'remote host');
    }
}
