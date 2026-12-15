<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Droost\Cockpit\Entity\Project;

/**
 * That something changed, for the pages to be told.
 *
 * A row names a project (or none, for a seat of every project) and a topic,
 * the kind of thing that changed, and never what it was. It is written once
 * the change is kept, by whichever process kept it: the web server, the
 * desktop app's `cockpit mcp`, or the watch. The database is the one thing
 * those share. The highest id is the cursor: a page rendered at a cursor
 * asks what came after it.
 *
 * It is read and written with DBAL only, so a stream held for many seconds
 * sees each row as it comes and not the entity manager's memory of it.
 */
final class Changes {

  /**
   * The topics, apart from one session's journal (journal:<its id>).
   */
  public const TOPICS = ['tickets', 'runs', 'questions', 'agents', 'sessions'];

  /**
   * How long a row is kept, in seconds.
   */
  public const KEEP = 3600;

  public function __construct(private readonly Unit $unit) {}

  /**
   * Whether a topic is one the cockpit tells.
   */
  public static function isTopic(string $topic): bool {
    return in_array($topic, self::TOPICS, TRUE) || preg_match('/^journal:[1-9][0-9]{0,18}$/', $topic) === 1;
  }

  /**
   * Notes that something changed, and forgets what is older than an hour.
   *
   * @param \Droost\Cockpit\Entity\Project|null $project
   *   The project it is in; NULL for a seat of every project.
   * @param string $topic
   *   The kind of thing: one of TOPICS, or journal:<a session's id>.
   */
  public function note(?Project $project, string $topic): void {
    if (!self::isTopic($topic)) {
      return;
    }
    $connection = $this->connection();
    $now = time();
    $connection->insert('changes', [
      'project_id' => $project?->id,
      'topic' => $topic,
      'at' => gmdate('Y-m-d H:i:s', $now),
    ]);
    $connection->executeStatement('DELETE FROM changes WHERE at < ?', [gmdate('Y-m-d H:i:s', $now - self::KEEP)]);
  }

  /**
   * The cursor now: the highest id, 0 when there is none.
   */
  public function cursor(): int {
    $top = $this->connection()->fetchOne('SELECT MAX(id) FROM changes');
    return is_numeric($top) ? (int) $top : 0;
  }

  /**
   * The topics that changed after a cursor, among some projects.
   *
   * A removed project's rows are told to nobody. A cursor ahead of the
   * table's (the table was emptied) is taken as the table's.
   *
   * @param int $cursor
   *   What the asker has seen up to.
   * @param list<int>|null $projectIds
   *   The projects to tell of; NULL for every project.
   * @param bool $unbound
   *   Whether to tell of rows bound to no project as well.
   * @param list<string> $topics
   *   The topics asked for.
   *
   * @return array{topics: list<string>, cursor: int}
   *   The distinct topics found, in the order asked for, and the cursor
   *   they were looked for up to.
   */
  public function since(int $cursor, ?array $projectIds, bool $unbound, array $topics): array {
    $top = $this->cursor();
    $within = [];
    $params = [$cursor, $top, $topics];
    $types = [ParameterType::INTEGER, ParameterType::INTEGER, ArrayParameterType::STRING];
    if ($projectIds === NULL) {
      $within[] = 'c.project_id IS NOT NULL';
    }
    elseif ($projectIds !== []) {
      $within[] = 'c.project_id IN (?)';
      $params[] = $projectIds;
      $types[] = ArrayParameterType::INTEGER;
    }
    if ($unbound) {
      $within[] = 'c.project_id IS NULL';
    }
    if ($cursor >= $top || $topics === [] || $within === []) {
      return ['topics' => [], 'cursor' => $top];
    }
    $found = array_map(static fn (mixed $topic): string => is_string($topic) ? $topic : '', $this->connection()->fetchFirstColumn(
      'SELECT DISTINCT c.topic FROM changes c LEFT JOIN projects p ON p.id = c.project_id'
      . ' WHERE c.id > ? AND c.id <= ? AND c.topic IN (?) AND (c.project_id IS NULL OR p.removed_at IS NULL)'
      . ' AND (' . implode(' OR ', $within) . ')',
      $params,
      $types,
    ));
    return ['topics' => array_values(array_intersect($topics, $found)), 'cursor' => $top];
  }

  /**
   * The database connection.
   */
  private function connection(): Connection {
    return $this->unit->em->getConnection();
  }

}
