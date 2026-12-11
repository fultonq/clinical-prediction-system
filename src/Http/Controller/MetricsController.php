<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Contracts\ClinicalRepositoryInterface;
use App\Contracts\DatabaseConnectionInterface;
use App\Contracts\InferenceEngineInterface;
use App\Contracts\ResponseInterface;
use App\Http\Request;

final readonly class MetricsController
{
    public function __construct(
        private DatabaseConnectionInterface $db,
        private InferenceEngineInterface $inferenceEngine,
        private ClinicalRepositoryInterface $repository
    ) {}

    public function prometheus(Request $request): ResponseInterface
    {
        $dbUp = $this->db->ping() ? 1 : 0;
        $mlUp = $this->inferenceEngine->isHealthy() ? 1 : 0;

        $kpis = $dbUp === 1 ? $this->repository->getExecutiveKpis() : [
            'total_patients'    => 0,
            'total_admissions'  => 0,
            'total_predictions' => 0,
            'high_risk_count'   => 0,
        ];

        $lines = [
            '# HELP dhhs_database_up PostgreSQL 3NF database availability (1 = up, 0 = down)',
            '# TYPE dhhs_database_up gauge',
            "dhhs_database_up {$dbUp}",
            '# HELP dhhs_ml_engine_up Python ML ensemble engine availability (1 = up, 0 = down)',
            '# TYPE dhhs_ml_engine_up gauge',
            "dhhs_ml_engine_up {$mlUp}",
            '# HELP dhhs_patients_total Total unique patients in 3NF store',
            '# TYPE dhhs_patients_total gauge',
            'dhhs_patients_total ' . (int) ($kpis['total_patients'] ?? 0),
            '# HELP dhhs_admissions_total Total 3NF hospital encounters',
            '# TYPE dhhs_admissions_total gauge',
            'dhhs_admissions_total ' . (int) ($kpis['total_admissions'] ?? 0),
            '# HELP dhhs_predictions_total Total scored readmission predictions logged',
            '# TYPE dhhs_predictions_total counter',
            'dhhs_predictions_total ' . (int) ($kpis['total_predictions'] ?? 0),
            '# HELP dhhs_high_risk_predictions_total Total HIGH and CRITICAL risk alerts',
            '# TYPE dhhs_high_risk_predictions_total counter',
            'dhhs_high_risk_predictions_total ' . (int) ($kpis['high_risk_count'] ?? 0),
        ];

        $body = implode("\n", $lines) . "\n";

        return new class ($body) implements ResponseInterface {
            public function __construct(private readonly string $body) {}
            public function statusCode(): int { return 200; }
            public function send(): void {
                if (!headers_sent()) {
                    http_response_code(200);
                    header('Content-Type: text/plain; version=0.0.4; charset=utf-8');
                }
                echo $this->body;
            }
        };
    }
}
