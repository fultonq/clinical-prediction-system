<?php

declare(strict_types=1);

namespace App\Database;

use App\Contracts\DatabaseConnectionInterface;
use PDO;
use PDOException;
use Throwable;

final class PostgresConnection implements DatabaseConnectionInterface
{
    private ?PDO $pdo = null;

    /**
     * @param array{
     *   host: string,
     *   port: int,
     *   database: string,
     *   username: string,
     *   password: string,
     *   schema?: string,
     *   sslmode?: string
     * } $config
     */
    public function __construct(
        private readonly array $config
    ) {}

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $sslMode = $this->config['sslmode'] ?? 'prefer';
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $this->config['host'],
            $this->config['port'],
            $this->config['database'],
            $sslMode
        );

        try {
            $this->pdo = new PDO(
                $dsn,
                $this->config['username'],
                $this->config['password'],
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );

            $schema = $this->config['schema'] ?? 'public';
            if ($schema !== 'public' && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $schema) === 1) {
                $this->pdo->exec("SET search_path TO {$schema}, public");
            }

            return $this->pdo;
        } catch (PDOException $e) {
            throw new DatabaseException('PostgreSQL connection failed: ' . $e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        try {
            $stmt = $this->pdo()->prepare($sql);
            $stmt->execute($params);
            /** @var list<array<string, mixed>> $rows */
            $rows = $stmt->fetchAll();
            return $rows;
        } catch (PDOException $e) {
            throw new DatabaseException('Database query failed: ' . $e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        try {
            $stmt = $this->pdo()->prepare($sql);
            $stmt->execute($params);
            /** @var array<string, mixed>|false $row */
            $row = $stmt->fetch();
            return $row === false ? null : $row;
        } catch (PDOException $e) {
            throw new DatabaseException('Database single-row query failed: ' . $e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    public function execute(string $sql, array $params = []): int
    {
        try {
            $stmt = $this->pdo()->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            throw new DatabaseException('Database write failed: ' . $e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    public function lastInsertId(?string $sequenceName = null): string
    {
        return (string) $this->pdo()->lastInsertId($sequenceName);
    }

    public function transactional(callable $callback): mixed
    {
        $pdo = $this->pdo();
        $startedTransaction = !$pdo->inTransaction();

        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $result = $callback($this);

            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }

            return $result;
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function ping(): bool
    {
        try {
            $row = $this->fetchOne('SELECT 1 AS alive');
            return isset($row['alive']) && (int) $row['alive'] === 1;
        } catch (Throwable) {
            return false;
        }
    }
}
