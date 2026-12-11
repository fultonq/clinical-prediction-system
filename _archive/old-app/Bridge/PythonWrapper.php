<?php

declare(strict_types=1);

namespace App\Bridge;

final class PythonWrapper
{
    public function __construct(
        private readonly string $pythonBinary,
        private readonly string $scriptPath,
        private readonly string $workingDir,
        private readonly int $timeoutSeconds = 60
    ) {
        if (!is_executable($this->pythonBinary)) {
            throw new PythonExecutionException("Python binary not executable: {$this->pythonBinary}");
        }
        if (!is_file($this->scriptPath)) {
            throw new PythonExecutionException("Python bridge script missing: {$this->scriptPath}");
        }
    }

    /**
     * Executes src/ml_bridge.py with structured CLI arguments and optional JSON STDIN.
     *
     * @param list<string>         $cliArgs
     * @param array<string, mixed> $stdinPayload
     * @return array<string, mixed>
     */
    public function execute(array $cliArgs, array $stdinPayload = []): array
    {
        // Array syntax invokes execve() directly without shell interpolation
        $command = array_merge([$this->pythonBinary, $this->scriptPath], $cliArgs);

        $descriptors = [
            0 => ['pipe', 'r'], // STDIN
            1 => ['pipe', 'w'], // STDOUT
            2 => ['pipe', 'w'], // STDERR
        ];

        $env = [
            'PATH'            => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
            'PYTHONUNBUFFERED'=> '1',
            'OMP_NUM_THREADS' => '4', // Controls XGBoost/LightGBM thread contention
        ];

        $process = proc_open($command, $descriptors, $pipes, $this->workingDir, $env);

        if (!is_resource($process)) {
            throw new PythonExecutionException('Failed to spawn Python child process.');
        }

        // Write JSON payload to STDIN and close input pipe
        if ($stdinPayload !== []) {
            $encodedInput = json_encode($stdinPayload, JSON_THROW_ON_ERROR);
            fwrite($pipes[0], $encodedInput);
        }
        fclose($pipes[0]);

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $startTime = microtime(true);

        while (true) {
            $status = proc_get_status($process);

            $stdout .= stream_get_contents($pipes[1]) ?: '';
            $stderr .= stream_get_contents($pipes[2]) ?: '';

            if (!$status['running']) {
                break;
            }

            if ((microtime(true) - $startTime) > $this->timeoutSeconds) {
                proc_terminate($process, 9);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);
                throw new PythonExecutionException(
                    "Python ML execution exceeded timeout of {$this->timeoutSeconds}s.",
                    124,
                    $stderr
                );
            }

            usleep(10_000); // 10ms poll interval
        }

        // Drain any remaining buffer bytes after exit
        $stdout .= stream_get_contents($pipes[1]) ?: '';
        $stderr .= stream_get_contents($pipes[2]) ?: '';

        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            throw new PythonExecutionException(
                "Python bridge exited with non-zero code ({$exitCode}).",
                $exitCode,
                $stderr
            );
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        return $decoded;
    }

    /**
     * @param array<string, mixed> $clinicalFeatures
     * @return array<string, mixed>
     */
    public function predictReadmission(array $clinicalFeatures): array
    {
        return $this->execute(['--action', 'predict'], $clinicalFeatures);
    }

    /**
     * @return array<string, mixed>
     */
    public function runDataSynthesis(int $rows = 29000): array
    {
        return $this->execute(['--action', 'generate', '--rows', (string) $rows]);
    }

    /**
     * @return array<string, mixed>
     */
    public function trainEnsembleModels(): array
    {
        return $this->execute(['--action', 'train']);
    }
}