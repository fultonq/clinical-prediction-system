<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\ConfigInterface;
use App\Contracts\DatabaseConnectionInterface;
use App\Contracts\ExternalDataRepositoryInterface;
use App\Domain\Alert\Alert;
use App\Domain\Enum\AlertSeverity;
use DateTimeImmutable;
use Throwable;

/**
 * Derives system and data notifications from live state (database, ML artifacts, benchmark
 * syncs, audit ledger, application log). Everything here is cheap and side-effect free: it
 * never spawns the Python runtime and never calls the network, so it is safe to poll.
 */
final readonly class SystemAlertService
{
    private const LOG_TAIL_BYTES = 262144;

    public function __construct(
        private DatabaseConnectionInterface $db,
        private ConfigInterface $config,
        private ExternalDataRepositoryInterface $external,
        private ?ReadmissionWindowService $windows = null
    ) {}

    /**
     * @param bool $includeSensitive include security-posture and log-derived alerts (admins only)
     * @return array{summary: array<string, mixed>, alerts: list<array<string, mixed>>, generated_at: string}
     */
    public function collect(bool $includeSensitive = false, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $alerts = [];

        $dbUp = $this->checkDatabase($alerts, $now);
        $this->checkRuntime($alerts, $now);
        $this->checkModel($alerts, $now);

        if ($dbUp) {
            $this->checkExternalData($alerts, $now);
            $this->checkClinicalActivity($alerts, $now);
            $this->checkOutcomeConsistency($alerts, $now);
        }

        if ($includeSensitive) {
            $this->checkSecurity($alerts, $now);
            $this->checkLog($alerts, $now);
        }

        $actionable = array_filter(
            $alerts,
            static fn (Alert $a): bool => $a->severity->rank() >= AlertSeverity::WARNING->rank()
        );
        if ($actionable === []) {
            $alerts[] = new Alert(
                'all-clear',
                AlertSeverity::SUCCESS,
                'system',
                'All monitored systems are operating normally',
                'Database, model artifacts and reference data checks passed.',
                $now->format(DATE_ATOM)
            );
        }

        usort($alerts, static function (Alert $a, Alert $b): int {
            return [$b->severity->rank(), $a->id] <=> [$a->severity->rank(), $b->id];
        });

        return [
            'summary'      => $this->summarize($alerts),
            'alerts'       => array_map(static fn (Alert $a): array => $a->toArray(), $alerts),
            'generated_at' => $now->format(DATE_ATOM),
        ];
    }

    /** @param list<Alert> $alerts */
    private function checkDatabase(array &$alerts, DateTimeImmutable $now): bool
    {
        $up = false;
        try {
            $up = $this->db->ping();
        } catch (Throwable) {
            $up = false;
        }

        if (!$up) {
            $alerts[] = new Alert(
                'db-down',
                AlertSeverity::CRITICAL,
                'system',
                'Clinical database is unreachable',
                'Scoring, analytics and the audit ledger are unavailable until PostgreSQL is back.',
                $now->format(DATE_ATOM),
                'View health endpoint',
                '/api/health'
            );
        }

        return $up;
    }

    /** @param list<Alert> $alerts */
    private function checkRuntime(array &$alerts, DateTimeImmutable $now): void
    {
        $python = (string) $this->config->get('ml.python_bin', '');
        if ($python === '' || !is_executable($python)) {
            $alerts[] = new Alert(
                'ml-runtime-missing',
                AlertSeverity::CRITICAL,
                'system',
                'ML runtime is not available',
                'The configured Python interpreter cannot be executed, so new risk scores cannot be produced.',
                $now->format(DATE_ATOM),
                'Open system status',
                '/admin#overview'
            );
        }
    }

    /** @param list<Alert> $alerts */
    private function checkModel(array &$alerts, DateTimeImmutable $now): void
    {
        $dataDir = rtrim((string) $this->config->get('ml.data_dir', ''), '/\\');
        $bundle  = $dataDir . '/clinical_ensemble_bundle.joblib';
        $report  = $dataDir . '/model_evaluation.json';

        if (!is_file($bundle)) {
            $alerts[] = new Alert(
                'model-missing',
                AlertSeverity::CRITICAL,
                'model',
                'No trained model bundle found',
                'Risk scoring will fail until the ensemble has been trained.',
                $now->format(DATE_ATOM),
                'Open model governance',
                '/admin#models'
            );
        } else {
            $staleDays = (int) $this->config->get('app.alerts.model_stale_days', 90);
            $ageDays   = (int) floor(($now->getTimestamp() - (int) filemtime($bundle)) / 86400);
            if ($staleDays > 0 && $ageDays > $staleDays) {
                $alerts[] = new Alert(
                    'model-stale',
                    AlertSeverity::WARNING,
                    'model',
                    'Model has not been retrained recently',
                    "The deployed ensemble is {$ageDays} days old (review threshold: {$staleDays} days).",
                    $now->format(DATE_ATOM),
                    'Open model governance',
                    '/admin#models'
                );
            }
        }

        if (!is_file($report)) {
            $alerts[] = new Alert(
                'model-report-missing',
                AlertSeverity::WARNING,
                'model',
                'Model evaluation report is missing',
                'Validation metrics cannot be displayed or monitored.',
                $now->format(DATE_ATOM),
                'Open model governance',
                '/admin#models'
            );

            return;
        }

        $decoded = json_decode((string) file_get_contents($report), true);
        $auc = is_array($decoded) ? ($decoded['validation_metrics']['ensemble']['roc_auc'] ?? null) : null;
        $minAuc = (float) $this->config->get('app.alerts.min_roc_auc', 0.70);
        if (is_numeric($auc) && (float) $auc < $minAuc) {
            $alerts[] = new Alert(
                'model-auc-low',
                AlertSeverity::WARNING,
                'model',
                'Model discrimination is below the review threshold',
                sprintf('Validation ROC-AUC is %.3f (threshold %.2f).', (float) $auc, $minAuc),
                $now->format(DATE_ATOM),
                'Open model governance',
                '/admin#models'
            );
        }
    }

    /** @param list<Alert> $alerts */
    private function checkExternalData(array &$alerts, DateTimeImmutable $now): void
    {
        $staleDays = (int) $this->config->get('external.stale_after_days', 120);

        try {
            $rows = $this->external->getLatestSyncStatus();
        } catch (Throwable) {
            return; // reference tables may not exist yet; not worth alerting on
        }

        $labels = ['hrrp' => 'CMS readmission benchmarks (HRRP)', 'places' => 'CDC PLACES community prevalence'];
        foreach ($rows as $row) {
            $source = (string) ($row['source'] ?? 'unknown');
            $label  = $labels[$source] ?? $source;
            $lastOk = $row['last_success_at'] ?? null;
            $failed = ($row['status'] ?? '') !== 'success';
            $ageDays = null;
            if ($lastOk !== null) {
                try {
                    $ageDays = (int) $now->diff(new DateTimeImmutable((string) $lastOk))->days;
                } catch (Throwable) {
                    $ageDays = null;
                }
            }

            if ($lastOk === null) {
                $alerts[] = new Alert(
                    "external-{$source}-never",
                    AlertSeverity::WARNING,
                    'data',
                    "{$label}: never loaded",
                    'The last sync attempt failed and no benchmark data has been stored yet. Run: php bin/console.php external:sync',
                    $now->format(DATE_ATOM),
                    'View sync status',
                    '/admin#data'
                );
            } elseif ($ageDays !== null && $ageDays > $staleDays) {
                $alerts[] = new Alert(
                    "external-{$source}-stale",
                    AlertSeverity::WARNING,
                    'data',
                    "{$label}: data is stale",
                    "Last successful load was {$ageDays} days ago (limit {$staleDays} days).",
                    $now->format(DATE_ATOM),
                    'View sync status',
                    '/admin#data'
                );
            } elseif ($failed) {
                $alerts[] = new Alert(
                    "external-{$source}-failed",
                    AlertSeverity::INFO,
                    'data',
                    "{$label}: latest sync attempt failed",
                    'Existing benchmark data is still being served. Last good load: '
                        . ($ageDays === null ? 'unknown' : "{$ageDays} day(s) ago") . '.',
                    $now->format(DATE_ATOM),
                    'View sync status',
                    '/admin#data'
                );
            }
        }
    }

    /** @param list<Alert> $alerts */
    private function checkClinicalActivity(array &$alerts, DateTimeImmutable $now): void
    {
        try {
            $row = $this->db->fetchOne(
                "SELECT COUNT(*) AS total,
                        COUNT(*) FILTER (WHERE scored_at >= NOW() - INTERVAL '24 hours') AS last_24h,
                        COUNT(*) FILTER (WHERE scored_at >= NOW() - INTERVAL '24 hours'
                                           AND risk_tier IN ('HIGH', 'CRITICAL')) AS high_24h
                 FROM prediction_audit_logs"
            );
        } catch (Throwable) {
            return;
        }

        $total = (int) ($row['total'] ?? 0);
        $last24 = (int) ($row['last_24h'] ?? 0);
        $high24 = (int) ($row['high_24h'] ?? 0);

        if ($total === 0) {
            $alerts[] = new Alert(
                'no-predictions',
                AlertSeverity::INFO,
                'clinical',
                'No encounters have been scored yet',
                'Score an encounter to populate the audit ledger and risk-tier analytics.',
                $now->format(DATE_ATOM),
                'Score an encounter',
                '/#pane-scoring'
            );

            return;
        }

        if ($high24 > 0) {
            $alerts[] = new Alert(
                'high-risk-24h',
                AlertSeverity::WARNING,
                'clinical',
                "{$high24} high/critical-risk encounter" . ($high24 === 1 ? '' : 's') . ' in the last 24 hours',
                "Of {$last24} encounters scored in that period. Review the audit ledger for care-protocol follow-up.",
                $now->format(DATE_ATOM),
                'Open audit ledger',
                '/#pane-history'
            );
        }
    }

    /**
     * Data-quality event: stored 30-day outcomes disagree with what the admission timeline shows.
     *
     * @param list<Alert> $alerts
     */
    private function checkOutcomeConsistency(array &$alerts, DateTimeImmutable $now): void
    {
        if ($this->windows === null) {
            return;
        }

        try {
            $gap = $this->windows->dataQualityGap();
        } catch (Throwable) {
            return;
        }

        $limit = (float) $this->config->get('app.alerts.outcome_gap_pct_points', 10.0);
        if ($gap['compared'] >= 100 && $gap['gap_pct_points'] > $limit) {
            $alerts[] = new Alert(
                'data-outcome-mismatch',
                AlertSeverity::WARNING,
                'data',
                'Recorded 30-day outcomes disagree with the admission timeline',
                sprintf(
                    'Recorded readmission rate is %.1f%% but the admission history shows %.1f%% (gap %.1f points across %s admissions). Model training labels and dashboard KPIs may not reflect real returns.',
                    $gap['recorded_rate_pct'],
                    $gap['timeline_rate_pct'],
                    $gap['gap_pct_points'],
                    number_format($gap['compared'])
                ),
                $now->format(DATE_ATOM),
                'View readmission windows',
                '/#analytics'
            );
        }
    }

    /** @param list<Alert> $alerts */
    private function checkSecurity(array &$alerts, DateTimeImmutable $now): void
    {
        $env   = strtolower((string) $this->config->get('app.env', 'production'));
        $local = $env === 'local';
        $key   = trim((string) $this->config->get('app.api_key', ''));
        $debug = (bool) $this->config->get('app.debug', false);

        if ($key === '') {
            $alerts[] = new Alert(
                'security-no-api-key',
                $local ? AlertSeverity::INFO : AlertSeverity::CRITICAL,
                'security',
                'API authentication key is not configured',
                $local
                    ? 'Write endpoints and the admin console are open on loopback only. Set API_AUTH_KEY before any shared deployment.'
                    : 'Write endpoints are unauthenticated and the admin console is disabled. Set API_AUTH_KEY.',
                $now->format(DATE_ATOM),
                null,
                null,
                true
            );
        }

        if ($debug) {
            $alerts[] = new Alert(
                'security-debug-on',
                $local ? AlertSeverity::INFO : AlertSeverity::CRITICAL,
                'security',
                'Debug mode is enabled',
                'Error responses include file paths and internal messages. Disable APP_DEBUG outside local development.',
                $now->format(DATE_ATOM),
                null,
                null,
                true
            );
        }
    }

    /** @param list<Alert> $alerts */
    private function checkLog(array &$alerts, DateTimeImmutable $now): void
    {
        $windowHours = max(1, (int) $this->config->get('app.alerts.log_window_hours', 24));
        $since = $now->getTimestamp() - $windowHours * 3600;
        $errors = 0;
        $warnings = 0;

        foreach (self::tailLog((string) $this->config->get('app.log_path', ''), self::LOG_TAIL_BYTES) as $entry) {
            $ts = strtotime((string) ($entry['timestamp'] ?? ''));
            if ($ts === false || $ts < $since) {
                continue;
            }
            $level = (string) ($entry['level'] ?? '');
            if ($level === 'ERROR') {
                $errors++;
            } elseif ($level === 'WARNING') {
                $warnings++;
            }
        }

        if ($errors > 0) {
            $alerts[] = new Alert(
                'log-errors',
                AlertSeverity::WARNING,
                'system',
                "{$errors} server error" . ($errors === 1 ? '' : 's') . " logged in the last {$windowHours}h",
                'Open the system log to review exceptions and their request IDs.',
                $now->format(DATE_ATOM),
                'Open system log',
                '/admin#logs',
                true
            );
        }

        if ($warnings > 0) {
            $alerts[] = new Alert(
                'log-warnings',
                AlertSeverity::INFO,
                'system',
                "{$warnings} warning" . ($warnings === 1 ? '' : 's') . " logged in the last {$windowHours}h",
                'Includes blocked requests and client-side validation failures.',
                $now->format(DATE_ATOM),
                'Open system log',
                '/admin#logs',
                true
            );
        }
    }

    /**
     * Reads at most $maxBytes from the end of a JSON-lines log, newest entries last.
     *
     * @return list<array<string, mixed>>
     */
    public static function tailLog(string $path, int $maxBytes = self::LOG_TAIL_BYTES): array
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return [];
        }

        $size = (int) filesize($path);
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        $offset = max(0, $size - $maxBytes);
        fseek($handle, $offset);
        $chunk = (string) stream_get_contents($handle);
        fclose($handle);

        $lines = preg_split('/\R/', $chunk) ?: [];
        if ($offset > 0) {
            array_shift($lines); // first line is probably cut in half
        }

        $entries = [];
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                $entries[] = $decoded;
            }
        }

        return $entries;
    }

    /**
     * @param list<Alert> $alerts
     * @return array<string, mixed>
     */
    private function summarize(array $alerts): array
    {
        $counts = ['critical' => 0, 'warning' => 0, 'info' => 0, 'success' => 0];
        foreach ($alerts as $alert) {
            $counts[$alert->severity->value]++;
        }

        $overall = $counts['critical'] > 0 ? 'outage' : ($counts['warning'] > 0 ? 'degraded' : 'operational');

        return $counts + [
            'actionable' => $counts['critical'] + $counts['warning'],
            'overall'    => $overall,
        ];
    }
}
