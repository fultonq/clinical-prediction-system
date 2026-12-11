<?php
// src/Domain/DTO/PredictionResponseDTO.php
declare(strict_types=1);

namespace App\Domain\DTO;

use App\Domain\Entity\PredictionRecord;
use App\Domain\Enum\RiskTier;

final readonly class PredictionResponseDTO
{
    /**
     * @param list<array{feature: string, contribution: float}> $topFeatureDrivers
     */
    public function __construct(
        public int $predictionId,
        public int $admissionId,
        public string $patientId,
        public float $ensembleProbability,
        public RiskTier $riskTier,
        public float $xgboostProbability,
        public float $lightgbmProbability,
        public float $catboostProbability,
        public array $topFeatureDrivers,
        public string $modelVersion,
        public string $scoredAt
    ) {}

    public static function fromRecord(PredictionRecord $record): self
    {
        return new self(
            predictionId: (int) ($record->predictionId ?? 0),
            admissionId: $record->admissionId,
            patientId: $record->patientId,
            ensembleProbability: round($record->ensembleProbability, 4),
            riskTier: $record->riskTier,
            xgboostProbability: round($record->xgboostProbability, 4),
            lightgbmProbability: round($record->lightgbmProbability, 4),
            catboostProbability: round($record->catboostProbability, 4),
            topFeatureDrivers: $record->topFeatureDrivers,
            modelVersion: $record->modelVersion,
            scoredAt: $record->scoredAt ?? gmdate('c')
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'prediction_id'        => $this->predictionId,
            'admission_id'         => $this->admissionId,
            'patient_id'           => $this->patientId,
            'ensemble_probability' => $this->ensembleProbability,
            'ensemble_pct'         => round($this->ensembleProbability * 100, 2),
            'risk_tier'            => $this->riskTier->value,
            'recommended_protocol' => $this->riskTier->recommendedProtocol(),
            'model_breakdown'      => [
                'xgboost'  => $this->xgboostProbability,
                'lightgbm' => $this->lightgbmProbability,
                'catboost' => $this->catboostProbability,
            ],
            'top_feature_drivers'  => $this->topFeatureDrivers,
            'model_version'        => $this->modelVersion,
            'scored_at'            => $this->scoredAt,
        ];
    }
}
