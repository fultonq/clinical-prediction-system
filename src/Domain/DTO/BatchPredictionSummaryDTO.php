<?php
// src/Domain/DTO/BatchPredictionSummaryDTO.php
declare(strict_types=1);

namespace App\Domain\DTO;

final readonly class BatchPredictionSummaryDTO
{
    /**
     * @param list<PredictionResponseDTO> $results
     * @param array<string, int>          $tierDistribution
     */
    public function __construct(
        public int $totalProcessed,
        public float $meanReadmissionProbability,
        public array $tierDistribution,
        public array $results
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'total_processed'              => $this->totalProcessed,
            'mean_readmission_probability' => round($this->meanReadmissionProbability, 4),
            'tier_distribution'            => $this->tierDistribution,
            'results'                      => array_map(
                static fn (PredictionResponseDTO $r): array => $r->toArray(),
                $this->results
            ),
        ];
    }
}
