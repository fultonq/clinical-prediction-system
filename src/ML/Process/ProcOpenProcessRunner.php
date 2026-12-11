<?php

declare(strict_types=1);

namespace App\ML\Process;

use App\ML\Exception\MlEngineException;

final class ProcOpenProcessRunner implements ProcessRunnerInterface
{
    public function run(
        array $command,
        string $workingDirectory,
        string $stdinData = '',
        int $timeoutSeconds = 60,
        array $envOverrides = []
    ): ProcessExecutionResult {
        if ($command === []) {
            throw new MlEngineException('Cannot execute an empty command array.');
        }

        $descriptors = [
            0 => ['pipe', 'r'], // STDIN
            1 => ['pipe', 'w'], // STDOUT
            2 => ['pipe', 'w'], // STDERR
        ];

        $baseEnv = [
            'PATH'                 => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
            'LANG'                 => 'C.UTF-8',
            'LC_ALL'               => 'C.UTF-8',
            'PYTHONUNBUFFERED'     => '1',
            'PYTHONWARNINGS'       => 'ignore',
            'OMP_NUM_THREADS'      => '4',
            'OPENBLAS_NUM_THREADS' => '4',
            'MKL_NUM_THREADS'      => '4',
        ];

        // Windows child processes need these to initialise Winsock/asyncio (WinError 10106 otherwise).
        if (PHP_OS_FAMILY === 'Windows') {
            foreach (['SystemRoot', 'SYSTEMROOT', 'windir', 'TEMP', 'TMP', 'COMSPEC', 'PATHEXT'] as $key) {
                $value = getenv($key);
                if ($value !== false && $value !== '') {
                    $baseEnv[$key] = $value;
                }
            }
        }

        $env = array_merge($baseEnv, $envOverrides);
        $startTime = microtime(true);

        $process = @proc_open($command, $descriptors, $pipes, $workingDirectory, $env);

        if (!is_resource($process)) {
            throw new MlEngineException(
                sprintf('Failed to spawn subprocess [%s].', $command[0])
            );
        }

        stream_set_blocking($pipes[0], false);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdinLength = strlen($stdinData);
        $stdinOffset = 0;

        if ($stdinLength === 0) {
            fclose($pipes[0]);
            unset($pipes[0]);
        }

        $stdout = '';
        $stderr = '';

        while (isset($pipes[0]) || isset($pipes[1]) || isset($pipes[2])) {
            $elapsed = microtime(true) - $startTime;
            if ($elapsed > $timeoutSeconds) {
                $this->terminateProcess($process, $pipes);
                throw new MlEngineException(
                    sprintf('Subprocess exceeded timeout of %d seconds.', $timeoutSeconds),
                    124,
                    $stderr,
                    $elapsed * 1000
                );
            }

            $read   = [];
            $write  = [];
            $except = null;

            if (isset($pipes[1])) {
                $read[] = $pipes[1];
            }
            if (isset($pipes[2])) {
                $read[] = $pipes[2];
            }
            if (isset($pipes[0])) {
                $write[] = $pipes[0];
            }

            $remainingUs = (int) max(10_000, min(200_000, ($timeoutSeconds - $elapsed) * 1_000_000));
            $ready = @stream_select($read, $write, $except, 0, $remainingUs);

            if ($ready === false) {
                $this->terminateProcess($process, $pipes);
                throw new MlEngineException(
                    'stream_select() interrupted while communicating with subprocess.',
                    1,
                    $stderr,
                    (microtime(true) - $startTime) * 1000
                );
            }

            // Stream STDIN chunks without blocking
            if (isset($pipes[0]) && in_array($pipes[0], $write, true)) {
                $written = fwrite($pipes[0], substr($stdinData, $stdinOffset, 65536));
                if ($written === false) {
                    fclose($pipes[0]);
                    unset($pipes[0]);
                } else {
                    $stdinOffset += $written;
                    if ($stdinOffset >= $stdinLength) {
                        fclose($pipes[0]);
                        unset($pipes[0]);
                    }
                }
            }

            // Drain STDOUT
            if (isset($pipes[1]) && in_array($pipes[1], $read, true)) {
                $chunk = fread($pipes[1], 65536);
                if ($chunk === '' || $chunk === false) {
                    if (feof($pipes[1])) {
                        fclose($pipes[1]);
                        unset($pipes[1]);
                    }
                } else {
                    $stdout .= $chunk;
                }
            }

            // Drain STDERR
            if (isset($pipes[2]) && in_array($pipes[2], $read, true)) {
                $chunk = fread($pipes[2], 65536);
                if ($chunk === '' || $chunk === false) {
                    if (feof($pipes[2])) {
                        fclose($pipes[2]);
                        unset($pipes[2]);
                    }
                } else {
                    $stderr .= $chunk;
                }
            }
        }

        $exitCode = proc_close($process);
        $durationMs = (microtime(true) - $startTime) * 1000;

        return new ProcessExecutionResult($exitCode, $stdout, $stderr, $durationMs);
    }

    /**
     * @param resource               $process
     * @param array<int, resource>   $pipes
     */
    private function terminateProcess($process, array &$pipes): void
    {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        $pipes = [];
        @proc_terminate($process, 9);
        @proc_close($process);
    }
}
