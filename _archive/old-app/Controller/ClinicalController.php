<?php

declare(strict_types=1);

namespace App\Controller;

use App\Bridge\PythonExecutionException;
use App\DTO\PatientAdmissionDTO;
use App\Service\ClinicalPredictionService;
use Throwable;

final class ClinicalController
{
    public function __construct(
        private readonly ClinicalPredictionService $service
    ) {}

    public function index(): void
    {
        $metrics = $this->service->getDashboardCohortMetrics();
        require BASE_PATH . '/old-app-do-not-used/View/dashboard.php';
    }

    public function metrics(): void
    {
        $this->jsonResponse([
            'status' => 'success',
            'data'   => $this->service->getDashboardCohortMetrics(),
        ]);
    }

    public function predict(): void
    {
        try {
            $rawBody = file_get_contents('php://input') ?: '{}';
            /** @var array<string, mixed> $payload */
            $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);

            $dto    = PatientAdmissionDTO::fromArray($payload);
            $result = $this->service->scorePatientReadmission($dto);

            $this->jsonResponse([
                'status'     => 'success',
                'prediction' => $result->toArray(),
            ]);
        } catch (PythonExecutionException $e) {
            $this->jsonResponse([
                'status'  => 'error',
                'message' => $e->getMessage(),
                'stderr'  => $e->stderr,
            ], 502);
        } catch (Throwable $e) {
            $this->jsonResponse([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function runPipeline(): void
    {
        try {
            $output = $this->service->executeFullRetrainingPipeline(29000);
            $this->jsonResponse([
                'status' => 'success',
                'result' => $output,
            ]);
        } catch (PythonExecutionException $e) {
            $this->jsonResponse([
                'status'  => 'error',
                'message' => $e->getMessage(),
                'stderr'  => $e->stderr,
            ], 502);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function jsonResponse(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_THROW_ON_ERROR);
    }
}