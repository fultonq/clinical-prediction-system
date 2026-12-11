<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\LoggerInterface;
use App\ML\Engine\PythonCliInferenceEngine;
use App\ML\Exception\MlEngineException;
use App\ML\Process\ProcessExecutionResult;
use App\ML\Process\ProcessRunnerInterface;
use RuntimeException;

final class PythonCliInferenceEngineTest
{
    public function testParsesValidJsonPredictionFromSubprocess(): void
    {
        $mockRunner = new class implements ProcessRunnerInterface {
            public function run(
                array $command,
                string $workingDirectory,
                string $stdinData = '',
                int $timeoutSeconds = 60,
                array $envOverrides = []
            ): ProcessExecutionResult {
                $json = json_encode([
                    'status' => 'ok',
                    'prediction' => [
                        'patient_id'           => 'PAT-100',
                        'ensemble_probability' => 0.7821,
                        'xgboost_probability'  => 0.8010,
                        'lightgbm_probability' => 0.7740,
                        'catboost_probability' => 0.7700,
                        'top_feature_drivers'  => [['feature' => 'Prior Admissions (3)', 'contribution' => 0.21]],
                    ],
                ], JSON_THROW_ON_ERROR);

                return new ProcessExecutionResult(0, $json, '', 42.5);
            }
        };

        $engine = new PythonCliInferenceEngine(
            runner: $mockRunner,
            logger: new NullLogger(),
            pythonBinary: PHP_BINARY,
            mlDirectory: dirname(__DIR__, 2) . '/ml',
            dataDirectory: dirname(__DIR__, 2) . '/data'
        );

        $pred = $engine->predictReadmission(['patient_id' => 'PAT-100']);
        if (abs(((float) $pred['ensemble_probability']) - 0.7821) > 0.0001) {
            throw new RuntimeException('Engine failed to parse ensemble_probability from mocked Python STDOUT.');
        }
    }

    public function testThrowsMlEngineExceptionOnNonZeroExitCode(): void
    {
        $failingRunner = new class implements ProcessRunnerInterface {
            public function run(
                array $command,
                string $workingDirectory,
                string $stdinData = '',
                int $timeoutSeconds = 60,
                array $envOverrides = []
            ): ProcessExecutionResult {
                return new ProcessExecutionResult(1, '', 'ModuleNotFoundError: No module named xgboost', 12.0);
            }
        };

        $engine = new PythonCliInferenceEngine(
            runner: $failingRunner,
            logger: new NullLogger(),
            pythonBinary: PHP_BINARY,
            mlDirectory: dirname(__DIR__, 2) . '/ml',
            dataDirectory: dirname(__DIR__, 2) . '/data'
        );

        try {
            $engine->predictReadmission(['patient_id' => 'PAT-ERR']);
            throw new RuntimeException('Expected MlEngineException on exit code 1.');
        } catch (MlEngineException $e) {
            if ($e->exitCode !== 1 || !str_contains($e->stderr, 'xgboost')) {
                throw new RuntimeException('MlEngineException did not preserve exitCode or STDERR.');
            }
        }
    }
}

final class NullLogger implements LoggerInterface
{
    public function info(string $message, array $context = []): void {}
    public function warning(string $message, array $context = []): void {}
    public function error(string $message, array $context = []): void {}
}
