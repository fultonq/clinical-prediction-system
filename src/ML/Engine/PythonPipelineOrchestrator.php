<?php

declare(strict_types=1);

namespace App\ML\Engine;

use App\Contracts\LoggerInterface;
use App\Contracts\PipelineOrchestratorInterface;
use App\ML\Exception\MlEngineException;
use App\ML\Process\ProcessRunnerInterface;
use JsonException;

final readonly class PythonPipelineOrchestrator implements PipelineOrchestratorInterface
{
    private string $bridgeScriptPath;

    public function __construct(
        private ProcessRunnerInterface $runner,
        private LoggerInterface $logger,
        private string $pythonBinary,
        private string $mlDirectory,
        private string $dataDirectory,
        private int $trainingTimeoutSeconds = 300
    ) {
        $this->bridgeScriptPath = rtrim($this->mlDirectory, '/') . '/cli_bridge.py';
    }

    public function generateSyntheticData(int $recordCount = 29000): array
    {
        if ($recordCount < 100) {
            throw new MlEngineException('Synthetic dataset record count must be at least 100.');
        }

        return $this->runPipelineAction('generate', [
            '--rows',
            (string) $recordCount,
        ]);
    }

    public function trainEnsembleModels(): array
    {
        return $this->runPipelineAction('train');
    }

    /**
     * @param list<string> $extraArgs
     * @return array<string, mixed>
     */
    private function runPipelineAction(string $action, array $extraArgs = []): array
    {
        if (!is_executable($this->pythonBinary)) {
            throw new MlEngineException("Configured Python binary is not executable: {$this->pythonBinary}");
        }
        if (!is_file($this->bridgeScriptPath)) {
            throw new MlEngineException("Python CLI bridge script not found: {$this->bridgeScriptPath}");
        }

        $command = array_merge([
            $this->pythonBinary,
            $this->bridgeScriptPath,
            '--action',
            $action,
            '--data-dir',
            $this->dataDirectory,
        ], $extraArgs);

        $this->logger->info("Starting ML pipeline stage [{$action}].", ['command' => $command]);

        $result = $this->runner->run(
            command: $command,
            workingDirectory: $this->mlDirectory,
            stdinData: '',
            timeoutSeconds: $this->trainingTimeoutSeconds
        );

        if ($result->exitCode !== 0) {
            $this->logger->error("ML pipeline stage [{$action}] failed.", [
                'exit_code'   => $result->exitCode,
                'duration_ms' => round($result->durationMs, 2),
                'stderr'      => $result->stderr,
            ]);

            throw new MlEngineException(
                "ML pipeline stage [{$action}] failed with exit code {$result->exitCode}.",
                $result->exitCode,
                $result->stderr,
                $result->durationMs
            );
        }

        try {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode(trim($result->stdout), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new MlEngineException(
                "Invalid JSON output from ML pipeline stage [{$action}]: " . $e->getMessage(),
                1,
                $result->stderr,
                $result->durationMs,
                $e
            );
        }

        if (($decoded['status'] ?? '') !== 'ok') {
            throw new MlEngineException(
                (string) ($decoded['message'] ?? "Pipeline stage [{$action}] reported failure."),
                1,
                $result->stderr,
                $result->durationMs
            );
        }

        $this->logger->info("Completed ML pipeline stage [{$action}].", [
            'duration_ms' => round($result->durationMs, 2),
        ]);

        return $decoded;
    }
}
