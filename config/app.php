<?php
// config/app.php
declare(strict_types=1);

use App\Config\EnvLoader;

return [
    'name'     => EnvLoader::get('APP_NAME', 'DHHS Clinical Prediction System'),
    'env'      => EnvLoader::get('APP_ENV', 'production'),
    'debug'    => filter_var(EnvLoader::get('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN),
    'timezone' => EnvLoader::get('APP_TIMEZONE', 'America/New_York'),
    'api_key'  => EnvLoader::get('API_AUTH_KEY', ''),
    'log_path' => dirname(__DIR__) . '/storage/logs/app.log',
];
