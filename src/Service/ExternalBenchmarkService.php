<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\ClinicalRepositoryInterface;
use App\Contracts\ConfigInterface;
use App\Contracts\ExternalDataRepositoryInterface;
use DateTimeImmutable;
use Throwable;

/**
 * Read-only comparison of internal results against public HHS/CDC reference data.
 * Never performs network access; it reads only what `external:sync` stored locally.
 */
final readonly class ExternalBenchmarkService
{
    public function __construct(
        private ExternalDataRepositoryInterface $external,
        private ClinicalRepositoryInterface $clinical,
        private ConfigInterface $config
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getReadmissionBenchmarks(): array
    {
        $national = [];
        foreach ($this->external->getHrrpNationalBenchmarks() as $row) {
            $national[(string) $row['measure_name']] = $row;
        }

        $internal = [];
        foreach ($this->clinical->getReadmissionRatesByDiagnosis(100) as $row) {
            $internal[(string) $row['category_code']] = $row;
        }

        /** @var array<string, array{measure: string, label: string}> $map */
        $map = $this->config->get('external.icd10_to_hrrp', []);
        $comparisons = [];
        foreach ($map as $icdCategory => $definition) {
            $bench = $national[$definition['measure']] ?? null;
            $mine = $internal[$icdCategory] ?? null;

            $internalRate = $mine !== null ? (float) $mine['readmission_rate_pct'] : null;
            $nationalRate = $bench !== null && $bench['observed_rate_pct'] !== null ? (float) $bench['observed_rate_pct'] : null;

            $comparisons[] = [
                'icd10_category'        => $icdCategory,
                'condition'             => $definition['label'],
                'internal_rate_pct'     => $internalRate,
                'internal_discharges'   => $mine !== null ? (int) $mine['total_discharges'] : null,
                'national_observed_pct' => $nationalRate,
                'national_predicted_pct' => $bench !== null && $bench['predicted_rate_pct'] !== null ? (float) $bench['predicted_rate_pct'] : null,
                'national_discharges'   => $bench !== null ? (int) $bench['total_discharges'] : null,
                'hospitals_reporting'   => $bench !== null ? (int) $bench['hospitals_reporting'] : null,
                'pct_hospitals_above_expected' => $bench !== null && $bench['pct_hospitals_above_expected'] !== null ? (float) $bench['pct_hospitals_above_expected'] : null,
                'difference_pts'        => $internalRate !== null && $nationalRate !== null ? round($internalRate - $nationalRate, 2) : null,
                'period_start'          => $bench['period_start'] ?? null,
                'period_end'            => $bench['period_end'] ?? null,
            ];
        }

        return [
            'comparisons' => $comparisons,
            'source'      => $this->sourceInfo('hrrp', 'cms_hrrp'),
            'caption'     => 'Context only, not validation. CMS HRRP covers six conditions among Medicare fee-for-service patients at '
                . 'participating hospitals and reports 30-day readmissions over a multi-year window. The internal cohort is synthetic '
                . 'and all-payer, so the two are not directly comparable. National rates are weighted by discharges.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getPopulationContext(?string $state = null): array
    {
        return [
            'measures' => $this->external->getPlacesPrevalence($state),
            'states'   => $this->external->getPlacesStates(),
            'state'    => $state !== null ? strtoupper(substr($state, 0, 2)) : null,
            'source'   => $this->sourceInfo('places', 'cdc_places'),
            'caption'  => 'Crude adult prevalence from CDC PLACES model-based county estimates, weighted by adult population. '
                . 'Population context only; these figures describe communities, not individual patients.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getStatus(): array
    {
        $staleDays = (int) $this->config->get('external.stale_after_days', 120);
        $sources = [];
        foreach ($this->external->getLatestSyncStatus() as $row) {
            $sources[] = $this->decorateStatus($row, $staleDays);
        }

        return ['sources' => $sources, 'stale_after_days' => $staleDays];
    }

    /**
     * @return array<string, mixed>
     */
    private function sourceInfo(string $key, string $configKey): array
    {
        $staleDays = (int) $this->config->get('external.stale_after_days', 120);
        $status = null;
        foreach ($this->external->getLatestSyncStatus() as $row) {
            if ($row['source'] === $key) {
                $status = $this->decorateStatus($row, $staleDays);
                break;
            }
        }

        return [
            'key'             => $key,
            'citation'        => (string) $this->config->get("external.{$configKey}.citation", ''),
            'dataset_title'   => $status['dataset_title'] ?? null,
            'source_modified' => $status['source_modified'] ?? null,
            'last_success_at' => $status['last_success_at'] ?? null,
            'last_status'     => $status['status'] ?? null,
            'stale'           => $status['stale'] ?? true,
            'synced'          => $status !== null && $status['last_success_at'] !== null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function decorateStatus(array $row, int $staleDays): array
    {
        $lastSuccess = $row['last_success_at'] ?? null;
        $stale = true;
        $ageDays = null;

        if ($lastSuccess !== null) {
            try {
                $ageDays = (int) (new DateTimeImmutable('now'))->diff(new DateTimeImmutable((string) $lastSuccess))->days;
                $stale = $ageDays > $staleDays;
            } catch (Throwable) {
                $stale = true;
            }
        }

        $row['age_days'] = $ageDays;
        $row['stale'] = $stale;

        return $row;
    }
}
