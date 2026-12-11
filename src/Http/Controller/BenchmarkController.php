<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Http\JsonResponse;
use App\Http\Request;
use App\Service\ExternalBenchmarkService;

final readonly class BenchmarkController
{
    public function __construct(
        private ExternalBenchmarkService $benchmarks
    ) {}

    public function readmissions(Request $request): JsonResponse
    {
        return new JsonResponse([
            'status' => 'success',
            'data'   => $this->benchmarks->getReadmissionBenchmarks(),
        ]);
    }

    public function population(Request $request): JsonResponse
    {
        $state = isset($request->query['state']) ? (string) $request->query['state'] : null;
        if ($state !== null && preg_match('/^[A-Za-z]{2}$/', $state) !== 1) {
            return new JsonResponse([
                'status'  => 'validation_error',
                'message' => 'The state parameter must be a two-letter state abbreviation.',
            ], 422);
        }

        return new JsonResponse([
            'status' => 'success',
            'data'   => $this->benchmarks->getPopulationContext($state),
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        return new JsonResponse([
            'status' => 'success',
            'data'   => $this->benchmarks->getStatus(),
        ]);
    }
}
