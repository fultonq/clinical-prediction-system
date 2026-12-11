<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Http\CsvResponse;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Service\ClinicalAnalyticsService;
use App\Service\ReadmissionWindowService;

final readonly class AnalyticsController
{
    public function __construct(
        private ClinicalAnalyticsService $analytics,
        private ReadmissionWindowService $windows
    ) {}

    public function overview(Request $request): JsonResponse
    {
        return new JsonResponse([
            'status' => 'success',
            'data'   => $this->analytics->getDashboardOverview(),
        ]);
    }

    public function readmissionWindows(Request $request): JsonResponse
    {
        return new JsonResponse([
            'status' => 'success',
            'data'   => $this->windows->summary() + ['quality' => $this->windows->dataQualityGap()],
        ]);
    }

    public function kpis(Request $request): JsonResponse
    {
        return new JsonResponse([
            'status' => 'success',
            'data'   => $this->analytics->getExecutiveKpis(),
        ]);
    }

    public function cohorts(Request $request): JsonResponse
    {
        $limit = isset($request->query['limit']) ? (int) $request->query['limit'] : 15;

        return new JsonResponse([
            'status' => 'success',
            'data'   => $this->analytics->getCohortMetrics($limit),
        ]);
    }

    public function modelEvaluation(Request $request): JsonResponse
    {
        return new JsonResponse([
            'status' => 'success',
            'data'   => $this->analytics->getModelEvaluationReport(),
        ]);
    }

    public function recentPredictions(Request $request): JsonResponse
    {
        $limit = isset($request->query['limit']) ? (int) $request->query['limit'] : 25;

        return new JsonResponse([
            'status' => 'success',
            'data'   => $this->analytics->getRecentPredictions($limit),
        ]);
    }

    public function exportCsv(Request $request): CsvResponse
    {
        $export = $this->analytics->buildPredictionAuditCsvExport(200);
        $filename = sprintf('dhhs_readmission_audit_%s.csv', gmdate('Ymd_His'));

        return new CsvResponse($filename, $export['headers'], $export['rows']);
    }
}
