<?php

declare(strict_types=1);

require_once __DIR__ . '/autoload.php';

use App\Config\ConfigRepository;
use App\Config\EnvLoader;
use App\Container\Container;
use App\Contracts\ClinicalRepositoryInterface;
use App\Contracts\ConfigInterface;
use App\Contracts\ContainerInterface;
use App\Contracts\DatabaseConnectionInterface;
use App\Contracts\InferenceEngineInterface;
use App\Contracts\LoggerInterface;
use App\Contracts\PipelineOrchestratorInterface;
use App\Database\PostgresConnection;
use App\Foundation\Application;
use App\Foundation\FileLogger;
use App\Http\Controller\AdminController;
use App\Http\Controller\AlertController;
use App\Http\Controller\AnalyticsController;
use App\Http\Controller\DashboardController;
use App\Http\Controller\HealthController;
use App\Http\Controller\PredictionController;
use App\Contracts\ExternalDataRepositoryInterface;
use App\Contracts\HttpClientInterface;
use App\External\ExternalDataSyncService;
use App\External\Http\CurlHttpClient;
use App\External\Importer\CdcPlacesImporter;
use App\External\Importer\CmsHrrpImporter;
use App\Http\Controller\BenchmarkController;
use App\Http\Router;
use App\Repository\PostgresExternalDataRepository;
use App\ML\Engine\PythonCliInferenceEngine;
use App\ML\Engine\PythonPipelineOrchestrator;
use App\ML\Process\ProcessRunnerInterface;
use App\ML\Process\ProcOpenProcessRunner;
use App\Repository\PostgresClinicalRepository;
use App\View\ViewRenderer;

use App\Http\Controller\MetricsController;
use App\ML\Engine\FastApiInferenceEngine;

$basePath = dirname(__DIR__);
EnvLoader::load($basePath . '/.env');

$configData = [
    'app'      => require $basePath . '/config/app.php',
    'database' => require $basePath . '/config/database.php',
    'ml'       => require $basePath . '/config/ml.php',
    'external' => require $basePath . '/config/external.php',
];

date_default_timezone_set((string) ($configData['app']['timezone'] ?? 'America/New_York'));

$container = new Container();
$container->instance(ContainerInterface::class, $container);
$container->instance(ConfigInterface::class, new ConfigRepository($configData));

$container->singleton(LoggerInterface::class, static function (ContainerInterface $c): LoggerInterface {
    /** @var ConfigInterface $config */
    $config = $c->get(ConfigInterface::class);
    return new FileLogger((string) $config->get('app.log_path'));
});

$container->singleton(DatabaseConnectionInterface::class, static function (ContainerInterface $c): DatabaseConnectionInterface {
    /** @var ConfigInterface $config */
    $config = $c->get(ConfigInterface::class);
    /** @var array{host: string, port: int, database: string, username: string, password: string, schema: string, sslmode: string} $dbConfig */
    $dbConfig = $config->get('database');
    return new PostgresConnection($dbConfig);
});

$container->singleton(ClinicalRepositoryInterface::class, static function (ContainerInterface $c): ClinicalRepositoryInterface {
    return new PostgresClinicalRepository($c->get(DatabaseConnectionInterface::class));
});

// Phase II: Subprocess Runner & Python ML Engine Bindings
$container->singleton(ProcessRunnerInterface::class, static fn (): ProcessRunnerInterface => new ProcOpenProcessRunner());

$container->singleton(InferenceEngineInterface::class, static function (ContainerInterface $c): InferenceEngineInterface {
    /** @var ConfigInterface $config */
    $config = $c->get(ConfigInterface::class);

    return new PythonCliInferenceEngine(
        runner: $c->get(ProcessRunnerInterface::class),
        logger: $c->get(LoggerInterface::class),
        pythonBinary: (string) $config->get('ml.python_bin'),
        mlDirectory: (string) $config->get('ml.ml_dir'),
        dataDirectory: (string) $config->get('ml.data_dir'),
        timeoutSeconds: (int) $config->get('ml.timeout_seconds', 90)
    );
});

$container->singleton(PipelineOrchestratorInterface::class, static function (ContainerInterface $c): PipelineOrchestratorInterface {
    /** @var ConfigInterface $config */
    $config = $c->get(ConfigInterface::class);

    return new PythonPipelineOrchestrator(
        runner: $c->get(ProcessRunnerInterface::class),
        logger: $c->get(LoggerInterface::class),
        pythonBinary: (string) $config->get('ml.python_bin'),
        mlDirectory: (string) $config->get('ml.ml_dir'),
        dataDirectory: (string) $config->get('ml.data_dir'),
        trainingTimeoutSeconds: max(300, (int) $config->get('ml.timeout_seconds', 90))
    );
});

$container->singleton(ViewRenderer::class, static fn (): ViewRenderer => new ViewRenderer($basePath . '/views'));

$router = new Router($container);

// Web Frontend
$router->get('/', [DashboardController::class, 'index']);

// System & Analytics APIs
$router->get('/api/health', [HealthController::class, 'status']);
$router->get('/api/analytics/overview', [AnalyticsController::class, 'overview']);
$router->get('/api/analytics/kpis', [AnalyticsController::class, 'kpis']);
$router->get('/api/analytics/readmission-windows', [AnalyticsController::class, 'readmissionWindows']);
$router->get('/api/analytics/cohorts', [AnalyticsController::class, 'cohorts']);
$router->get('/api/analytics/model-evaluation', [AnalyticsController::class, 'modelEvaluation']);
$router->get('/api/analytics/predictions', [AnalyticsController::class, 'recentPredictions']);
$router->get('/api/reports/predictions.csv', [AnalyticsController::class, 'exportCsv']);

// Inference & Pipeline APIs
$router->post('/api/predictions', [PredictionController::class, 'predictSingle']);
$router->post('/api/predictions/batch', [PredictionController::class, 'predictBatch']);
$router->get('/api/patients/{patientId}/predictions', [PredictionController::class, 'patientHistory']);
$router->post('/api/pipeline/retrain', [PredictionController::class, 'retrainPipeline']);

$container->singleton(InferenceEngineInterface::class, static function (ContainerInterface $c): InferenceEngineInterface {
    /** @var ConfigInterface $config */
    $config = $c->get(ConfigInterface::class);
    $driver = strtolower((string) $config->get('ml.driver', 'cli'));

    if ($driver === 'fastapi') {
        return new FastApiInferenceEngine(
            logger: $c->get(LoggerInterface::class),
            baseUrl: (string) $config->get('ml.fastapi_url', 'http://127.0.0.1:8001'),
            timeoutSeconds: (int) $config->get('ml.timeout_seconds', 30)
        );
    }

    return new PythonCliInferenceEngine(
        runner: $c->get(ProcessRunnerInterface::class),
        logger: $c->get(LoggerInterface::class),
        pythonBinary: (string) $config->get('ml.python_bin'),
        mlDirectory: (string) $config->get('ml.ml_dir'),
        dataDirectory: (string) $config->get('ml.data_dir'),
        timeoutSeconds: (int) $config->get('ml.timeout_seconds', 90)
    );
});

// Add Prometheus route to $router:
$router->get('/api/metrics', [MetricsController::class, 'prometheus']);

// Public HHS/CDC reference data (benchmarks only). Network access happens solely in external:sync.
$container->singleton(HttpClientInterface::class, static function (ContainerInterface $c): HttpClientInterface {
    /** @var ConfigInterface $config */
    $config = $c->get(ConfigInterface::class);
    return new CurlHttpClient(
        allowedHosts: (array) $config->get('external.allowed_hosts', []),
        timeoutSeconds: (int) $config->get('external.timeout_seconds', 60)
    );
});

$container->singleton(ExternalDataRepositoryInterface::class, static function (ContainerInterface $c): ExternalDataRepositoryInterface {
    return new PostgresExternalDataRepository($c->get(DatabaseConnectionInterface::class));
});

$container->singleton(ExternalDataSyncService::class, static function (ContainerInterface $c): ExternalDataSyncService {
    /** @var ConfigInterface $config */
    $config = $c->get(ConfigInterface::class);
    $http = $c->get(HttpClientInterface::class);
    $repository = $c->get(ExternalDataRepositoryInterface::class);

    return new ExternalDataSyncService(
        importers: [
            new CmsHrrpImporter($http, $repository, (array) $config->get('external.cms_hrrp')),
            new CdcPlacesImporter($http, $repository, (array) $config->get('external.cdc_places')),
        ],
        repository: $repository,
        logger: $c->get(LoggerInterface::class)
    );
});

$router->get('/api/benchmarks/readmissions', [BenchmarkController::class, 'readmissions']);
$router->get('/api/benchmarks/population', [BenchmarkController::class, 'population']);
$router->get('/api/benchmarks/status', [BenchmarkController::class, 'status']);

// Notifications (derived on demand) and the admin console (guarded for every method; see AdminAccessGuard)
$router->get('/api/alerts', [AlertController::class, 'index']);
$router->get('/admin', [AdminController::class, 'page']);
$router->post('/admin/login', [AdminController::class, 'login']);
$router->post('/admin/logout', [AdminController::class, 'logout']);
$router->get('/api/admin/overview', [AdminController::class, 'overview']);
$router->get('/api/admin/alerts', [AdminController::class, 'alerts']);
$router->get('/api/admin/logs', [AdminController::class, 'logs']);
$router->post('/api/admin/retrain', [AdminController::class, 'retrain']);

return new Application($container, $router);
