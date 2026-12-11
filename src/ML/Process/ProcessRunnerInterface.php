<?php
// src/ML/Process/ProcessRunnerInterface.php
declare(strict_types=1);

namespace App\ML\Process;

interface ProcessRunnerInterface
{
    /**
     * Executes an external binary directly (without shell interpolation),
     * multiplexing STDIN writes and STDOUT/STDERR reads until completion or timeout.
     *
     * @param list<string>          $command
     * @param string                $workingDirectory
     * @param string                $stdinData
     * @param int                   $timeoutSeconds
     * @param array<string, string> $envOverrides
     */
    public function run(
        array $command,
        string $workingDirectory,
        string $stdinData = '',
        int $timeoutSeconds = 60,
        array $envOverrides = []
    ): ProcessExecutionResult;
}
