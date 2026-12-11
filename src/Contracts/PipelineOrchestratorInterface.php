<?php

declare(strict_types=1);

namespace App\Contracts;

interface PipelineOrchestratorInterface
{
    /**
     * Executes synthetic clinical dataset generation (generate_data.py).
     *
     * @return array<string, mixed>
     */
    public function generateSyntheticData(int $recordCount = 29000): array;

    /**
     * Executes dimensionality reduction (PCA/SVD) and ensemble training (XGBoost, LightGBM, CatBoost).
     *
     * @return array<string, mixed>
     */
    public function trainEnsembleModels(): array;
}
