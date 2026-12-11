<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Request
{
    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers
     * @param array<string, string> $routeParams
     * @param array<string, string> $cookies
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query = [],
        public array $body = [],
        public array $headers = [],
        public array $routeParams = [],
        public string $remoteAddr = '',
        public array $cookies = [],
        public string $requestId = ''
    ) {}

    /**
     * Builds the Request from PHP globals. Throws JsonException on a malformed JSON body;
     * callers must run this inside the application's exception boundary
     * (see Application::handleHttp) so the failure maps to HTTP 400.
     */
    public static function capture(): self
    {
        $meta = self::captureMetadata();

        $body = $_POST;
        $contentType = $meta->headers['content-type'] ?? ($_SERVER['CONTENT_TYPE'] ?? '');
        if (str_contains($contentType, 'application/json')) {
            $rawInput = file_get_contents('php://input');
            if (is_string($rawInput) && trim($rawInput) !== '') {
                $decoded = json_decode($rawInput, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    $body = $decoded;
                }
            }
        }

        return new self($meta->method, $meta->path, $_GET, $body, $meta->headers, [], $meta->remoteAddr, $meta->cookies);
    }

    /**
     * Method, path and headers only; never parses the body, so it cannot throw on bad input.
     * Used for logging and error rendering when capture() itself fails.
     */
    public static function captureMetadata(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $rawUri = $_SERVER['REQUEST_URI'] ?? '/';
        $path   = parse_url($rawUri, PHP_URL_PATH) ?: '/';
        $path   = $path !== '/' ? rtrim($path, '/') : '/';

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headerName = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$headerName] = (string) $value;
            }
        }

        $cookies = [];
        foreach ($_COOKIE as $name => $value) {
            if (is_string($value)) {
                $cookies[(string) $name] = $value;
            }
        }

        return new self($method, $path, $_GET, [], $headers, [], (string) ($_SERVER['REMOTE_ADDR'] ?? ''), $cookies);
    }

    /**
     * @param array<string, string> $params
     */
    public function withRouteParams(array $params): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->query,
            $this->body,
            $this->headers,
            $params,
            $this->remoteAddr,
            $this->cookies,
            $this->requestId
        );
    }

    public function withRequestId(string $requestId): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->query,
            $this->body,
            $this->headers,
            $this->routeParams,
            $this->remoteAddr,
            $this->cookies,
            $requestId
        );
    }

    public function isLoopback(): bool
    {
        return in_array($this->remoteAddr, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true);
    }

    public function isApiRequest(): bool
    {
        return str_starts_with($this->path, '/api/')
            || str_contains($this->headers['accept'] ?? '', 'application/json');
    }
}