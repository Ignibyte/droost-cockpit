<?php

declare(strict_types=1);

namespace Droost\Cockpit\Db;

/**
 * Brings the database to the schema this code expects.
 *
 * Each file in migrations/ runs once, in name order, and is recorded in
 * `migrations`. MySQL commits a CREATE TABLE as it runs, so a file that
 * fails half way is not undone: it is reported, and not recorded.
 */
final class Migrator {

  public function __construct(
    private readonly Database $db,
    private readonly string $directory,
  ) {}

  /**
   * Runs what has not run.
   *
   * @return list<string>
   *   The files it ran.
   */
  public function migrate(): array {
    $this->db->run('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) NOT NULL, ran_at DATETIME NOT NULL, PRIMARY KEY (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $ran = [];
    foreach ($this->pending() as $name) {
      $sql = (string) file_get_contents($this->directory . '/' . $name);
      foreach (self::statements($sql) as $statement) {
        $this->db->run($statement);
      }
      $this->db->run('INSERT INTO migrations (name, ran_at) VALUES (?, ?)', [$name, Database::now()]);
      $ran[] = $name;
    }
    return $ran;
  }

  /**
   * The files that have not run, in order.
   *
   * @return list<string>
   *   Their names.
   */
  public function pending(): array {
    $done = [];
    try {
      foreach ($this->db->all('SELECT name FROM migrations') as $row) {
        $done[(string) $row['name']] = TRUE;
      }
    }
    catch (\PDOException) {
      // No table yet: nothing has run.
    }
    $files = glob($this->directory . '/*.sql');
    $names = array_map('basename', $files === FALSE ? [] : $files);
    sort($names);
    return array_values(array_filter($names, static fn (string $name): bool => !isset($done[$name])));
  }

  /**
   * A migration file's statements, comments removed.
   *
   * The files hold DDL only, so a semicolon at a line's end ends a statement.
   *
   * @return list<string>
   *   The statements.
   */
  public static function statements(string $sql): array {
    $lines = [];
    foreach (explode("\n", $sql) as $line) {
      if (!str_starts_with(ltrim($line), '--')) {
        $lines[] = $line;
      }
    }
    $statements = [];
    foreach (preg_split('/;\s*(\n|$)/', implode("\n", $lines)) ?: [] as $statement) {
      if (trim($statement) !== '') {
        $statements[] = trim($statement);
      }
    }
    return $statements;
  }

}
