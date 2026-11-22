<?php

declare(strict_types=1);

namespace Droost\Cockpit\Db;

/**
 * The cockpit's database: PDO with typed rows and nested transactions.
 */
final class Database {

  /**
   * How deep the open transaction is nested.
   */
  private int $depth = 0;

  public function __construct(private readonly \PDO $pdo) {
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
    $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, FALSE);
    $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, FALSE);
  }

  /**
   * Connects to a MySQL or MariaDB server.
   */
  public static function connect(string $dsn, string $user, string $password): self {
    $pdo = new \PDO($dsn, $user, $password);
    $db = new self($pdo);
    // Times are stored and compared in UTC, whatever the server's zone is.
    $db->run("SET time_zone = '+00:00'");
    return $db;
  }

  /**
   * Runs a statement.
   *
   * @param string $sql
   *   The statement, with `?` or `:name` placeholders.
   * @param array<int|string, scalar|null> $params
   *   Their values.
   *
   * @return int
   *   The number of rows it changed.
   */
  public function run(string $sql, array $params = []): int {
    return $this->statement($sql, $params)->rowCount();
  }

  /**
   * Every row a query answers.
   *
   * @param string $sql
   *   The query.
   * @param array<int|string, scalar|null> $params
   *   Its values.
   *
   * @return list<array<string, scalar|null>>
   *   The rows.
   */
  public function all(string $sql, array $params = []): array {
    $rows = [];
    foreach ($this->statement($sql, $params)->fetchAll() as $row) {
      $rows[] = self::row($row);
    }
    return $rows;
  }

  /**
   * The first row a query answers.
   *
   * @param string $sql
   *   The query.
   * @param array<int|string, scalar|null> $params
   *   Its values.
   *
   * @return array<string, scalar|null>|null
   *   The row, or NULL when there is none.
   */
  public function one(string $sql, array $params = []): ?array {
    $row = $this->statement($sql, $params)->fetch();
    return is_array($row) ? self::row($row) : NULL;
  }

  /**
   * The first column of the first row.
   *
   * @param string $sql
   *   The query.
   * @param array<int|string, scalar|null> $params
   *   Its values.
   *
   * @return scalar|null
   *   The value, or NULL when there is no row.
   */
  public function value(string $sql, array $params = []): int|float|string|bool|null {
    $row = $this->one($sql, $params);
    if ($row === NULL) {
      return NULL;
    }
    $first = reset($row);
    return $first === FALSE && $row === [] ? NULL : $first;
  }

  /**
   * Inserts a row and answers its id.
   *
   * @param string $table
   *   The table.
   * @param array<string, scalar|null> $values
   *   Column => value.
   */
  public function insert(string $table, array $values): int {
    $columns = array_keys($values);
    $sql = sprintf(
      'INSERT INTO %s (%s) VALUES (%s)',
      $table,
      implode(', ', $columns),
      implode(', ', array_map(static fn (string $c): string => ':' . $c, $columns)),
    );
    $this->run($sql, $values);
    return (int) $this->pdo->lastInsertId();
  }

  /**
   * Runs a function inside a transaction, rolling back when it throws.
   *
   * Nested calls join the outer transaction.
   *
   * @template T
   *
   * @param callable(): T $work
   *   The work.
   *
   * @return T
   *   What the work answers.
   */
  public function transaction(callable $work): mixed {
    if ($this->depth === 0) {
      $this->pdo->beginTransaction();
    }
    $this->depth++;
    try {
      $result = $work();
    }
    catch (\Throwable $e) {
      $this->depth--;
      if ($this->depth === 0 && $this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }
    $this->depth--;
    if ($this->depth === 0 && $this->pdo->inTransaction()) {
      $this->pdo->commit();
    }
    return $result;
  }

  /**
   * The time now, UTC, as the tables store it.
   */
  public static function now(): string {
    return gmdate('Y-m-d H:i:s');
  }

  /**
   * Prepares and executes.
   *
   * @param string $sql
   *   The statement.
   * @param array<int|string, scalar|null> $params
   *   Its values.
   */
  private function statement(string $sql, array $params): \PDOStatement {
    $statement = $this->pdo->prepare($sql);
    foreach ($params as $key => $value) {
      $type = match (TRUE) {
        is_int($value) => \PDO::PARAM_INT,
        is_bool($value) => \PDO::PARAM_BOOL,
        $value === NULL => \PDO::PARAM_NULL,
        default => \PDO::PARAM_STR,
      };
      $statement->bindValue(is_int($key) ? $key + 1 : ':' . ltrim($key, ':'), is_float($value) ? (string) $value : $value, $type);
    }
    $statement->execute();
    return $statement;
  }

  /**
   * A fetched row with its types stated.
   *
   * @param mixed $row
   *   What PDO fetched.
   *
   * @return array<string, scalar|null>
   *   The row.
   */
  private static function row(mixed $row): array {
    $typed = [];
    foreach (is_array($row) ? $row : [] as $column => $value) {
      $typed[(string) $column] = is_scalar($value) ? $value : NULL;
    }
    return $typed;
  }

}
