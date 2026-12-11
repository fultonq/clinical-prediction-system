<?php

declare(strict_types=1);

namespace App\External\Importer;

use App\Contracts\ExternalDataImporterInterface;
use App\Contracts\ExternalDataRepositoryInterface;
use App\Contracts\HttpClientInterface;
use App\External\ExternalDataException;
use App\External\SyncResult;
use DateTimeImmutable;
use Throwable;

/**
 * Imports a curated set of CDC PLACES county-level prevalence measures (crude prevalence, adults).
 */
final readonly class CdcPlacesImporter implements ExternalDataImporterInterface
{
    private const COLUMNS = 'year,measureid,short_question_text,locationid,stateabbr,locationname,data_value,low_confidence_limit,high_confidence_limit,totalpop18plus';

    /** @param array{dataset_id: string, base_url: string, page_size: int, measures: list<string>} $config */
    public function __construct(
        private HttpClientInterface $http,
        private ExternalDataRepositoryInterface $repository,
        private array $config
    ) {}

    public function key(): string
    {
        return 'places';
    }

    public function sync(): SyncResult
    {
        $datasetId = $this->config['dataset_id'];
        $title = null;
        $modified = null;

        try {
            $meta = $this->http->getJson("{$this->config['base_url']}/api/views/{$datasetId}.json");
            $title = isset($meta['name']) ? (string) $meta['name'] : null;
            if (isset($meta['rowsUpdatedAt']) && is_numeric($meta['rowsUpdatedAt'])) {
                $modified = (new DateTimeImmutable('@' . (int) $meta['rowsUpdatedAt']))->format('c');
            }

            $rawRows = $this->fetchAll($datasetId);
            if ($rawRows === []) {
                throw new ExternalDataException('Source returned no rows; existing data left unchanged.');
            }

            $rows = self::selectLatestYearPerMeasure($rawRows);
            $stored = $this->repository->replacePlacesCounties($rows);

            return new SyncResult($this->key(), $datasetId, $title, $modified, $stored, true, "Imported {$stored} county rows for " . count($this->config['measures']) . ' measures.');
        } catch (Throwable $e) {
            return new SyncResult($this->key(), $datasetId, $title, $modified, 0, false, $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>|null
     */
    public static function parseRow(array $raw): ?array
    {
        $measure = strtoupper(trim((string) ($raw['measureid'] ?? '')));
        $location = trim((string) ($raw['locationid'] ?? ''));
        $state = strtoupper(trim((string) ($raw['stateabbr'] ?? '')));
        $year = (int) ($raw['year'] ?? 0);

        if ($measure === '' || $location === '' || strlen($state) !== 2 || $year < 2000) {
            return null;
        }

        $pop = trim((string) ($raw['totalpop18plus'] ?? ''));

        return [
            'measure_id'       => $measure,
            'measure_label'    => mb_substr(trim((string) ($raw['short_question_text'] ?? $measure)), 0, 120),
            'data_year'        => $year,
            'location_id'      => $location,
            'state_abbr'       => $state,
            'county_name'      => mb_substr(trim((string) ($raw['locationname'] ?? '')), 0, 120),
            'value_pct'        => CmsHrrpImporter::toFloat($raw['data_value'] ?? null),
            'low_ci_pct'       => CmsHrrpImporter::toFloat($raw['low_confidence_limit'] ?? null),
            'high_ci_pct'      => CmsHrrpImporter::toFloat($raw['high_confidence_limit'] ?? null),
            'adult_population' => preg_match('/^\d+$/', $pop) === 1 ? (int) $pop : null,
        ];
    }

    /**
     * Keeps only each measure's most recent survey year so years are never double-counted.
     *
     * @param list<array<string, mixed>> $rawRows
     * @return list<array<string, mixed>>
     */
    public static function selectLatestYearPerMeasure(array $rawRows): array
    {
        $parsed = [];
        $latest = [];
        foreach ($rawRows as $raw) {
            $row = self::parseRow($raw);
            if ($row === null) {
                continue;
            }
            $parsed[] = $row;
            $latest[$row['measure_id']] = max($latest[$row['measure_id']] ?? 0, $row['data_year']);
        }

        $unique = [];
        foreach ($parsed as $row) {
            if ($row['data_year'] === $latest[$row['measure_id']]) {
                $unique[$row['measure_id'] . '|' . $row['data_year'] . '|' . $row['location_id']] = $row;
            }
        }

        return array_values($unique);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchAll(string $datasetId): array
    {
        $pageSize = max(100, min(50000, $this->config['page_size']));
        $measureList = implode(',', array_map(
            static fn (string $m): string => "'" . preg_replace('/[^A-Z0-9_]/', '', strtoupper($m)) . "'",
            $this->config['measures']
        ));
        $where = "datavaluetypeid='CrdPrv' AND measureid in ({$measureList})";

        $rows = [];
        $offset = 0;
        do {
            $page = $this->http->getJson("{$this->config['base_url']}/resource/{$datasetId}.json", [
                '$select' => self::COLUMNS,
                '$where'  => $where,
                '$order'  => 'year,measureid,locationid',
                '$limit'  => $pageSize,
                '$offset' => $offset,
            ]);

            foreach ($page as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            $offset += $pageSize;
        } while (count($page) === $pageSize);

        return $rows;
    }
}
