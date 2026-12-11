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
 * Imports the CMS Hospital Readmissions Reduction Program dataset (hospital-level, six conditions).
 */
final readonly class CmsHrrpImporter implements ExternalDataImporterInterface
{
    /** @param array{dataset_id: string, base_url: string, page_size: int} $config */
    public function __construct(
        private HttpClientInterface $http,
        private ExternalDataRepositoryInterface $repository,
        private array $config
    ) {}

    public function key(): string
    {
        return 'hrrp';
    }

    public function sync(): SyncResult
    {
        $datasetId = $this->config['dataset_id'];
        $title = null;
        $modified = null;

        try {
            $meta = $this->http->getJson("{$this->config['base_url']}/metastore/schemas/dataset/items/{$datasetId}");
            $title = isset($meta['title']) ? (string) $meta['title'] : null;
            $modified = isset($meta['modified']) ? self::toIsoTimestamp((string) $meta['modified']) : null;

            [$rawRows, $expected] = $this->fetchAll($datasetId);
            if (count($rawRows) !== $expected) {
                throw new ExternalDataException(
                    'Incomplete download: received ' . count($rawRows) . " of {$expected} rows; existing data left unchanged."
                );
            }

            $rows = [];
            foreach ($rawRows as $raw) {
                $parsed = self::parseRow($raw);
                if ($parsed !== null) {
                    // Keyed by primary key so duplicate source rows can never abort the replace.
                    $rows[$parsed['facility_id'] . '|' . $parsed['measure_name'] . '|' . $parsed['period_start'] . '|' . $parsed['period_end']] = $parsed;
                }
            }

            $stored = $this->repository->replaceHrrpMeasures(array_values($rows));

            return new SyncResult($this->key(), $datasetId, $title, $modified, $stored, true, "Imported {$stored} of {$expected} source rows.");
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
        $facilityId = trim((string) ($raw['facility_id'] ?? ''));
        $measure = trim((string) ($raw['measure_name'] ?? ''));
        $start = self::toIsoDate((string) ($raw['start_date'] ?? ''));
        $end = self::toIsoDate((string) ($raw['end_date'] ?? ''));
        $state = strtoupper(trim((string) ($raw['state'] ?? '')));

        if ($facilityId === '' || $measure === '' || $start === null || $end === null || strlen($state) !== 2) {
            return null;
        }

        $footnote = trim((string) ($raw['footnote'] ?? ''));

        return [
            'facility_id'                => $facilityId,
            'facility_name'              => mb_substr(trim((string) ($raw['facility_name'] ?? '')), 0, 200),
            'state'                      => $state,
            'measure_name'               => $measure,
            'period_start'               => $start,
            'period_end'                 => $end,
            'number_of_discharges'       => self::toInt($raw['number_of_discharges'] ?? null),
            'number_of_readmissions'     => self::toInt($raw['number_of_readmissions'] ?? null),
            'excess_readmission_ratio'   => self::toFloat($raw['excess_readmission_ratio'] ?? null),
            'predicted_readmission_rate' => self::toFloat($raw['predicted_readmission_rate'] ?? null),
            'expected_readmission_rate'  => self::toFloat($raw['expected_readmission_rate'] ?? null),
            'footnote'                   => $footnote === '' ? null : mb_substr($footnote, 0, 64),
        ];
    }

    /** "N/A", "Too Few to Report" and blanks are suppressed values, not zeros. */
    public static function toInt(mixed $value): ?int
    {
        $clean = str_replace(',', '', trim((string) ($value ?? '')));

        return preg_match('/^\d+$/', $clean) === 1 ? (int) $clean : null;
    }

    public static function toFloat(mixed $value): ?float
    {
        $clean = trim((string) ($value ?? ''));

        return is_numeric($clean) ? (float) $clean : null;
    }

    /** CMS dates arrive as mm/dd/yyyy. */
    public static function toIsoDate(string $value): ?string
    {
        $date = DateTimeImmutable::createFromFormat('!m/d/Y', trim($value));

        return $date !== false ? $date->format('Y-m-d') : null;
    }

    private static function toIsoTimestamp(string $value): ?string
    {
        try {
            return (new DateTimeImmutable($value))->format('c');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    private function fetchAll(string $datasetId): array
    {
        $pageSize = max(1, min(1000, $this->config['page_size']));
        $url = "{$this->config['base_url']}/datastore/query/{$datasetId}/0";
        $rows = [];
        $total = null;
        $offset = 0;

        do {
            $page = $this->http->getJson($url, [], [
                'limit'   => $pageSize,
                'offset'  => $offset,
                'count'   => true,
                'results' => true,
                'sorts'   => [
                    ['property' => 'facility_id', 'order' => 'asc'],
                    ['property' => 'measure_name', 'order' => 'asc'],
                ],
            ]);

            $total ??= (int) ($page['count'] ?? 0);
            $batch = $page['results'] ?? [];
            if (!is_array($batch) || $batch === []) {
                break;
            }

            foreach ($batch as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            $offset += $pageSize;
        } while ($offset < $total);

        return [$rows, (int) $total];
    }
}
