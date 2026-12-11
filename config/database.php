<?php
// config/database.php
declare(strict_types=1);

use App\Config\EnvLoader;

return [
    'driver'   => 'pgsql',
    'host'     => EnvLoader::get('DB_HOST', '127.0.0.1'),
    'port'     => (int) EnvLoader::get('DB_PORT', 5432),
    'database' => EnvLoader::get('DB_DATABASE', 'dhhs_clinical'),
    'username' => EnvLoader::get('DB_USERNAME', 'dhhs_app'),
    'password' => (string) EnvLoader::get('DB_PASSWORD', ''),
    'schema'   => EnvLoader::get('DB_SCHEMA', 'public'),
    'sslmode'  => EnvLoader::get('DB_SSLMODE', 'prefer'),
];
