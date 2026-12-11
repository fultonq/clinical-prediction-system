<?php

declare(strict_types=1);

namespace App\Http;

use App\Contracts\ResponseInterface;

final readonly class JsonResponse implements ResponseInterface
{
    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     */
    public function __construct(
        private array $payload,
        private int $status = 200,
        private array $headers = []
    ) {}

    public function statusCode(): int
    {
        return $this->status;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            header('Content-Type: application/json; charset=utf-8');
            foreach ($this->headers as $name => $value) {
                header("{$name}: {$value}");
            }
        }

        echo json_encode($this->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
