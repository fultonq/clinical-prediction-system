<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class PredictionResultDTO
{
    /**
     * @param array<string, float> $modelProbabilities
     */
    public function __construct(
        public string $patientId,
        public float $ensembleProbability,
        public string $riskTier,
        public array $modelProbabilities
    ) {}

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromPythonResponse(string $patientId, array $raw): self
    {
        $pred = $raw['prediction'] ?? [];
        $prob = (float) ($pred['ensemble_probability'] ?? 0.0);

        $tier = match (true) {
            $prob >= 0.70 => 'HIGH',
            $prob >= 0.35 => 'MODERATE',
            default       => 'LOW',
        };

        return new self(
            patientId: $patientId,
            ensembleProbability: round($prob, 4),
            riskTier: $tier,
            modelProbabilities: [
                'xgboost'  => round((float) ($pred['xgboost'] ?? 0.0), 4),
                'lightgbm' => round((float) ($pred['lightgbm'] ?? 0.0), 4),
                'catboost' => round((float) ($pred['catboost'] ?? 0.0), 4),
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'patient_id'           => $this->patientId,
            'ensemble_probability' => $this->ensembleProbability,
            'risk_tier'            => $this->riskTier,
            'model_probabilities'  => $this->modelProbabilities,
        ];
    }
}