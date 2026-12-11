<?php

declare(strict_types=1);

namespace App\ML\Engine;

use App\Contracts\InferenceEngineInterface;
use App\Contracts\LoggerInterface;
use App\ML\Exception\MlEngineException;
use App\ML\Process\ProcessRunnerInterface;
use JsonException;

final readonly class PythonCliInferenceEngine implements InferenceEngineInterface
{
    private string $bridgeScriptPath;

    public function __construct(
        private ProcessRunnerInterface $runner,
        private LoggerInterface $logger,
        private string $pythonBinary,
        private string $mlDirectory,
        private string $dataDirectory,
        private int $timeoutSeconds = 60
    ) {
        $this->bridgeScriptPath = rtrim($this->mlDirectory, '/') . '/cli_bridge.py';
    }

    public function predictReadmission(array $features): array
    {
        $response = $this->invokeBridge('predict', ['record' => $features]);

        /** @var array<string, mixed> $prediction */
        $prediction = $response['prediction'] ?? [];
        if ($prediction === []) {
            throw new MlEngineException('Python inference bridge returned an empty prediction payload.');
        }

        return $prediction;
    }

    public function predictBatch(array $batchFeatures): array
    {
        if ($batchFeatures === []) {
            return [];
        }

        $response = $this->invokeBridge('predict_batch', ['records' => array_values($batchFeatures)]);

        /** @var list<array<string, mixed>> $predictions */
        $predictions = $response['predictions'] ?? [];
        return $predictions;
    }

    public function isHealthy(): bool
    {
        if (!is_executable($this->pythonBinary) || !is_file($this->bridgeScriptPath)) {
            return false;
        }

        try {
            $response = $this->invokeBridge('health', [], 10);
            return ($response['status'] ?? '') === 'ok';
        } catch (MlEngineException) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function invokeBridge(string $action, array $payload, ?int $overrideTimeout = null): array
    {
        $this->assertEnvironmentReady();

        try {
            $stdinJson = $payload !== []
                ? json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
                : '';
        } catch (JsonException $e) {
            throw new MlEngineException('Failed to encode inference payload to JSON: ' . $e->getMessage(), 1, '', 0.0, $e);
        }

        $command = [
            $this->pythonBinary,
            $this->bridgeScriptPath,
            '--action',
            $action,
            '--data-dir',
            $this->dataDirectory,
        ];

        $result = $this->runner->run(
            command: $command,
            workingDirectory: $this->mlDirectory,
            stdinData: $stdinJson,
            timeoutSeconds: $overrideTimeout ?? $this->timeoutSeconds
        );

        if ($result->exitCode !== 0) {
            $this->logger->error("ML inference action [{$action}] failed.", [
                'exit_code'   => $result->exitCode,
                'duration_ms' => round($result->durationMs, 2),
                'stderr'      => $result->stderr,
            ]);

            throw new MlEngineException(
                "Python inference action [{$action}] exited with code {$result->exitCode}.",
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
                'Malformed JSON received from Python bridge STDOUT: ' . $e->getMessage(),
                1,
                $result->stderr,
                $result->durationMs,
                $e
            );
        }

        if (($decoded['status'] ?? '') !== 'ok') {
            $errMsg = (string) ($decoded['message'] ?? 'Unknown Python inference error');
            throw new MlEngineException($errMsg, 1, $result->stderr, $result->durationMs);
        }

        $this->logger->info("ML inference action [{$action}] completed.", [
            'duration_ms' => round($result->durationMs, 2),
        ]);

        return $decoded;
    }

    private function assertEnvironmentReady(): void
    {
        if (!is_executable($this->pythonBinary)) {
            throw new MlEngineException("Configured Python binary is not executable: {$this->pythonBinary}");
        }
        if (!is_file($this->bridgeScriptPath)) {
            throw new MlEngineException("Python CLI bridge script not found: {$this->bridgeScriptPath}");
        }
    }
}
