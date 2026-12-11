<?php

declare(strict_types=1);

namespace App\Bridge;

use RuntimeException;

final class PythonExecutionException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $exitCode = 1,
        public readonly string $stderr = '',
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $exitCode, $previous);
    }
}