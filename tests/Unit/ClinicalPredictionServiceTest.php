<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\ClinicalRepositoryInterface;
use App\Contracts\InferenceEngineInterface;
use App\Domain\DTO\PredictionRequestDTO;
use App\Domain\Entity\Admission;
use App\Domain\Entity\Patient;
use App\Domain\Entity\PredictionRecord;
use App\Domain\Enum\RiskTier;
use App\Service\ClinicalPredictionService;
use RuntimeException;

final class ClinicalPredictionServiceTest
{
    public function testEvaluatesPersistsAndMapsCriticalRiskTier(): void
    {
        $fakeRepo = new class implements ClinicalRepositoryInterface {
            public ?PredictionRecord $savedRecord = null;

            public function persistClinicalEncounter(Patient $patient, Admission $admission): Admission
            {
                return new Admission(
                    admissionId: 501,
                    patientId: $patient->patientId,
                    admitDate: $admission->admitDate,
                    dischargeDate: $admission->dischargeDate,
                    lengthOfStayDays: $admission->lengthOfStayDays,
                    admissionType: $admission->admissionType,
                    dischargeDisposition: $admission->dischargeDisposition,
                    priorAdmissions12m: $admission->priorAdmissions12m,
                    emergencyVisits6m: $admission->emergencyVisits6m,
                    charlsonComorbidityIndex: $admission->charlsonComorbidityIndex,
                    diagnoses: $admission->diagnoses
                );
            }

            public function countPriorAdmissions(string $patientId, string $beforeAdmitDate): int
            {
                return 3;
            }

            public function savePredictionRecord(PredictionRecord $record): PredictionRecord
            {
                $this->savedRecord = $record;
                return new PredictionRecord(
                    predictionId: 9001,
                    admissionId: $record->admissionId,
                    patientId: $record->patientId,
                    ensembleProbability: $record->ensembleProbability,
                    riskTier: $record->riskTier,
                    xgboostProbability: $record->xgboostProbability,
                    lightgbmProbability: $record->lightgbmProbability,
                    catboostProbability: $record->catboostProbability,
                    topFeatureDrivers: $record->topFeatureDrivers,
                    modelVersion: $record->modelVersion,
                    scoredAt: '2026-12-01T20:00:00Z'
                );
            }

            public function getReadmissionRatesByDiagnosis(int $limit = 15): array { return []; }
            public function getExecutiveKpis(): array { return []; }
            public function getOverallReadmissionRate(): array { return ['total_discharges' => 0, 'readmitted_30d_count' => 0, 'readmission_rate_pct' => 0.0]; }
            public function getReadmissionRatesBySegment(string $dimension): array { return []; }
            public function getRecentPredictions(int $limit = 25): array { return []; }
            public function getRiskTierDistribution(): array { return []; }
            public function getMonthlyReadmissionTrend(int $months = 12): array { return []; }
            public function getPredictionsByPatient(string $patientId, int $limit = 50): array { return []; }
        };

        $fakeEngine = new class implements InferenceEngineInterface {
            public function predictReadmission(array $features): array
            {
                return [
                    'ensemble_probability' => 0.8150,
                    'xgboost_probability'  => 0.8300,
                    'lightgbm_probability' => 0.8100,
                    'catboost_probability' => 0.8050,
                    'top_feature_drivers'  => [['feature' => 'Prior Admissions (3)', 'contribution' => 0.24]],
                    'model_version'        => 'test-v1',
                ];
            }
            public function predictBatch(array $batchFeatures): array { return []; }
            public function isHealthy(): bool { return true; }
        };

        $service = new ClinicalPredictionService($fakeRepo, $fakeEngine, new NullLogger());
        $request = PredictionRequestDTO::fromArray([
            'patient_id'                 => 'PAT-CRIT-1',
            'age'                        => 78,
            'gender'                     => 'M',
            'length_of_stay_days'        => 10,
            'prior_admissions_count'     => 1,
            'emergency_visits_count'     => 2,
            'charlson_comorbidity_index' => 7.0,
            'icd10_codes'                => ['I50.9', 'A41.9'],
        ]);

        $response = $service->evaluateAndPersist($request);

        if ($response->riskTier !== RiskTier::CRITICAL || $response->predictionId !== 9001) {
            throw new RuntimeException('Service failed to assign CRITICAL risk tier or return persisted prediction ID.');
        }
    }
}
