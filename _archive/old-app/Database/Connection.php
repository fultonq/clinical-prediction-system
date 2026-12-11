<?php

declare(strict_types=1);

namespace App\Database;

use PDO;

final class Connection
{
    private static ?PDO $instance = null;

    private function __construct() {}

    /**
     * @param array{dsn: string, user: string, pass: string} $config
     */
    public static function getInstance(array $config): PDO
    {
        if (self::$instance === null) {
            self::$instance = new PDO(
                $config['dsn'],
                $config['user'],
                $config['pass'],
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        }

        return self::$instance;
    }
}