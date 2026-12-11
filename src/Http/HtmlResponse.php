<?php
// src/Http/HtmlResponse.php
declare(strict_types=1);

namespace App\Http;

use App\Contracts\ResponseInterface;

final readonly class HtmlResponse implements ResponseInterface
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private string $html,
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
            header('Content-Type: text/html; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            foreach ($this->headers as $name => $value) {
                header("{$name}: {$value}");
            }
        }

        echo $this->html;
    }
}
