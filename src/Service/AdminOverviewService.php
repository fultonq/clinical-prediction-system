<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\ConfigInterface;
use App\Contracts\DatabaseConnectionInterface;
use App\Contracts\ExternalDataRepositoryInterface;
use DateTimeImmutable;
use Throwable;

/** Read-only operational snapshot for the admin console. Never returns secrets. */
final readonly class AdminOverviewService
{
    /** Fixed allow-list; table names are never taken from user input. */
    private const TABLES = [
        'patients', 'icd10_catalog', 'admissions', 'admission_diagnoses', 'prediction_audit_logs',
        'external_hrrp_measures', 'external_places_county', 'external_data_sync_log',
    ];

    public function __construct(
        private DatabaseConnectionInterface $db,
        private ConfigInterface $config,
        private ExternalDataRepositoryInterface $external
    ) {}

    /** @return array<string, mixed> */
    public function overview(?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now');

        return [
            'generated_at' => $now->format(DATE_ATOM),
            'system'       => $this->system(),
            'services'     => $this->services(),
            'tables'       => $this->tableCounts(),
            'model'        => $this->model($now),
            'lineage'      => $this->lineage(),
            'external'     => $this->externalSources($now),
            'config'       => $this->redactedConfig(),
        ];
    }

    /**
     * @return array{entries: list<array<string, mixed>>, total_scanned: int, truncated: bool}
     */
    public function logs(string $level = '', int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $level = strtoupper(trim($level));
        $all = SystemAlertService::tailLog((string) $this->config->get('app.log_path', ''), 524288);

        $entries = [];
        foreach (array_reverse($all) as $entry) {
            if ($level !== '' && ($entry['level'] ?? '') !== $level) {
                continue;
            }
            $entries[] = [
                'timestamp'  => (string) ($entry['timestamp'] ?? ''),
                'level'      => (string) ($entry['level'] ?? ''),
                'message'    => mb_substr((string) ($entry['message'] ?? ''), 0, 500),
                'request_id' => (string) ($entry['context']['request_id'] ?? ''),
                'status'     => $entry['context']['status'] ?? null,
                'path'       => (string) ($entry['context']['path'] ?? ''),
                'method'     => (string) ($entry['context']['method'] ?? ''),
                'error_code' => (string) ($entry['context']['error_code'] ?? ''),
            ];
            if (count($entries) >= $limit) {
                break;
            }
        }

        return ['entries' => $entries, 'total_scanned' => count($all), 'truncated' => count($entries) >= $limit];
    }

    /** @return array<string, mixed> */
    private function system(): array
    {
        return [
            'application' => (string) $this->config->get('app.name', ''),
            'environment' => (string) $this->config->get('app.env', ''),
            'php_version' => PHP_VERSION,
            'php_sapi'    => PHP_SAPI,
            'os'          => PHP_OS_FAMILY,
            'timezone'    => date_default_timezone_get(),
            'memory_mb'   => round(memory_get_usage(true) / 1048576, 1),
        ];
    }

    /** @return array<string, mixed> */
    private function services(): array
    {
        $started = microtime(true);
        try {
            $dbUp = $this->db->ping();
        } catch (Throwable) {
            $dbUp = false;
        }
        $latency = round((microtime(true) - $started) * 1000, 1);

        $python = (string) $this->config->get('ml.python_bin', '');
        $dataDir = rtrim((string) $this->config->get('ml.data_dir', ''), '/\\');

        return [
            'database'      => ['up' => $dbUp, 'latency_ms' => $latency, 'driver' => 'PostgreSQL (PDO pgsql)'],
            'ml_runtime'    => ['up' => $python !== '' && is_executable($python), 'driver' => (string) $this->config->get('ml.driver', 'cli')],
            'model_bundle'  => ['up' => is_file($dataDir . '/clinical_ensemble_bundle.joblib')],
            'eval_report'   => ['up' => is_file($dataDir . '/model_evaluation.json')],
            'log_writable'  => ['up' => is_writable(dirname((string) $this->config->get('app.log_path', '')))],
        ];
    }

    /** @return list<array{table: string, rows: ?int}> */
    private function tableCounts(): array
    {
        $out = [];
        foreach (self::TABLES as $table) {
            try {
                $row = $this->db->fetchOne("SELECT COUNT(*) AS n FROM {$table}");
                $out[] = ['table' => $table, 'rows' => (int) ($row['n'] ?? 0)];
            } catch (Throwable) {
                $out[] = ['table' => $table, 'rows' => null];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function model(DateTimeImmutable $now): array
    {
        $dataDir = rtrim((string) $this->config->get('ml.data_dir', ''), '/\\');
        $bundle = $dataDir . '/clinical_ensemble_bundle.joblib';
        $report = $dataDir . '/model_evaluation.json';

        $info = [
            'bundle_present' => is_file($bundle),
            'bundle_size_mb' => is_file($bundle) ? round((int) filesize($bundle) / 1048576, 2) : null,
            'trained_at'     => is_file($bundle) ? (new DateTimeImmutable('@' . (int) filemtime($bundle)))->format(DATE_ATOM) : null,
            'age_days'       => is_file($bundle) ? (int) floor(($now->getTimestamp() - (int) filemtime($bundle)) / 86400) : null,
        ];

        $decoded = is_file($report) ? json_decode((string) file_get_contents($report), true) : null;
        if (is_array($decoded)) {
            $ens = $decoded['validation_metrics']['ensemble'] ?? [];
            $info += [
                'version'        => $decoded['model_version'] ?? null,
                'dataset'        => $decoded['dataset_summary'] ?? null,
                'weights'        => $decoded['ensemble_weights'] ?? null,
                'cv'             => $decoded['cross_validation_3fold'] ?? null,
                'ensemble'       => [
                    'roc_auc'     => $ens['roc_auc'] ?? null,
                    'pr_auc'      => $ens['pr_auc'] ?? null,
                    'brier_score' => $ens['brier_score'] ?? null,
                    'recall'      => $ens['recall'] ?? null,
                    'precision'   => $ens['precision'] ?? null,
                ],
            ];
        }

        return $info;
    }

    /**
     * Reproducibility manifest: every data/model artifact with size, modified time and SHA-256, so a reviewer can
     * prove which exact files produced a given set of results.
     *
     * @return list<array<string, mixed>>
     */
    private function lineage(): array
    {
        $dataDir = rtrim((string) $this->config->get('ml.data_dir', ''), '/\\');
        $files = [
            'patients.csv'                   => '3NF extract: patients',
            'admissions.csv'                 => '3NF extract: admissions',
            'admission_diagnoses.csv'        => '3NF extract: diagnoses',
            'clinical_training_cohort.csv'   => 'Denormalized model training cohort',
            'clinical_ensemble_bundle.joblib'=> 'Trained PCA/SVD + ensemble bundle',
            'model_evaluation.json'          => 'Validation metrics report',
        ];

        $out = [];
        foreach ($files as $name => $purpose) {
            $path = $dataDir . '/' . $name;
            $present = is_file($path);
            $out[] = [
                'file'     => $name,
                'purpose'  => $purpose,
                'present'  => $present,
                'size_kb'  => $present ? (int) round((int) filesize($path) / 1024) : null,
                'modified' => $present ? (new DateTimeImmutable('@' . (int) filemtime($path)))->format(DATE_ATOM) : null,
                'sha256'   => $present ? (hash_file('sha256', $path) ?: null) : null,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function externalSources(DateTimeImmutable $now): array
    {
        try {
            $rows = $this->external->getLatestSyncStatus();
        } catch (Throwable) {
            return [];
        }

        $staleDays = (int) $this->config->get('external.stale_after_days', 120);
        $out = [];
        foreach ($rows as $row) {
            $age = null;
            if (($row['last_success_at'] ?? null) !== null) {
                try {
                    $age = (int) $now->diff(new DateTimeImmutable((string) $row['last_success_at']))->days;
                } catch (Throwable) {
                    $age = null;
                }
            }
            $out[] = [
                'source'          => (string) ($row['source'] ?? ''),
                'dataset_title'   => $row['dataset_title'] ?? null,
                'last_status'     => (string) ($row['status'] ?? ''),
                'last_attempt_at' => $row['fetched_at'] ?? null,
                'last_success_at' => $row['last_success_at'] ?? null,
                'age_days'        => $age,
                'stale'           => $age === null || $age > $staleDays,
                'row_count'       => $row['row_count'] ?? null,
                'message'         => mb_substr((string) ($row['message'] ?? ''), 0, 300),
            ];
        }

        return $out;
    }

    /**
     * Allow-listed settings only. Passwords, the API key value and connection strings are never included.
     *
     * @return array<string, array<string, mixed>>
     */
    private function redactedConfig(): array
    {
        return [
            'Application' => [
                'name'                => $this->config->get('app.name'),
                'environment'         => $this->config->get('app.env'),
                'debug'               => (bool) $this->config->get('app.debug', false),
                'timezone'            => $this->config->get('app.timezone'),
                'api_key_configured'  => trim((string) $this->config->get('app.api_key', '')) !== '',
            ],
            'Database' => [
                'host'     => $this->config->get('database.host'),
                'port'     => $this->config->get('database.port'),
                'database' => $this->config->get('database.database'),
                'schema'   => $this->config->get('database.schema'),
                'sslmode'  => $this->config->get('database.sslmode'),
                'password_configured' => trim((string) $this->config->get('database.password', '')) !== '',
            ],
            'Machine learning' => [
                'driver'          => $this->config->get('ml.driver'),
                'timeout_seconds' => $this->config->get('ml.timeout_seconds'),
                'fastapi_url'     => $this->config->get('ml.fastapi_url'),
                'python_binary'   => basename((string) $this->config->get('ml.python_bin', '')),
            ],
            'External reference data' => [
                'enabled'          => (bool) $this->config->get('external.enabled', false),
                'stale_after_days' => $this->config->get('external.stale_after_days'),
                'allowed_hosts'    => implode(', ', (array) $this->config->get('external.allowed_hosts', [])),
            ],
        ];
    }
}
