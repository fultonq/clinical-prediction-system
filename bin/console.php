#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Contracts\ConfigInterface;
use App\Contracts\DatabaseConnectionInterface;
use App\Contracts\InferenceEngineInterface;
use App\Contracts\PipelineOrchestratorInterface;
use App\Database\PostgresClinicalSeeder;
use App\Contracts\ExternalDataRepositoryInterface;
use App\Domain\DTO\PredictionRequestDTO;
use App\External\ExternalDataSyncService;
use App\Foundation\Application;
use App\Foundation\ReleasePackager;
use App\Service\ClinicalPredictionService;
use App\Service\ExternalBenchmarkService;

/** @var Application $app */
$app = require dirname(__DIR__) . '/bootstrap/app.php';

$container = $app->container();

$command = $argv[1] ?? 'help';

try {
    switch ($command) {
        case 'db:ping':
            /** @var DatabaseConnectionInterface $db */
            $db = $app->container()->get(DatabaseConnectionInterface::class);
            $ok = $db->ping();
            fwrite($ok ? STDOUT : STDERR, $ok ? "PostgreSQL connection OK\n" : "PostgreSQL connection FAILED\n");
            exit($ok ? 0 : 1);

        case 'config:check':
            /** @var ConfigInterface $config */
            $config = $app->container()->get(ConfigInterface::class);
            fwrite(STDOUT, json_encode($config->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
            exit(0);

        case 'ml:health':
            /** @var InferenceEngineInterface $engine */
            $engine = $container->get(InferenceEngineInterface::class);
            $healthy = $engine->isHealthy();
            fwrite($healthy ? STDOUT : STDERR, $healthy ? "ML Engine HEALTHY\n" : "ML Engine DEGRADED\n");
            exit($healthy ? 0 : 1);

        case 'ml:generate':
            $rows = isset($argv[2]) ? (int) $argv[2] : 29000;
            /** @var PipelineOrchestratorInterface $orchestrator */
            $orchestrator = $container->get(PipelineOrchestratorInterface::class);
            $result = $orchestrator->generateSyntheticData($rows);
            fwrite(STDOUT, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
            exit(0);

        case 'ml:train':
            /** @var PipelineOrchestratorInterface $orchestrator */
            $orchestrator = $container->get(PipelineOrchestratorInterface::class);
            $result = $orchestrator->trainEnsembleModels();
            fwrite(STDOUT, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
            exit(0);

        case 'ml:predict-sample':
            /** @var InferenceEngineInterface $engine */
            $engine = $app->container()->get(InferenceEngineInterface::class);
            $prediction = $engine->predictReadmission([
                'patient_id'                 => 'PAT-TEST-001',
                'age'                        => 71,
                'gender'                     => 'F',
                'length_of_stay_days'        => 7,
                'prior_admissions_count'     => 2,
                'emergency_visits_count'     => 1,
                'charlson_comorbidity_index' => 4.0,
                'primary_icd10'              => 'I50.9',
                'discharge_disposition'      => 'HOME_HEALTH',
            ]);
            fwrite(STDOUT, json_encode($prediction, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "
");
            exit(0);

        case 'db:migrate':
            /** @var DatabaseConnectionInterface $db */
            $db = $container->get(DatabaseConnectionInterface::class);
            $schemaFile = dirname(__DIR__) . '/ml/schema.sql';
            if (!is_file($schemaFile)) {
                fwrite(STDERR, "Schema file missing: {$schemaFile}\n");
                exit(1);
            }
            $sql = (string) file_get_contents($schemaFile);
            $db->pdo()->exec($sql);
            fwrite(STDOUT, "3NF PostgreSQL schema applied successfully.\n");
            exit(0);

        case 'db:seed':
            /** @var ConfigInterface $config */
            $config = $container->get(ConfigInterface::class);
            /** @var PostgresClinicalSeeder $seeder */
            $seeder = $container->get(PostgresClinicalSeeder::class);
            $summary = $seeder->seedFromDirectory((string) $config->get('ml.data_dir'));
            fwrite(STDOUT, json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
            exit(0);

        case 'predict:e2e':
            /** @var \App\Service\ClinicalPredictionService $service */
            $service = $app->container()->get(\App\Service\ClinicalPredictionService::class);
            $dto = \App\Domain\DTO\PredictionRequestDTO::fromArray([
                'patient_id'                 => 'PAT-E2E-1001',
                'age'                        => 74,
                'gender'                     => 'M',
                'length_of_stay_days'        => 8,
                'admission_type'             => 'EMERGENCY',
                'discharge_disposition'      => 'HOME_HEALTH',
                'prior_admissions_count'     => 2,
                'emergency_visits_count'     => 1,
                'charlson_comorbidity_index' => 5.5,
                'icd10_codes'                => ['I50.9', 'N18.3', 'E11.9'],
            ]);
            $response = $service->evaluateAndPersist($dto);
            fwrite(STDOUT, json_encode($response->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
            exit(0);

            fwrite(STDOUT, json_encode($prediction, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
            exit(0);

        case 'predict:batch':
            $jsonPath = $argv[2] ?? '';
            if ($jsonPath === '' || !is_file($jsonPath)) {
                fwrite(STDERR, "Usage: php bin/console.php predict:batch <path/to/records.json>\n");
                exit(1);
            }
            /** @var list<array<string, mixed>> $items */
            $items = json_decode((string) file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR);
            $dtos = array_map(static fn (array $r): PredictionRequestDTO => PredictionRequestDTO::fromArray($r), $items);
            /** @var ClinicalPredictionService $service */
            $service = $container->get(ClinicalPredictionService::class);
            $summary = $service->evaluateBatchAndPersist($dtos);
            fwrite(STDOUT, json_encode($summary->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
            exit(0);

        case 'app:archive':
            $outPath = $argv[2] ?? null;
            $packager = new ReleasePackager(dirname(__DIR__));
            $archiveInfo = $packager->createZipArchive($outPath);
            fwrite(STDOUT, json_encode($archiveInfo, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
            exit(0);

        case 'external:sync':
            /** @var ExternalDataSyncService $syncService */
            $syncService = $container->get(ExternalDataSyncService::class);
            $source = $argv[2] ?? 'all';
            try {
                $results = $syncService->sync($source);
            } catch (\InvalidArgumentException $e) {
                fwrite(STDERR, $e->getMessage() . PHP_EOL);
                exit(2);
            }
            $anyFailed = false;
            foreach ($results as $result) {
                $label = $result->success ? 'OK    ' : 'FAILED';
                fwrite($result->success ? STDOUT : STDERR, sprintf(
                    "[%s] %-6s dataset %s: %s (%d rows)\n",
                    $label,
                    $result->source,
                    $result->datasetId,
                    $result->message ?? '',
                    $result->rowCount
                ));
                $anyFailed = $anyFailed || !$result->success;
            }
            exit($anyFailed ? 1 : 0);

        case 'external:status':
            /** @var ExternalBenchmarkService $benchmarks */
            $benchmarks = $container->get(ExternalBenchmarkService::class);
            $status = $benchmarks->getStatus();
            if ($status['sources'] === []) {
                fwrite(STDOUT, "No external data has been synced yet. Run: php bin/console.php external:sync\n");
                exit(1);
            }
            $anyStale = false;
            foreach ($status['sources'] as $row) {
                $anyStale = $anyStale || $row['stale'];
                fwrite(STDOUT, sprintf(
                    "%-7s last attempt: %-7s | last success: %s (%s days ago) | source updated: %s | %s\n",
                    $row['source'],
                    $row['status'],
                    $row['last_success_at'] ?? 'never',
                    $row['age_days'] ?? 'n/a',
                    $row['source_modified'] ?? 'unknown',
                    $row['stale'] ? 'STALE' : 'fresh'
                ));
            }
            exit($anyStale ? 1 : 0);

        default:
            fwrite(STDOUT, <<<TEXT
                        DHHS Clinical Prediction System CLI:
                        php bin/console.php config:check
                        php bin/console.php db:ping
                        php bin/console.php db:migrate
                        php bin/console.php db:seed
                        php bin/console.php ml:health
                        php bin/console.php ml:generate [rows=29000]
                        php bin/console.php ml:train
                        php bin/console.php ml:predict-sample
                        php bin/console.php predict:batch <records.json>
                        php bin/console.php app:archive [output.zip]
                        php bin/console.php external:sync [hrrp|places|all]
                        php bin/console.php external:status

                        TEXT);
                                exit(0);
                        }
            } catch (MlEngineException $e) {
                fwrite(STDERR, "ML Engine Error: {$e->getMessage()}\n");
            if ($e->stderr !== '') {
                fwrite(STDERR, "Python STDERR:\n{$e->stderr}\n");
            }
            exit($e->exitCode ?: 1);
}