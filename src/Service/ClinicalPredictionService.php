<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\ClinicalRepositoryInterface;
use App\Contracts\InferenceEngineInterface;
use App\Contracts\LoggerInterface;
use App\Domain\DTO\BatchPredictionSummaryDTO;
use App\Domain\DTO\PredictionRequestDTO;
use App\Domain\DTO\PredictionResponseDTO;
use App\Domain\Entity\Admission;
use App\Domain\Entity\Diagnosis;
use App\Domain\Entity\Patient;
use App\Domain\Entity\PredictionRecord;
use App\Domain\Enum\RiskTier;

final readonly class ClinicalPredictionService
{
    public function __construct(
        private ClinicalRepositoryInterface $repository,
        private InferenceEngineInterface $inferenceEngine,
        private LoggerInterface $logger
    ) {}

    /**
     * Evaluates a single patient encounter end-to-end:
     * 3NF persistence -> longitudinal history enrichment -> ML ensemble inference -> audit log.
     */
    public function evaluateAndPersist(PredictionRequestDTO $request): PredictionResponseDTO
    {
        $historicalCount = $this->repository->countPriorAdmissions(
            $request->patientId,
            $request->admitDate
        );

        $persistedAdmission = $this->persistEncounterFromRequest($request, $historicalCount);
        $featureVector      = $request->toModelFeatureArray($historicalCount);
        $rawPrediction      = $this->inferenceEngine->predictReadmission($featureVector);

        $record = $this->mapAndSavePrediction(
            admissionId: (int) $persistedAdmission->admissionId,
            patientId: $request->patientId,
            rawPrediction: $rawPrediction
        );

        $this->logger->info('Scored and persisted patient readmission risk.', [
            'patient_id'           => $request->patientId,
            'admission_id'         => $persistedAdmission->admissionId,
            'ensemble_probability' => $record->ensembleProbability,
            'risk_tier'            => $record->riskTier->value,
        ]);

        return PredictionResponseDTO::fromRecord($record);
    }

    /**
     * Evaluates a batch of encounters using a single vectorized Python inference call.
     *
     * @param list<PredictionRequestDTO> $requests
     */
    public function evaluateBatchAndPersist(array $requests): BatchPredictionSummaryDTO
    {
        if ($requests === []) {
            return new BatchPredictionSummaryDTO(
                totalProcessed: 0,
                meanReadmissionProbability: 0.0,
                tierDistribution: [
                    RiskTier::LOW->value      => 0,
                    RiskTier::MODERATE->value => 0,
                    RiskTier::HIGH->value     => 0,
                    RiskTier::CRITICAL->value => 0,
                ],
                results: []
            );
        }

        $persistedAdmissions = [];
        $featureBatch        = [];

        foreach ($requests as $req) {
            $historicalCount       = $this->repository->countPriorAdmissions($req->patientId, $req->admitDate);
            $persistedAdmissions[] = $this->persistEncounterFromRequest($req, $historicalCount);
            $featureBatch[]        = $req->toModelFeatureArray($historicalCount);
        }

        $rawBatchResults = $this->inferenceEngine->predictBatch($featureBatch);

        $responses = [];
        $probSum   = 0.0;
        $tiers     = [
            RiskTier::LOW->value      => 0,
            RiskTier::MODERATE->value => 0,
            RiskTier::HIGH->value     => 0,
            RiskTier::CRITICAL->value => 0,
        ];

        foreach ($persistedAdmissions as $idx => $admission) {
            $rawPred = $rawBatchResults[$idx] ?? [];
            $record  = $this->mapAndSavePrediction(
                admissionId: (int) $admission->admissionId,
                patientId: $admission->patientId,
                rawPrediction: $rawPred
            );

            $dto = PredictionResponseDTO::fromRecord($record);
            $responses[] = $dto;
            $probSum += $dto->ensembleProbability;
            $tiers[$dto->riskTier->value]++;
        }

        return new BatchPredictionSummaryDTO(
            totalProcessed: count($responses),
            meanReadmissionProbability: $probSum / count($responses),
            tierDistribution: $tiers,
            results: $responses
        );
    }

    private function persistEncounterFromRequest(PredictionRequestDTO $request, int $historicalCount): Admission
    {
        $birthYear = max(1900, (int) date('Y', strtotime($request->admitDate)) - $request->age);

        $patient = new Patient(
            patientId: $request->patientId,
            birthYear: $birthYear,
            gender: $request->gender,
            zip3Prefix: $request->zip3Prefix
        );

        $diagnoses = [];
        foreach ($request->icd10Codes as $index => $code) {
            $diagnoses[] = new Diagnosis(
                icd10Code: $code,
                sequenceNum: $index + 1,
                isPrimary: $index === 0
            );
        }

        $admission = new Admission(
            admissionId: null,
            patientId: $request->patientId,
            admitDate: $request->admitDate,
            dischargeDate: $request->dischargeDate,
            lengthOfStayDays: $request->lengthOfStayDays,
            admissionType: $request->admissionType,
            dischargeDisposition: $request->dischargeDisposition,
            priorAdmissions12m: max($request->priorAdmissions12m, $historicalCount),
            emergencyVisits6m: $request->emergencyVisits6m,
            charlsonComorbidityIndex: $request->charlsonComorbidityIndex,
            diagnoses: $diagnoses,
            externalEncounterId: $request->externalEncounterId
        );

        return $this->repository->persistClinicalEncounter($patient, $admission);
    }

    /**
     * @param array<string, mixed> $rawPrediction
     */
    private function mapAndSavePrediction(int $admissionId, string $patientId, array $rawPrediction): PredictionRecord
    {
        $ensembleProb = max(0.0, min(1.0, (float) ($rawPrediction['ensemble_probability'] ?? 0.0)));
        $xgbProb      = max(0.0, min(1.0, (float) ($rawPrediction['xgboost_probability'] ?? $ensembleProb)));
        $lgbProb      = max(0.0, min(1.0, (float) ($rawPrediction['lightgbm_probability'] ?? $ensembleProb)));
        $catProb      = max(0.0, min(1.0, (float) ($rawPrediction['catboost_probability'] ?? $ensembleProb)));

        $riskTier = RiskTier::fromProbability($ensembleProb);

        /** @var list<array{feature: string, contribution: float}> $drivers */
        $drivers = [];
        if (is_array($rawPrediction['top_feature_drivers'] ?? null)) {
            foreach ($rawPrediction['top_feature_drivers'] as $item) {
                if (is_array($item) && isset($item['feature'])) {
                    $drivers[] = [
                        'feature'      => (string) $item['feature'],
                        'contribution' => round((float) ($item['contribution'] ?? 0.0), 4),
                    ];
                }
            }
        }

        $record = new PredictionRecord(
            predictionId: null,
            admissionId: $admissionId,
            patientId: $patientId,
            ensembleProbability: round($ensembleProb, 4),
            riskTier: $riskTier,
            xgboostProbability: round($xgbProb, 4),
            lightgbmProbability: round($lgbProb, 4),
            catboostProbability: round($catProb, 4),
            topFeatureDrivers: $drivers,
            modelVersion: (string) ($rawPrediction['model_version'] ?? 'ensemble-v1')
        );

        return $this->repository->savePredictionRecord($record);
    }
}