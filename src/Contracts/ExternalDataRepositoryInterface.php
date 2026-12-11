<?php

declare(strict_types=1);

namespace App\Contracts;

interface ExternalDataRepositoryInterface
{
    /**
     * Atomically replaces all HRRP rows.
     *
     * @param list<array<string, mixed>> $rows
     */
    public function replaceHrrpMeasures(array $rows): int;

    /**
     * Atomically replaces all PLACES county rows.
     *
     * @param list<array<string, mixed>> $rows
     */
    public function replacePlacesCounties(array $rows): int;

    /**
     * Records the outcome of a sync attempt.
     *
     * @param array{source: string, dataset_id: string, dataset_title: ?string, source_modified: ?string, row_count: int, status: string, message: ?string} $entry
     */
    public function logSync(array $entry): void;

    /**
     * Latest sync log entry per source.
     *
     * @return list<array<string, mixed>>
     */
    public function getLatestSyncStatus(): array;

    /**
     * National, discharge-weighted HRRP benchmarks per measure for the most recent reporting period.
     *
     * @return list<array<string, mixed>>
     */
    public function getHrrpNationalBenchmarks(): array;

    /**
     * Population-weighted PLACES prevalence per measure for the nation and, optionally, one state.
     *
     * @return list<array<string, mixed>>
     */
    public function getPlacesPrevalence(?string $stateAbbr = null): array;

    /** @return list<string> */
    public function getPlacesStates(): array;
}
