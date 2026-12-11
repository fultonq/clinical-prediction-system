<?php

declare(strict_types=1);

namespace App\Service;

use App\Bridge\PythonWrapper;
use App\DTO\PatientAdmissionDTO;
use App\DTO\PredictionResultDTO;
use App\Repository\ClinicalRepository;

final class ClinicalPredictionService
{
    public function __construct(
        private readonly ClinicalRepository $repository,
        private readonly PythonWrapper $pythonWrapper
    ) {}

    public function scorePatientReadmission(PatientAdmissionDTO $dto): PredictionResultDTO
    {
        $rawResult = $this->pythonWrapper->predictReadmission($dto->toFeaturePayload());
        $resultDto = PredictionResultDTO::fromPythonResponse($dto->patientId, $rawResult);

        $this->repository->logPredictionScore(
            $resultDto->patientId,
            $resultDto->ensembleProbability,
            $resultDto->riskTier,
            $resultDto->modelProbabilities
        );

        return $resultDto;
    }

    /**
     * Replicates run_pipeline.sh orchestration directly from PHP.
     *
     * @return array<string, mixed>
     */
    public function executeFullRetrainingPipeline(int $syntheticRows = 29000): array
    {
        $genResult   = $this->pythonWrapper->runDataSynthesis($syntheticRows);
        $trainResult = $this->pythonWrapper->trainEnsembleModels();

        return [
            'synthesis' => $genResult,
            'training'  => $trainResult,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getDashboardCohortMetrics(): array
    {
        return $this->repository->fetchReadmissionCohortMetrics();
    }
}