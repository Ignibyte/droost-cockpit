<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Db\Database;

/**
 * What the seats know, shared: the cockpit's memory across agents.
 *
 * Two kinds of thing. An entry is something a seat wrote down: a fact about
 * a project, a decision and its reason, a runbook, a note. A document is a
 * project's own file as it last sent it: AGENTS.md, its droost wiki, its
 * lever file. An entry is never rewritten by another seat: a newer one
 * supersedes it, and both stay.
 */
final class Knowledge {

  public const KINDS = ['fact', 'decision', 'runbook', 'note', 'spec'];

  public function __construct(private readonly Database $db) {}

  /**
   * Writes an entry down.
   *
   * @param int|null $projectId
   *   The project it is about, or NULL for every project.
   * @param string $kind
   *   One of KINDS.
   * @param string $title
   *   One line.
   * @param string $body
   *   The entry.
   * @param string $tags
   *   Words to find it by, comma-separated.
   * @param string $author
   *   The seat that wrote it.
   * @param int|null $supersedes
   *   An entry this one replaces.
   *
   * @return array<string, mixed>
   *   The entry.
   */
  public function add(?int $projectId, string $kind, string $title, string $body, string $tags, string $author, ?int $supersedes = NULL): array {
    if (!in_array($kind, self::KINDS, TRUE)) {
      throw CockpitError::invalid(sprintf('an entry is a %s, not "%s".', implode(', ', self::KINDS), $kind));
    }
    if (trim($title) === '' || trim($body) === '') {
      throw CockpitError::invalid('an entry needs a title and a body.');
    }
    $id = $this->db->transaction(function () use ($projectId, $kind, $title, $body, $tags, $author, $supersedes): int {
      $now = Database::now();
      if ($supersedes !== NULL) {
        $old = $this->db->one('SELECT id, project_id, superseded_by FROM knowledge WHERE id = ?', [$supersedes]);
        if ($old === NULL) {
          throw CockpitError::notFound(sprintf('no entry %d to supersede.', $supersedes));
        }
        if ($old['superseded_by'] !== NULL) {
          throw CockpitError::conflict(sprintf('entry %d was already superseded, by %d.', $supersedes, (int) $old['superseded_by']));
        }
      }
      $id = $this->db->insert('knowledge', [
        'project_id' => $projectId,
        'kind' => $kind,
        'title' => mb_substr(trim($title), 0, 255),
        'body' => trim($body),
        'tags' => mb_substr(implode(', ', array_filter(array_map('trim', explode(',', strtolower($tags))))), 0, 255),
        'author' => $author,
        'created_at' => $now,
        'updated_at' => $now,
      ]);
      if ($supersedes !== NULL) {
        $this->db->run('UPDATE knowledge SET superseded_by = ?, updated_at = ? WHERE id = ?', [$id, $now, $supersedes]);
      }
      return $id;
    });
    return $this->get($id);
  }

  /**
   * One entry, whole.
   *
   * @return array<string, mixed>
   *   The entry.
   */
  public function get(int $id): array {
    $row = $this->db->one('SELECT k.*, p.slug AS project FROM knowledge k LEFT JOIN projects p ON p.id = k.project_id WHERE k.id = ?', [$id]);
    if ($row === NULL) {
      throw CockpitError::notFound(sprintf('no entry %d.', $id));
    }
    return self::entry($row, TRUE);
  }

  /**
   * Finds entries and documents by their words.
   *
   * @param string $query
   *   The words, or '' for the latest entries.
   * @param int|null $projectId
   *   One project (its own and the cockpit-wide entries), or NULL for all.
   * @param string|null $kind
   *   One kind of entry, or `document` for documents only.
   * @param int $limit
   *   At most this many.
   *
   * @return list<array<string, mixed>>
   *   What was found, each with an excerpt; entries that were superseded are
   *   left out.
   */
  public function search(string $query, ?int $projectId = NULL, ?string $kind = NULL, int $limit = 20): array {
    $query = trim($query);
    $limit = max(1, min(100, $limit));
    $found = [];
    if ($kind !== 'document') {
      $where = ['k.superseded_by IS NULL'];
      $params = [];
      if ($projectId !== NULL) {
        $where[] = '(k.project_id = :project OR k.project_id IS NULL)';
        $params['project'] = $projectId;
      }
      if ($kind !== NULL && $kind !== '') {
        $where[] = 'k.kind = :kind';
        $params['kind'] = $kind;
      }
      [$match, $order] = self::match($query, ['k.title', 'k.body', 'k.tags'], $params);
      $rows = $this->db->all(
        'SELECT k.*, p.slug AS project FROM knowledge k LEFT JOIN projects p ON p.id = k.project_id WHERE ' . implode(' AND ', array_merge($where, $match))
        . ' ORDER BY ' . $order . 'k.id DESC LIMIT ' . $limit,
        $params,
      );
      foreach ($rows as $row) {
        $found[] = self::entry($row, FALSE, $query);
      }
    }
    if ($query !== '' && ($kind === NULL || $kind === '' || $kind === 'document')) {
      $params = [];
      $where = [];
      if ($projectId !== NULL) {
        $where[] = 'd.project_id = :project';
        $params['project'] = $projectId;
      }
      [$match, $order] = self::match($query, ['d.path', 'd.body'], $params);
      $rows = $this->db->all(
        'SELECT d.path, d.body, d.synced_at, p.slug AS project FROM documents d JOIN projects p ON p.id = d.project_id WHERE ' . implode(' AND ', array_merge($where, $match))
        . ' ORDER BY ' . $order . 'd.path LIMIT ' . $limit,
        $params,
      );
      foreach ($rows as $row) {
        $found[] = [
          'kind' => 'document',
          'project' => (string) $row['project'],
          'path' => (string) $row['path'],
          'excerpt' => self::excerpt((string) $row['body'], $query),
          'synced_at' => (string) $row['synced_at'],
        ];
      }
    }
    return array_slice($found, 0, $limit);
  }

  /**
   * Keeps a project's document as the project now has it.
   *
   * @return bool
   *   Whether it changed.
   */
  public function putDocument(int $projectId, string $path, string $body): bool {
    $path = ltrim(trim($path), '/');
    if ($path === '' || strlen($path) > 255 || str_contains($path, '..')) {
      throw CockpitError::invalid('a document needs its path inside the project.');
    }
    if (strlen($body) > 1048576) {
      throw CockpitError::tooLarge(sprintf('%s is over 1 MiB: the cockpit keeps a project\'s notes, not its files.', $path));
    }
    $sha = hash('sha256', $body);
    if ($this->db->value('SELECT sha FROM documents WHERE project_id = ? AND path = ?', [$projectId, $path]) === $sha) {
      return FALSE;
    }
    $this->db->run(
      'INSERT INTO documents (project_id, path, sha, bytes, body, synced_at) VALUES (?, ?, ?, ?, ?, ?)'
      . ' ON DUPLICATE KEY UPDATE sha = VALUES(sha), bytes = VALUES(bytes), body = VALUES(body), synced_at = VALUES(synced_at)',
      [$projectId, $path, $sha, strlen($body), $body, Database::now()],
    );
    return TRUE;
  }

  /**
   * Forgets the documents a project no longer has.
   *
   * @param int $projectId
   *   The project.
   * @param list<string> $keep
   *   The paths it still has.
   *
   * @return int
   *   How many were forgotten.
   */
  public function pruneDocuments(int $projectId, array $keep): int {
    $removed = 0;
    foreach ($this->db->all('SELECT id, path FROM documents WHERE project_id = ?', [$projectId]) as $row) {
      if (!in_array((string) $row['path'], $keep, TRUE)) {
        $removed += $this->db->run('DELETE FROM documents WHERE id = ?', [(int) $row['id']]);
      }
    }
    return $removed;
  }

  /**
   * The documents a project has sent.
   *
   * @return list<array{path: string, bytes: int, sha: string, synced_at: string}>
   *   Each document, without its text.
   */
  public function documents(int $projectId): array {
    $documents = [];
    foreach ($this->db->all('SELECT path, bytes, sha, synced_at FROM documents WHERE project_id = ? ORDER BY path', [$projectId]) as $row) {
      $documents[] = [
        'path' => (string) $row['path'],
        'bytes' => (int) $row['bytes'],
        'sha' => (string) $row['sha'],
        'synced_at' => (string) $row['synced_at'],
      ];
    }
    return $documents;
  }

  /**
   * One document's text.
   *
   * @return array{path: string, synced_at: string, body: string}
   *   The document.
   */
  public function document(int $projectId, string $path): array {
    $row = $this->db->one('SELECT path, body, synced_at FROM documents WHERE project_id = ? AND path = ?', [
      $projectId,
      ltrim(trim($path), '/'),
    ]);
    if ($row === NULL) {
      throw CockpitError::notFound(sprintf('the project has sent no document %s.', $path));
    }
    return ['path' => (string) $row['path'], 'synced_at' => (string) $row['synced_at'], 'body' => (string) $row['body']];
  }

  /**
   * The WHERE and ORDER BY parts that match a query's words.
   *
   * Words of three letters or more go to the full-text index, which ranks.
   * Anything else is matched as a substring, so a short id or a path still
   * finds its entry.
   *
   * @param string $query
   *   The words.
   * @param list<string> $columns
   *   The columns of the full-text index, first the one a substring match
   *   also reads.
   * @param array<string, scalar|null> $params
   *   The query's values, added to.
   *
   * @return array{0: list<string>, 1: string}
   *   The conditions and the start of the order.
   */
  private static function match(string $query, array $columns, array &$params): array {
    if ($query === '') {
      return [['1 = 1'], ''];
    }
    $like = [];
    foreach ($columns as $i => $column) {
      $like[] = $column . ' LIKE :like' . $i;
      $params['like' . $i] = '%' . addcslashes($query, '%_\\') . '%';
    }
    $words = array_filter(preg_split('/[^\p{L}\p{N}_]+/u', $query) ?: [], static fn (string $word): bool => mb_strlen($word) >= 3);
    if ($words === []) {
      return [['(' . implode(' OR ', $like) . ')'], ''];
    }
    $params['fulltext1'] = implode(' ', $words);
    $params['fulltext2'] = implode(' ', $words);
    $against = 'MATCH(' . implode(', ', $columns) . ') AGAINST (%s IN NATURAL LANGUAGE MODE)';
    return [
      ['(' . sprintf($against, ':fulltext1') . ' OR ' . implode(' OR ', $like) . ')'],
      sprintf($against, ':fulltext2') . ' DESC, ',
    ];
  }

  /**
   * An entry as the cockpit answers it.
   *
   * @param array<string, scalar|null> $row
   *   Its row.
   * @param bool $whole
   *   Whether to give the body, or an excerpt.
   * @param string $query
   *   What the excerpt should show.
   *
   * @return array<string, mixed>
   *   The entry.
   */
  private static function entry(array $row, bool $whole, string $query = ''): array {
    return [
      'id' => (int) $row['id'],
      'kind' => (string) $row['kind'],
      'project' => ($row['project'] ?? NULL) === NULL ? NULL : (string) $row['project'],
      'title' => (string) $row['title'],
      'tags' => (string) $row['tags'],
      'author' => (string) $row['author'],
      'updated_at' => (string) $row['updated_at'],
    ] + ($whole
      ? [
        'body' => (string) $row['body'],
        'superseded_by' => $row['superseded_by'] === NULL ? NULL : (int) $row['superseded_by'],
      ]
      : ['excerpt' => self::excerpt((string) $row['body'], $query)]);
  }

  /**
   * A few lines of a text around the first word of a query.
   */
  private static function excerpt(string $body, string $query): string {
    $at = 0;
    foreach (preg_split('/\s+/', trim($query)) ?: [] as $word) {
      $found = $word === '' ? FALSE : mb_stripos($body, $word);
      if ($found !== FALSE) {
        $at = $found;
        break;
      }
    }
    $start = max(0, $at - 120);
    $excerpt = trim((string) preg_replace('/\s+/', ' ', mb_substr($body, $start, 360)));
    return ($start > 0 ? '…' : '') . $excerpt . (mb_strlen($body) > $start + 360 ? '…' : '');
  }

}
