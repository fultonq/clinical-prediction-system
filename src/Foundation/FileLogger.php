<?php
// src/Foundation/FileLogger.php
declare(strict_types=1);

namespace App\Foundation;

use App\Contracts\LoggerInterface;

final readonly class FileLogger implements LoggerInterface
{
    public function __construct(
        private string $logFilePath
    ) {
        $dir = dirname($this->logFilePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
    }

    public function info(string $message, array $context = []): void
    {
        $this->write('INFO', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->write('WARNING', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('ERROR', $message, $context);
    }

    /** @param array<string, mixed> $context */
    private function write(string $level, string $message, array $context): void
    {
        $entry = json_encode([
                'timestamp' => gmdate('c'),
                'level'     => $level,
                'message'   => $message,
                'context'   => $context,
            ], JSON_UNESCAPED_SLASHES) . PHP_EOL;

        file_put_contents($this->logFilePath, $entry, FILE_APPEND | LOCK_EX);
    }
}
