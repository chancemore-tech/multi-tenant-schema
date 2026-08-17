<?php

declare(strict_types=1);

namespace Clinic;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Thin PDO wrapper.
 *
 * Deliberately small: it holds one connection, exposes prepared-statement
 * helpers, and does nothing clever. Every query in this application goes
 * through here so that parameter binding is never optional.
 */
final class Database
{
    private static ?PDO $connection = null;

    public static function connect(array $config): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'],
            $config['port'],
            $config['name']
        );

        try {
            self::$connection = new PDO($dsn, $config['user'], $config['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Real prepared statements, not driver-side emulation. Emulation
                // silently converts parameters to strings, which breaks LIMIT
                // clauses and weakens the injection guarantee.
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            // The caller gets a safe message; the detail goes to the log only.
            error_log('Database connection failed: ' . $e->getMessage());
            throw new RuntimeException('Database unavailable', 0, $e);
        }

        return self::$connection;
    }

    /** Run a query and return all rows. */
    public static function select(string $sql, array $params = []): array
    {
        $statement = self::$connection->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    /** Run a query and return the first row, or null. */
    public static function selectOne(string $sql, array $params = []): ?array
    {
        $rows = self::select($sql, $params);

        return $rows[0] ?? null;
    }

    /** Run an INSERT/UPDATE/DELETE and return the affected row count. */
    public static function execute(string $sql, array $params = []): int
    {
        $statement = self::$connection->prepare($sql);
        $statement->execute($params);

        return $statement->rowCount();
    }

    public static function lastInsertId(): int
    {
        return (int) self::$connection->lastInsertId();
    }

    public static function beginTransaction(): void
    {
        self::$connection->beginTransaction();
    }

    public static function commit(): void
    {
        self::$connection->commit();
    }

    public static function rollBack(): void
    {
        if (self::$connection->inTransaction()) {
            self::$connection->rollBack();
        }
    }
}
