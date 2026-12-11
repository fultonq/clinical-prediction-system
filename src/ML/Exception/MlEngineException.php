<?php

declare(strict_types=1);

namespace App\ML\Exception;

use RuntimeException;
use Throwable;

final class MlEngineException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $exitCode = 1,
        public readonly string $stderr = '',
        public readonly float $durationMs = 0.0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $exitCode, $previous);
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return [
            'exit_code'   => $this->exitCode,
            'duration_ms' => round($this->durationMs, 2),
            'stderr'      => mb_substr(trim($this->stderr), 0, 2000),
        ];
    }
}
