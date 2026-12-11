<?php
// src/Http/Controller/HealthController.php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Contracts\ConfigInterface;
use App\Contracts\DatabaseConnectionInterface;
use App\Http\JsonResponse;
use App\Http\Request;

final readonly class HealthController
{
    public function __construct(
        private ConfigInterface $config,
        private DatabaseConnectionInterface $db
    ) {}

    public function status(Request $request): JsonResponse
    {
        $pythonBin = (string) $this->config->get('ml.python_bin', '');
        $dbHealthy = $this->db->ping();

        $healthy = $dbHealthy && is_executable($pythonBin);

        return new JsonResponse([
            'status'      => $healthy ? 'ok' : 'degraded',
            'application' => $this->config->get('app.name'),
            'environment' => $this->config->get('app.env'),
            'checks'      => [
                'php_version'       => PHP_VERSION,
                'postgres_database' => $dbHealthy ? 'connected' : 'unreachable',
                'ml_driver'         => $this->config->get('ml.driver'),
                'python_executable' => is_executable($pythonBin),
            ],
        ], $healthy ? 200 : 503);
    }
}
