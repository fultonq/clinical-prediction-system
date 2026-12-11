<?php
// config/ml.php
declare(strict_types=1);

use App\Config\EnvLoader;

return [
    // 'cli' for Phase II Python CLI wrapper; 'fastapi' for Phase VIII microservice
    'driver'          => EnvLoader::get('ML_DRIVER', 'cli'),
    'python_bin'      => EnvLoader::get('ML_PYTHON_BIN', dirname(__DIR__) . '/.venv/bin/python3'),
    'ml_dir'          => dirname(__DIR__) . '/ml',
    'data_dir'        => dirname(__DIR__) . '/data',
    'timeout_seconds' => (int) EnvLoader::get('ML_TIMEOUT_SECONDS', 90),
    'fastapi_url'     => EnvLoader::get('ML_FASTAPI_URL', 'http://127.0.0.1:8001'),
];
