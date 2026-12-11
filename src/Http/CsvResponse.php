<?php
// src/Http/CsvResponse.php
declare(strict_types=1);

namespace App\Http;

use App\Contracts\ResponseInterface;

final readonly class CsvResponse implements ResponseInterface
{
    /**
     * @param list<string>               $headers
     * @param list<list<scalar|null>>    $rows
     */
    public function __construct(
        private string $filename,
        private array $headers,
        private array $rows,
        private int $status = 200
    ) {}

    public function statusCode(): int
    {
        return $this->status;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            header('Content-Type: text/csv; charset=utf-8');
            header(sprintf('Content-Disposition: attachment; filename="%s"', basename($this->filename)));
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }

        $stream = fopen('php://output', 'w');
        if ($stream === false) {
            return;
        }

        fputcsv($stream, $this->headers, ",", "\"", "\\");
        foreach ($this->rows as $row) {
            fputcsv($stream, array_map(static fn (mixed $v): string => (string) ($v ?? ''), $row), ",", "\"", "\\");
        }
        fclose($stream);
    }
}
