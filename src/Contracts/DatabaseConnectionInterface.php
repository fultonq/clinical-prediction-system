<?php

declare(strict_types=1);

namespace App\Contracts;

use PDO;

interface DatabaseConnectionInterface
{
    public function pdo(): PDO;

    /**
     * @param array<string|int, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array;

    /**
     * @param array<string|int, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array;

    /**
     * @param array<string|int, mixed> $params
     */
    public function execute(string $sql, array $params = []): int;

    public function lastInsertId(?string $sequenceName = null): string;

    /**
     * @template T
     * @param callable(DatabaseConnectionInterface): T $callback
     * @return T
     */
    public function transactional(callable $callback): mixed;

    public function ping(): bool;
}
