<?php

declare(strict_types=1);

namespace Conges\Database;

use Conges\Config;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Accès PDO avec requêtes préparées uniquement. Fonctionne avec SQLite
 * (démonstration, tests) et MySQL/MariaDB (production) : les requêtes de
 * l'application évitent les fonctions SQL propres à un moteur.
 */
final class Db
{
    private int $depth = 0;

    public function __construct(public readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        if ($this->driver() === 'sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys = ON');
            $this->pdo->exec('PRAGMA busy_timeout = 3000');
        } else {
            $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        }
    }

    public static function connect(Config $config): self
    {
        $dsn = $config->string('db.dsn');
        if (str_starts_with($dsn, 'sqlite:')) {
            $path = substr($dsn, 7);
            if ($path !== ':memory:' && !is_dir(dirname($path))) {
                mkdir(dirname($path), 0775, true);
            }
        }
        $user = $config->get('db.user');
        $password = $config->get('db.password');

        return new self(new PDO($dsn, is_string($user) ? $user : null, is_string($password) ? $password : null));
    }

    public static function memory(): self
    {
        return new self(new PDO('sqlite::memory:'));
    }

    public function driver(): string
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    /** @param array<int|string, mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $name = is_int($key) ? $key + 1 : ':' . ltrim($key, ':');
            $type = match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $statement->bindValue($name, is_bool($value) ? (int) $value : $value, $type);
        }
        $statement->execute();

        return $statement;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function all(string $sql, array $params = []): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->run($sql, $params)->fetchAll();

        return $rows;
    }

    /** @param array<int|string, mixed> $params */
    public function value(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /** @param array<string, mixed> $row */
    public function insert(string $table, array $row): int
    {
        $columns = array_keys($row);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $columns),
            implode(', ', array_map(static fn (string $c): string => ':' . $c, $columns)),
        );
        $this->run($sql, $row);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $params
     */
    public function update(string $table, array $row, string $where, array $params = []): int
    {
        $assignments = [];
        $bound = [];
        foreach ($row as $column => $value) {
            $assignments[] = $column . ' = :set_' . $column;
            $bound['set_' . $column] = $value;
        }
        $sql = sprintf('UPDATE %s SET %s WHERE %s', $table, implode(', ', $assignments), $where);

        return $this->run($sql, $bound + $params)->rowCount();
    }

    /**
     * Transaction imbriquable : seul l'appel le plus externe valide ou annule.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        if ($this->depth === 0) {
            $this->pdo->beginTransaction();
        }
        $this->depth++;
        try {
            $result = $work();
            $this->depth--;
            if ($this->depth === 0) {
                $this->pdo->commit();
            }

            return $result;
        } catch (Throwable $e) {
            $this->depth--;
            if ($this->depth === 0 && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Crée les tables à partir de database/schema.{sqlite|mysql}.sql. */
    public function installSchema(string $databaseDir): void
    {
        $file = $databaseDir . '/schema.' . ($this->driver() === 'sqlite' ? 'sqlite' : 'mysql') . '.sql';
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException('Schéma introuvable : ' . $file);
        }
        foreach (self::statements($sql) as $statement) {
            $this->pdo->exec($statement);
        }
    }

    /** Supprime toutes les tables de l'application (réinstallation de la démonstration). */
    public function dropSchema(): void
    {
        $tables = ['login_attempts', 'holidays', 'notifications', 'balance_ledger', 'audit_log', 'leave_requests'];
        if ($this->driver() === 'sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys = OFF');
            foreach ([...$tables, 'users', 'services', 'departments'] as $table) {
                $this->pdo->exec('DROP TABLE IF EXISTS ' . $table);
            }
            $this->pdo->exec('PRAGMA foreign_keys = ON');

            return;
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ([...$tables, 'users', 'services', 'departments'] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS ' . $table);
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    public function hasSchema(): bool
    {
        try {
            $this->pdo->query('SELECT 1 FROM users LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return list<string> */
    private static function statements(string $sql): array
    {
        $lines = array_filter(
            explode("\n", str_replace("\r", '', $sql)),
            static fn (string $line): bool => !str_starts_with(ltrim($line), '--'),
        );
        $parts = array_map('trim', explode(";\n", implode("\n", $lines) . "\n"));

        return array_values(array_filter($parts, static fn (string $s): bool => $s !== ''));
    }
}
