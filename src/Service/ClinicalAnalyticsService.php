<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\ClinicalRepositoryInterface;
use App\Contracts\ConfigInterface;

final readonly class ClinicalAnalyticsService
{
    public function __construct(
        private ClinicalRepositoryInterface $repository,
        private ConfigInterface $config
    ) {}

    /**
     * Assembles the complete initial payload for the stakeholder dashboard.
     *
     * @return array<string, mixed>
     */
    public function getDashboardOverview(): array
    {
        return [
            'kpis'              => $this->getExecutiveKpis(),
            'segment_rates'     => $this->getSegmentRates(),
            'cohort_rates'      => $this->repository->getReadmissionRatesByDiagnosis(12),
            'tier_distribution' => $this->repository->getRiskTierDistribution(),
            'monthly_trend'     => array_reverse($this->repository->getMonthlyReadmissionTrend(12)),
            'recent_predictions'=> $this->repository->getRecentPredictions(20),
            'model_evaluation'  => $this->getModelEvaluationReport(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getExecutiveKpis(): array
    {
        $overall = $this->repository->getOverallReadmissionRate();

        return $this->repository->getExecutiveKpis() + [
            'readmission_rate_pct'   => $overall['readmission_rate_pct'],
            'readmitted_30d_count'   => $overall['readmitted_30d_count'],
            'total_discharges'       => $overall['total_discharges'],
        ];
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function getSegmentRates(): array
    {
        $rates = [];
        foreach (ClinicalRepositoryInterface::SEGMENT_DIMENSIONS as $dimension) {
            $rates[$dimension] = $this->repository->getReadmissionRatesBySegment($dimension);
        }

        return $rates;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getCohortMetrics(int $limit = 15): array
    {
        return $this->repository->getReadmissionRatesByDiagnosis($limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getRecentPredictions(int $limit = 25): array
    {
        return $this->repository->getRecentPredictions($limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getPatientPredictionHistory(string $patientId): array
    {
        return $this->repository->getPredictionsByPatient($patientId);
    }

    /**
     * Loads the Phase V Python evaluation & dimensionality reduction report (data/model_evaluation.json).
     *
     * @return array<string, mixed>
     */
    public function getModelEvaluationReport(): array
    {
        $dataDir = rtrim((string) $this->config->get('ml.data_dir', ''), '/');
        $evalFile = $dataDir . '/model_evaluation.json';

        if (!is_file($evalFile) || !is_readable($evalFile)) {
            return [
                'available' => false,
                'message'   => 'Model evaluation artifact not found. Run ML pipeline training first.',
            ];
        }

        $raw = file_get_contents($evalFile);
        if (!is_string($raw) || trim($raw) === '') {
            return ['available' => false, 'message' => 'Model evaluation artifact is empty.'];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return ['available' => false, 'message' => 'Malformed model evaluation JSON.'];
        }

        $decoded['available'] = true;
        return $decoded;
    }

    /**
     * Builds tabular headers and rows for downloadable clinical audit CSV exports.
     *
     * @return array{headers: list<string>, rows: list<list<scalar|null>>}
     */
    public function buildPredictionAuditCsvExport(int $limit = 200): array
    {
        $records = $this->repository->getRecentPredictions($limit);

        $headers = [
            'Prediction ID',
            'Admission ID',
            'Patient ID',
            'Primary ICD-10',
            'Diagnosis Category',
            'Ensemble Probability',
            'Risk Tier',
            'XGBoost Prob',
            'LightGBM Prob',
            'CatBoost Prob',
            'Top Clinical Driver',
            'Model Version',
            'Scored At (UTC)',
        ];

        $rows = [];
        foreach ($records as $rec) {
            $drivers = is_array($rec['top_feature_drivers'] ?? null) ? $rec['top_feature_drivers'] : [];
            $topDriver = isset($drivers[0]['feature'])
                ? sprintf('%s (%+.4f)', $drivers[0]['feature'], (float) ($drivers[0]['contribution'] ?? 0.0))
                : 'N/A';

            $rows[] = [
                $rec['prediction_id'] ?? '',
                $rec['admission_id'] ?? '',
                $rec['patient_id'] ?? '',
                $rec['primary_icd10'] ?? '',
                $rec['category_description'] ?? '',
                $rec['ensemble_probability'] ?? '',
                $rec['risk_tier'] ?? '',
                $rec['xgboost_probability'] ?? '',
                $rec['lightgbm_probability'] ?? '',
                $rec['catboost_probability'] ?? '',
                $topDriver,
                $rec['model_version'] ?? '',
                $rec['scored_at'] ?? '',
            ];
        }

        return [
            'headers' => $headers,
            'rows'    => $rows,
        ];
    }
}
