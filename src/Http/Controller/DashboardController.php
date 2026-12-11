<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Contracts\ConfigInterface;
use App\Database\DatabaseException;
use App\Http\HtmlResponse;
use App\Http\Request;
use App\Service\ClinicalAnalyticsService;
use App\View\ViewRenderer;

final readonly class DashboardController
{
    public function __construct(
        private ClinicalAnalyticsService $analytics,
        private ViewRenderer $view,
        private ConfigInterface $config
    ) {}

    public function index(Request $request): HtmlResponse
    {
        // The shell must still render (and its alerts must still fire) when PostgreSQL is down.
        $dbDown = false;
        try {
            $overview = $this->analytics->getDashboardOverview();
        } catch (DatabaseException) {
            $dbDown   = true;
            $overview = [
                'kpis'              => [],
                'segment_rates'     => [],
                'cohort_rates'      => [],
                'tier_distribution' => [],
                'monthly_trend'     => [],
                'recent_predictions'=> [],
                'model_evaluation'  => $this->analytics->getModelEvaluationReport(),
            ];
        }

        $html = $this->view->render('dashboard', [
            'appName'  => (string) $this->config->get('app.name', 'DHHS Clinical Prediction System'),
            'appEnv'   => (string) $this->config->get('app.env', 'production'),
            'overview' => $overview,
            'dbDown'   => $dbDown,
        ]);

        return new HtmlResponse($html);
    }
}
