<?php
// src/ML/Process/ProcessExecutionResult.php
declare(strict_types=1);

namespace App\ML\Process;

final readonly class ProcessExecutionResult
{
    public function __construct(
        public int $exitCode,
        public string $stdout,
        public string $stderr,
        public float $durationMs
    ) {}
}
