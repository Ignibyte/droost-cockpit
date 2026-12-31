<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Document;
use Droost\Cockpit\Entity\DocumentEdit;
use Droost\Cockpit\Entity\KnowledgeEntry;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Event\KnowledgeAdded;
use Droost\Cockpit\Support\Time;

/**
 * What the seats know, shared: the cockpit's memory across agents.
 *
 * Two kinds of thing. An entry is something a seat or a person wrote down:
 * a fact about a project, a decision and its reason, a runbook, a note. A
 * document is a project's own file as it last sent it: AGENTS.md, its
 * droost wiki, its lever file. An entry is never rewritten: a newer one
 * supersedes it, and both stay. Specs are their own thing (Specs), and a
 * search finds them too.
 */
final class Knowledge {

  public const KINDS = ['fact', 'decision', 'runbook', 'note'];

  public function __construct(private readonly Unit $unit) {}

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
    $project = NULL;
    if ($projectId !== NULL) {
      $project = $this->unit->em->find(Project::class, $projectId);
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project.');
      }
    }
    $old = NULL;
    if ($supersedes !== NULL) {
      $old = $this->unit->em->find(KnowledgeEntry::class, $supersedes);
      if ($old === NULL) {
        throw CockpitError::notFound(sprintf('no entry %d to supersede.', $supersedes));
      }
      if ($old->supersededBy !== NULL) {
        throw CockpitError::conflict(sprintf('entry %d was already superseded, by %d.', $supersedes, $old->supersededBy));
      }
    }
    $entry = new KnowledgeEntry(
      $project,
      $kind,
      mb_substr(trim($title), 0, 255),
      trim($body),
      mb_substr(implode(', ', array_filter(array_map('trim', explode(',', strtolower($tags))))), 0, 255),
      mb_substr($author, 0, 190),
    );
    $this->unit->atomic(function () use ($entry, $old): void {
      $this->unit->em->persist($entry);
      $this->unit->em->flush();
      if ($old !== NULL) {
        $old->supersededBy = $entry->id;
        $old->updatedAt = Time::now();
      }
      $this->unit->raise(new KnowledgeAdded($entry));
    });
    return self::entry($entry, TRUE);
  }

  /**
   * One entry, whole.
   *
   * @return array<string, mixed>
   *   The entry.
   */
  public function get(int $id): array {
    return self::entry($this->entity($id), TRUE);
  }

  /**
   * One entry's entity, or the cockpit's "no entry".
   *
   * An entry of a removed project is not found.
   */
  public function entity(int $id): KnowledgeEntry {
    $entry = $this->unit->em->find(KnowledgeEntry::class, $id);
    if ($entry === NULL || $entry->project?->removedAt !== NULL) {
      throw CockpitError::notFound(sprintf('no entry %d.', $id));
    }
    return $entry;
  }

  /**
   * The latest entries that were not superseded, newest first.
   *
   * @param int|null $projectId
   *   One project (its own and the cockpit-wide entries), or NULL for all.
   * @param string|null $kind
   *   One kind of entry.
   * @param int $limit
   *   At most this many.
   *
   * @return list<\Droost\Cockpit\Entity\KnowledgeEntry>
   *   The entries; none of a removed project.
   */
  public function entries(?int $projectId = NULL, ?string $kind = NULL, int $limit = 100): array {
    $query = $this->unit->em->createQueryBuilder()
      ->select('k')
      ->from(KnowledgeEntry::class, 'k')
      ->leftJoin('k.project', 'p')
      ->where('k.supersededBy IS NULL')
      ->andWhere('p.removedAt IS NULL')
      ->orderBy('k.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($projectId !== NULL) {
      $query->andWhere('k.project = :project OR k.project IS NULL')->setParameter('project', $projectId);
    }
    if ($kind !== NULL && $kind !== '') {
      $query->andWhere('k.kind = :kind')->setParameter('kind', $kind);
    }
    return $query->getQuery()->getResult();
  }

  /**
   * Finds entries and documents by their words.
   *
   * @param string $query
   *   The words, or '' for the latest entries.
   * @param int|list<int>|null $projectId
   *   One project or some (their own and the cockpit-wide entries), or NULL
   *   for all.
   * @param string|null $kind
   *   One kind of entry, or `document` for documents only, or `spec` for
   *   specs only.
   * @param int $limit
   *   At most this many.
   *
   * @return list<array<string, mixed>>
   *   What was found, each with an excerpt; entries that were superseded are
   *   left out, and so are removed specs and what removed projects held.
   */
  public function search(string $query, int|array|null $projectId = NULL, ?string $kind = NULL, int $limit = 20): array {
    $query = trim($query);
    $limit = max(1, min(100, $limit));
    // The projects' ids are whole numbers, written into the statement; none
    // finds no project's.
    $in = $projectId === NULL ? '' : ' IN (' . ($projectId === [] ? 'NULL' : implode(', ', array_map(intval(...), (array) $projectId))) . ')';
    $found = [];
    if ($kind !== 'document' && $kind !== 'spec') {
      $where = ['k.superseded_by IS NULL', 'p.removed_at IS NULL'];
      $params = [];
      if ($projectId !== NULL) {
        $where[] = '(k.project_id' . $in . ' OR k.project_id IS NULL)';
      }
      if ($kind !== NULL && $kind !== '') {
        $where[] = 'k.kind = :kind';
        $params['kind'] = $kind;
      }
      [$match, $order] = self::match($query, ['k.title', 'k.body', 'k.tags'], $params);
      // The full-text index ranks, which the query language of the ORM has
      // no word for, so this one statement is SQL.
      $rows = $this->unit->em->getConnection()->fetchAllAssociative(
        'SELECT k.id, k.kind, k.title, k.tags, k.author, k.body, k.updated_at, p.slug AS project FROM knowledge k LEFT JOIN projects p ON p.id = k.project_id WHERE ' . implode(' AND ', array_merge($where, $match))
        . ' ORDER BY ' . $order . 'k.id DESC LIMIT ' . $limit,
        $params,
      );
      foreach ($rows as $row) {
        $found[] = [
          'id' => self::number($row['id'] ?? NULL),
          'kind' => self::text($row['kind'] ?? NULL),
          'project' => ($row['project'] ?? NULL) === NULL ? NULL : self::text($row['project']),
          'title' => self::text($row['title'] ?? NULL),
          'tags' => self::text($row['tags'] ?? NULL),
          'author' => self::text($row['author'] ?? NULL),
          'updated_at' => self::text($row['updated_at'] ?? NULL),
          'excerpt' => self::excerpt(self::text($row['body'] ?? NULL), $query),
        ];
      }
    }
    if ($query !== '' && ($kind === NULL || $kind === '' || $kind === 'document')) {
      $params = [];
      $where = ['p.removed_at IS NULL'];
      if ($projectId !== NULL) {
        $where[] = 'd.project_id' . $in;
      }
      [$match, $order] = self::match($query, ['d.path', 'd.body'], $params);
      $rows = $this->unit->em->getConnection()->fetchAllAssociative(
        'SELECT d.path, d.body, d.synced_at, p.slug AS project FROM documents d JOIN projects p ON p.id = d.project_id WHERE ' . implode(' AND ', array_merge($where, $match))
        . ' ORDER BY ' . $order . 'd.path LIMIT ' . $limit,
        $params,
      );
      foreach ($rows as $row) {
        $found[] = [
          'kind' => 'document',
          'project' => self::text($row['project'] ?? NULL),
          'path' => self::text($row['path'] ?? NULL),
          'excerpt' => self::excerpt(self::text($row['body'] ?? NULL), $query),
          'synced_at' => self::text($row['synced_at'] ?? NULL),
        ];
      }
    }
    if ($query !== '' && ($kind === NULL || $kind === '' || $kind === 'spec')) {
      $params = ['like' => '%' . addcslashes($query, '%_\\') . '%'];
      $where = [
        "s.status <> 'retired'",
        's.removed_at IS NULL',
        'p.removed_at IS NULL',
        '(s.title LIKE :like OR s.body LIKE :like OR s.slug LIKE :like)',
      ];
      if ($projectId !== NULL) {
        $where[] = 's.project_id' . $in;
      }
      $rows = $this->unit->em->getConnection()->fetchAllAssociative(
        'SELECT s.slug, s.title, s.status, s.revision, s.body, s.updated_at, p.slug AS project FROM specs s JOIN projects p ON p.id = s.project_id WHERE ' . implode(' AND ', $where)
        . ' ORDER BY s.updated_at DESC LIMIT ' . $limit,
        $params,
      );
      foreach ($rows as $row) {
        $found[] = [
          'kind' => 'spec',
          'project' => self::text($row['project'] ?? NULL),
          'spec' => self::text($row['slug'] ?? NULL),
          'title' => self::text($row['title'] ?? NULL),
          'status' => self::text($row['status'] ?? NULL),
          'revision' => self::number($row['revision'] ?? NULL),
          'excerpt' => self::excerpt(self::text($row['body'] ?? NULL), $query),
          'updated_at' => self::text($row['updated_at'] ?? NULL),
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
    $this->landed($projectId, $path, $body);
    if ($path === '' || strlen($path) > 255 || str_contains($path, '..')) {
      throw CockpitError::invalid('a document needs its path inside the project.');
    }
    if (strlen($body) > 1048576) {
      throw CockpitError::tooLarge(sprintf('%s is over 1 MiB: the cockpit keeps a project\'s notes, not its files.', $path));
    }
    $project = $this->unit->em->find(Project::class, $projectId);
    if ($project === NULL || $project->removedAt !== NULL) {
      throw CockpitError::notFound('no such project.');
    }
    $document = $this->unit->em->getRepository(Document::class)->findOneBy(['project' => $project, 'path' => $path]);
    if ($document !== NULL && $document->sha === hash('sha256', $body)) {
      return FALSE;
    }
    if ($document === NULL) {
      $document = new Document($project, $path, $body);
      $this->unit->em->persist($document);
    }
    else {
      $document->put($body);
    }
    $this->unit->atomic(static fn () => NULL);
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
    foreach ($this->documentEntities($projectId) as $document) {
      if (!in_array($document->path, $keep, TRUE)) {
        $this->unit->em->remove($document);
        $removed++;
      }
    }
    $this->unit->atomic(static fn () => NULL);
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
    foreach ($this->documentEntities($projectId) as $document) {
      $documents[] = [
        'path' => $document->path,
        'bytes' => $document->bytes,
        'sha' => $document->sha,
        'synced_at' => Time::text($document->syncedAt),
      ];
    }
    return $documents;
  }

  /**
   * The documents a project has sent, as entities, by path.
   *
   * @return list<\Droost\Cockpit\Entity\Document>
   *   The documents.
   */
  public function documentEntities(int $projectId): array {
    return $this->unit->em->getRepository(Document::class)->findBy(['project' => $projectId], ['path' => 'ASC']);
  }

  /**
   * One document's text.
   *
   * @return array{path: string, synced_at: string, body: string}
   *   The document.
   */
  public function document(int $projectId, string $path): array {
    $document = $this->unit->em->getRepository(Document::class)->findOneBy([
      'project' => $projectId,
      'path' => ltrim(trim($path), '/'),
    ]);
    if ($document === NULL) {
      throw CockpitError::notFound(sprintf('the project has sent no document %s.', $path));
    }
    return ['path' => $document->path, 'synced_at' => Time::text($document->syncedAt), 'body' => $document->body];
  }

  /**
   * Marks a person's edit of a file as in the project.
   *
   * When the project sends AGENTS.md or CLAUDE.md with exactly the text of
   * the edit that waits for it (DocumentEdits), the edit waits no longer.
   */
  private function landed(int $projectId, string $path, string $body): void {
    if (!in_array($path, DocumentEdits::PATHS, TRUE)) {
      return;
    }
    $edit = $this->unit->em->getRepository(DocumentEdit::class)->findOneBy([
      'project' => $projectId,
      'path' => $path,
      'state' => DocumentEdit::WAITING,
    ]);
    if ($edit !== NULL && $edit->project->removedAt === NULL && $edit->sha === hash('sha256', $body)) {
      $this->unit->atomic(static fn () => $edit->end(DocumentEdit::LANDED));
    }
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
   * @param array<string, int|string> $params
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
   * @param \Droost\Cockpit\Entity\KnowledgeEntry $entry
   *   The entry.
   * @param bool $whole
   *   Whether to give the body, or an excerpt.
   *
   * @return array<string, mixed>
   *   The entry.
   */
  public static function entry(KnowledgeEntry $entry, bool $whole): array {
    return [
      'id' => $entry->id,
      'kind' => $entry->kind,
      'project' => $entry->project?->slug,
      'title' => $entry->title,
      'tags' => $entry->tags,
      'author' => $entry->author,
      'updated_at' => Time::text($entry->updatedAt),
    ] + ($whole
      ? ['body' => $entry->body, 'superseded_by' => $entry->supersededBy]
      : ['excerpt' => self::excerpt($entry->body, '')]);
  }

  /**
   * A column's value as text.
   */
  private static function text(mixed $value): string {
    return is_scalar($value) ? (string) $value : '';
  }

  /**
   * A column's value as a whole number.
   */
  private static function number(mixed $value): int {
    return is_numeric($value) ? (int) $value : 0;
  }

  /**
   * A few lines of a text around the first word of a query.
   */
  public static function excerpt(string $body, string $query): string {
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
