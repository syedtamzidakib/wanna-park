<?php
/**
 * PDO wrapper. Every query in Wanna Park goes through prepared statements here,
 * which protects against SQL injection.
 */
declare(strict_types=1);

final class Database
{
    private static ?PDO $pdo = null;
    private static ?array $override = null;

    /** Used by the test-suite to point at a separate database. */
    public static function useConfig(array $config): void
    {
        self::$override = $config;
        self::$pdo = null;
    }

    public static function config(): array
    {
        return self::$override ?? require WP_ROOT . '/config/database.php';
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = self::config();
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], (int) $c['port'], $c['database'], $c['charset'] ?? 'utf8mb4');
            self::$pdo = new PDO($dsn, $c['username'], $c['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
            // Keep MySQL's NOW() in the same time zone as PHP (Asia/Dhaka = +06:00).
            $offset = (new DateTimeImmutable('now'))->format('P');
            self::$pdo->exec("SET time_zone = '{$offset}'");
            self::$pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        }
        return self::$pdo;
    }

    public static function disconnect(): void
    {
        self::$pdo = null;
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        foreach ($params as $key => $value) {
            $param = is_int($key) ? $key + 1 : (strpos((string) $key, ':') === 0 ? $key : ':' . $key);
            $type = is_int($value) ? PDO::PARAM_INT : (is_bool($value) ? PDO::PARAM_BOOL : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
            $stmt->bindValue($param, $value, $type);
        }
        $stmt->execute();
        return $stmt;
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /** @return mixed first column of first row, or null */
    public static function value(string $sql, array $params = [])
    {
        $v = self::query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function column(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Insert an associative array; returns the new id. Column names are code-controlled only. */
    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $table,
            implode(', ', array_map(static fn ($c) => "`{$c}`", $cols)),
            implode(', ', array_map(static fn ($c) => ":{$c}", $cols))
        );
        self::query($sql, $data);
        return (int) self::pdo()->lastInsertId();
    }

    /** $where is either a SQL string with its own params, or ['col' => value, ...] joined with AND. */
    public static function update(string $table, array $data, $where, array $whereParams = []): int
    {
        if (is_array($where)) {
            $parts = [];
            foreach ($where as $col => $val) {
                $parts[] = "`{$col}` = :w_{$col}";
                $whereParams["w_{$col}"] = $val;
            }
            $where = implode(' AND ', $parts);
        }
        $set = [];
        $params = [];
        foreach ($data as $col => $val) {
            $set[] = "`{$col}` = :set_{$col}";
            $params["set_{$col}"] = $val;
        }
        $sql = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $set), $where);
        return self::query($sql, array_merge($params, $whereParams))->rowCount();
    }

    /**
     * Run $fn inside a transaction. Rolls back on any exception and re-throws it.
     * Nested calls join the outer transaction.
     */
    public static function transaction(callable $fn)
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
