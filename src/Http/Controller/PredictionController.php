<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Contracts\PipelineOrchestratorInterface;
use App\Domain\DTO\PredictionRequestDTO;
use App\Domain\Exception\ClinicalValidationException;
use App\Http\JsonResponse;
use App\Http\Request;
use App\ML\Exception\MlEngineException;
use App\Service\ClinicalAnalyticsService;
use App\Service\ClinicalPredictionService;

final readonly class PredictionController
{
    public function __construct(
        private ClinicalPredictionService $predictionService,
        private ClinicalAnalyticsService $analyticsService,
        private PipelineOrchestratorInterface $orchestrator
    ) {}

    public function predictSingle(Request $request): JsonResponse
    {
        try {
            $dto    = PredictionRequestDTO::fromArray($request->body);
            $result = $this->predictionService->evaluateAndPersist($dto);

            return new JsonResponse([
                'status'     => 'success',
                'prediction' => $result->toArray(),
            ], 201);
        } catch (ClinicalValidationException $e) {
            return new JsonResponse([
                'status'  => 'validation_error',
                'message' => $e->getMessage(),
                'errors'  => $e->errors,
            ], 422);
        } catch (MlEngineException $e) {
            return new JsonResponse([
                'status'  => 'ml_engine_error',
                'message' => $e->getMessage(),
            ], 502);
        }
    }

    public function predictBatch(Request $request): JsonResponse
    {
        $records = $request->body['records'] ?? null;
        if (!is_array($records) || $records === []) {
            return new JsonResponse([
                'status'  => 'validation_error',
                'message' => 'Request body must include a non-empty "records" array.',
            ], 422);
        }

        if (count($records) > 250) {
            return new JsonResponse([
                'status'  => 'validation_error',
                'message' => 'Batch scoring is capped at 250 encounters per HTTP request.',
            ], 422);
        }

        try {
            $dtos = [];
            foreach ($records as $index => $item) {
                if (!is_array($item)) {
                    throw new ClinicalValidationException("Record at index {$index} must be an object.");
                }
                $dtos[] = PredictionRequestDTO::fromArray($item);
            }

            $summary = $this->predictionService->evaluateBatchAndPersist($dtos);

            return new JsonResponse([
                'status'  => 'success',
                'summary' => $summary->toArray(),
            ], 201);
        } catch (ClinicalValidationException $e) {
            return new JsonResponse([
                'status'  => 'validation_error',
                'message' => $e->getMessage(),
                'errors'  => $e->errors,
            ], 422);
        } catch (MlEngineException $e) {
            return new JsonResponse([
                'status'  => 'ml_engine_error',
                'message' => $e->getMessage(),
            ], 502);
        }
    }

    public function patientHistory(Request $request): JsonResponse
    {
        $patientId = trim((string) ($request->routeParams['patientId'] ?? ''));
        if ($patientId === '' || preg_match('/^[A-Za-z0-9\-_]{3,64}$/', $patientId) !== 1) {
            return new JsonResponse([
                'status'  => 'validation_error',
                'message' => 'Invalid patient identifier format.',
            ], 422);
        }

        return new JsonResponse([
            'status'     => 'success',
            'patient_id' => $patientId,
            'history'    => $this->analyticsService->getPatientPredictionHistory($patientId),
        ]);
    }

    public function retrainPipeline(Request $request): JsonResponse
    {
        $rows = isset($request->body['rows']) ? (int) $request->body['rows'] : 29000;
        $rows = max(500, min(100000, $rows));

        try {
            $generation = $this->orchestrator->generateSyntheticData($rows);
            $training   = $this->orchestrator->trainEnsembleModels();

            return new JsonResponse([
                'status'     => 'success',
                'generation' => $generation,
                'training'   => $training,
            ]);
        } catch (MlEngineException $e) {
            return new JsonResponse([
                'status'  => 'ml_engine_error',
                'message' => $e->getMessage(),
            ], 502);
        }
    }
}
