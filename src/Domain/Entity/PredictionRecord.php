<?php
// src/Domain/Entity/PredictionRecord.php
declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\Enum\RiskTier;

final readonly class PredictionRecord
{
    /**
     * @param list<array{feature: string, contribution: float}> $topFeatureDrivers
     */
    public function __construct(
        public ?int $predictionId,
        public int $admissionId,
        public string $patientId,
        public float $ensembleProbability,
        public RiskTier $riskTier,
        public float $xgboostProbability,
        public float $lightgbmProbability,
        public float $catboostProbability,
        public array $topFeatureDrivers = [],
        public string $modelVersion = 'ensemble-v1',
        public ?string $scoredAt = null
    ) {}
}