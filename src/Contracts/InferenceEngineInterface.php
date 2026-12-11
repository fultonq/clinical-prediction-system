<?php

declare(strict_types=1);

namespace App\Contracts;

interface InferenceEngineInterface
{
    /**
     * Scores a single patient admission for 30-day readmission probability.
     *
     * @param array<string, mixed> $features
     * @return array<string, mixed>
     */
    public function predictReadmission(array $features): array;

    /**
     * Scores a batch of admissions in a single computational pass.
     *
     * @param list<array<string, mixed>> $batchFeatures
     * @return list<array<string, mixed>>
     */
    public function predictBatch(array $batchFeatures): array;

    /**
     * Verifies underlying runtime (Python CLI binary or FastAPI health endpoint).
     */
    public function isHealthy(): bool;
}
