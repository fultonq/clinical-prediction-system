<?php

declare(strict_types=1);

namespace App\Repository;

use App\Contracts\DatabaseConnectionInterface;
use App\Contracts\ExternalDataRepositoryInterface;

final readonly class PostgresExternalDataRepository implements ExternalDataRepositoryInterface
{
    private const CHUNK_SIZE = 500;

    public function __construct(
        private DatabaseConnectionInterface $db
    ) {}

    public function replaceHrrpMeasures(array $rows): int
    {
        return $this->replaceTable('external_hrrp_measures', [
            'facility_id', 'facility_name', 'state', 'measure_name', 'period_start', 'period_end',
            'number_of_discharges', 'number_of_readmissions', 'excess_readmission_ratio',
            'predicted_readmission_rate', 'expected_readmission_rate', 'footnote',
        ], $rows);
    }

    public function replacePlacesCounties(array $rows): int
    {
        return $this->replaceTable('external_places_county', [
            'measure_id', 'measure_label', 'data_year', 'location_id', 'state_abbr', 'county_name',
            'value_pct', 'low_ci_pct', 'high_ci_pct', 'adult_population',
        ], $rows);
    }

    public function logSync(array $entry): void
    {
        $this->db->execute(
            <<<'SQL'
            INSERT INTO external_data_sync_log
                (source, dataset_id, dataset_title, source_modified, row_count, status, message)
            VALUES (:source, :dataset_id, :title, :modified, :row_count, :status, :message)
            SQL,
            [
                ':source'    => $entry['source'],
                ':dataset_id' => $entry['dataset_id'],
                ':title'     => $entry['dataset_title'],
                ':modified'  => $entry['source_modified'],
                ':row_count' => $entry['row_count'],
                ':status'    => $entry['status'],
                ':message'   => $entry['message'] !== null ? mb_substr($entry['message'], 0, 2000) : null,
            ]
        );
    }

    public function getLatestSyncStatus(): array
    {
        return $this->db->fetchAll(
            <<<'SQL'
            SELECT DISTINCT ON (l.source)
                l.source,
                l.dataset_id,
                l.dataset_title,
                l.source_modified,
                l.fetched_at,
                l.row_count,
                l.status,
                l.message,
                (SELECT MAX(s.fetched_at) FROM external_data_sync_log s
                  WHERE s.source = l.source AND s.status = 'success') AS last_success_at
            FROM external_data_sync_log l
            ORDER BY l.source, l.fetched_at DESC, l.sync_id DESC
            SQL
        );
    }

    public function getHrrpNationalBenchmarks(): array
    {
        // Rates are weighted by discharges. Averaging hospital rates directly would over-weight small hospitals.
        return $this->db->fetchAll(
            <<<'SQL'
            SELECT
                measure_name,
                period_start,
                period_end,
                COUNT(*) FILTER (WHERE number_of_discharges IS NOT NULL) AS hospitals_reporting,
                COALESCE(SUM(number_of_discharges), 0) AS total_discharges,
                ROUND(
                    SUM(number_of_readmissions)::numeric * 100
                    / NULLIF(SUM(number_of_discharges) FILTER (WHERE number_of_readmissions IS NOT NULL), 0), 2
                ) AS observed_rate_pct,
                ROUND(
                    SUM(predicted_readmission_rate * number_of_discharges)
                    / NULLIF(SUM(number_of_discharges) FILTER (WHERE predicted_readmission_rate IS NOT NULL), 0), 2
                ) AS predicted_rate_pct,
                ROUND(
                    SUM(expected_readmission_rate * number_of_discharges)
                    / NULLIF(SUM(number_of_discharges) FILTER (WHERE expected_readmission_rate IS NOT NULL), 0), 2
                ) AS expected_rate_pct,
                ROUND(
                    COUNT(*) FILTER (WHERE excess_readmission_ratio > 1)::numeric * 100
                    / NULLIF(COUNT(*) FILTER (WHERE excess_readmission_ratio IS NOT NULL), 0), 1
                ) AS pct_hospitals_above_expected
            FROM external_hrrp_measures
            WHERE period_end = (SELECT MAX(period_end) FROM external_hrrp_measures)
            GROUP BY measure_name, period_start, period_end
            ORDER BY measure_name
            SQL
        );
    }

    public function getPlacesPrevalence(?string $stateAbbr = null): array
    {
        $state = $stateAbbr !== null ? strtoupper(substr(trim($stateAbbr), 0, 2)) : null;

        // County prevalence is weighted by adult population; a plain mean of counties would over-weight rural areas.
        return $this->db->fetchAll(
            <<<'SQL'
            SELECT
                measure_id,
                MAX(measure_label) AS measure_label,
                MAX(data_year) AS data_year,
                COUNT(*) AS counties,
                ROUND(
                    SUM(value_pct * adult_population) FILTER (WHERE value_pct IS NOT NULL AND adult_population > 0)
                    / NULLIF(SUM(adult_population) FILTER (WHERE value_pct IS NOT NULL AND adult_population > 0), 0), 2
                ) AS national_pct,
                ROUND(
                    SUM(value_pct * adult_population) FILTER (WHERE state_abbr = CAST(:state_num AS CHAR(2)) AND value_pct IS NOT NULL AND adult_population > 0)
                    / NULLIF(SUM(adult_population) FILTER (WHERE state_abbr = CAST(:state_den AS CHAR(2)) AND value_pct IS NOT NULL AND adult_population > 0), 0), 2
                ) AS state_pct
            FROM external_places_county
            GROUP BY measure_id
            ORDER BY measure_id
            SQL,
            [':state_num' => $state, ':state_den' => $state]
        );
    }

    public function getPlacesStates(): array
    {
        $rows = $this->db->fetchAll('SELECT DISTINCT state_abbr FROM external_places_county ORDER BY state_abbr');

        return array_map(static fn (array $r): string => trim((string) $r['state_abbr']), $rows);
    }

    /**
     * Replaces a table's contents inside one transaction so a failed load never leaves it half-replaced.
     *
     * @param list<string> $columns
     * @param list<array<string, mixed>> $rows
     */
    private function replaceTable(string $table, array $columns, array $rows): int
    {
        return (int) $this->db->transactional(function (DatabaseConnectionInterface $conn) use ($table, $columns, $rows): int {
            $conn->execute("DELETE FROM {$table}");

            $columnList = implode(', ', $columns);
            $rowPlaceholder = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
            $inserted = 0;

            foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
                $params = [];
                foreach ($chunk as $row) {
                    foreach ($columns as $column) {
                        $params[] = $row[$column] ?? null;
                    }
                }
                $placeholders = implode(', ', array_fill(0, count($chunk), $rowPlaceholder));
                $inserted += $conn->execute("INSERT INTO {$table} ({$columnList}) VALUES {$placeholders}", $params);
            }

            return $inserted;
        });
    }
}
