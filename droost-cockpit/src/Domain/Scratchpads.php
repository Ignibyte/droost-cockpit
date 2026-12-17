<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Removal;
use Droost\Cockpit\Entity\Scratchpad;
use Droost\Cockpit\Support\Time;

/**
 * The scratchpads: working documents a seat writes and a person edits.
 *
 * A scratchpad is a status write-up, a comparison, a plan to read. Unlike a
 * knowledge entry it is long and is rewritten in place, and the newest one
 * is the current scratchpad. Whoever may use its project reads and rewrites
 * it, a seat or a person; one of no project is everyone's. Another
 * project's is answered as one that is not there.
 *
 * A rewrite names the revision its writer read. Two writers who read the
 * same text cannot both save: the second is refused, and nothing of theirs
 * is kept, so no one's words are replaced unseen. The text a scratchpad had
 * before a rewrite is not kept: what must keep its revisions is a spec.
 *
 * Removing one is a person's: it is hidden, and kept.
 */
final class Scratchpads {

  /**
   * The most characters a title has.
   */
  public const TITLE = 120;

  /**
   * The most characters a summary has.
   */
  public const SUMMARY = 400;

  /**
   * The most characters a source line has.
   */
  public const SOURCE = 255;

  /**
   * The most characters a body has.
   */
  public const BODY = 500000;

  public function __construct(
    private readonly Unit $unit,
    private readonly Members $members,
    private readonly Removals $removals,
  ) {}

  /**
   * Writes a new scratchpad, which is then the current one.
   *
   * @param int|null $projectId
   *   The project it is about, or NULL for every project.
   * @param string $title
   *   One line.
   * @param string $summary
   *   What it holds, in a few lines; may be empty.
   * @param string $source
   *   Where its content came from and how old that is; may be empty.
   * @param string $body
   *   The document, Markdown.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who writes it: a seat or a person who may use the project.
   *
   * @return array<string, mixed>
   *   The scratchpad, whole.
   */
  public function write(?int $projectId, string $title, string $summary, string $source, string $body, ActorInterface $by): array {
    $project = NULL;
    if ($projectId !== NULL) {
      Members::within($projectId, $by);
      $project = $this->unit->em->find(Project::class, $projectId);
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project.');
      }
    }
    $pad = new Scratchpad(
      $project,
      self::title($title),
      self::checked('summary', trim($summary), self::SUMMARY),
      self::checked('source', self::line($source), self::SOURCE),
      self::body($body),
      mb_substr($by->actorName(), 0, 190),
      $by->isPerson(),
    );
    $this->unit->atomic(fn () => $this->unit->em->persist($pad));
    return self::shape($pad);
  }

  /**
   * Rewrites a scratchpad in place, if it is as its writer read it.
   *
   * @param int $id
   *   The scratchpad.
   * @param int $revision
   *   The revision the writer read. Refused when it is at another by now:
   *   nothing is saved then.
   * @param string|null $title
   *   Its title; NULL to keep the one it has.
   * @param string|null $summary
   *   Its summary; NULL to keep the one it has.
   * @param string|null $source
   *   Its source line; NULL to keep the one it has.
   * @param string $body
   *   The whole new text, Markdown.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who rewrites it: a seat or a person who reaches it.
   *
   * @return array<string, mixed>
   *   The scratchpad, whole, at its new revision.
   */
  public function rewrite(int $id, int $revision, ?string $title, ?string $summary, ?string $source, string $body, ActorInterface $by): array {
    $pad = $this->entity($id, $by);
    // Every check comes before anything is changed, so a refusal leaves
    // the scratchpad in memory as the database has it.
    $title = $title === NULL ? $pad->title : self::title($title);
    $summary = $summary === NULL ? $pad->summary : self::checked('summary', trim($summary), self::SUMMARY);
    $source = $source === NULL ? $pad->source : self::checked('source', self::line($source), self::SOURCE);
    $body = self::body($body);
    $this->unit->atomic(function () use ($pad, $revision, $title, $summary, $source, $body, $by): void {
      // The row is held until this unit is kept: of two rewrites that read
      // the same revision, the second waits here and is then refused.
      $row = $this->unit->em->getConnection()->fetchAssociative('SELECT revision, updated_by FROM scratchpads WHERE id = ? FOR UPDATE', [$pad->id]);
      $at = is_array($row) && is_numeric($row['revision'] ?? NULL) ? (int) $row['revision'] : 0;
      if ($at !== $revision) {
        $last = is_array($row) && is_string($row['updated_by'] ?? NULL) ? $row['updated_by'] : $pad->updatedBy;
        throw CockpitError::conflict(sprintf('scratchpad %d was rewritten since you read it: it is at revision %d, last written by %s, and you read revision %d. Nothing was saved. Read it again and make your change to what it says now.', $pad->id, $at, $last, $revision));
      }
      $pad->title = $title;
      $pad->summary = $summary;
      $pad->source = $source;
      $pad->body = $body;
      $pad->revision = $at + 1;
      $pad->updatedBy = mb_substr($by->actorName(), 0, 190);
      $pad->byPerson = $by->isPerson();
      $pad->updatedAt = Time::now();
    });
    return self::shape($pad);
  }

  /**
   * Removes a scratchpad, on a person's word: it is hidden, and kept.
   *
   * @param int $id
   *   The scratchpad.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who removes it: a person who reaches it.
   * @param string $reason
   *   Why, for the removals log.
   */
  public function remove(int $id, ActorInterface $by, string $reason = ''): Removal {
    Removals::byPerson($by);
    $pad = $this->entity($id, $by);
    return $this->unit->atomic(function () use ($pad, $by, $reason): Removal {
      $pad->removedAt = Time::now();
      $pad->removedBy = mb_substr($by->actorName(), 0, 190);
      return $this->removals->record(Removal::SCRATCHPAD, (string) $pad->id, $pad->title, $pad->project, $by, $reason, sprintf('at revision %d', $pad->revision));
    });
  }

  /**
   * One scratchpad, whole, with the revision a rewrite of it must name.
   *
   * @return array<string, mixed>
   *   The scratchpad.
   */
  public function get(int $id, ActorInterface $by): array {
    return self::shape($this->entity($id, $by));
  }

  /**
   * One scratchpad's entity, or the cockpit's "no scratchpad".
   *
   * One that was removed, one of a removed project, and one of a project
   * the actor may not use are all answered as one that is not there.
   */
  public function entity(int $id, ActorInterface $by): Scratchpad {
    $pad = $this->unit->em->find(Scratchpad::class, $id);
    if ($pad === NULL || $pad->removedAt !== NULL || $pad->project?->removedAt !== NULL || ($pad->project !== NULL && !$by->mayUse($pad->project->id))) {
      throw CockpitError::notFound(sprintf('no scratchpad %d.', $id));
    }
    return $pad;
  }

  /**
   * The scratchpads an actor reaches, the newest written first.
   *
   * Those of the projects the actor may use, and those of no project. The
   * first is the current one.
   *
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who reads.
   * @param int|null $projectId
   *   One of the actor's projects, for its own and those of no project;
   *   NULL for all the actor reaches.
   * @param int $limit
   *   At most this many.
   *
   * @return list<array<string, mixed>>
   *   Each scratchpad without its body; none removed, none of a removed
   *   project.
   */
  public function latest(ActorInterface $by, ?int $projectId = NULL, int $limit = 100): array {
    $projects = $this->members->ids($by);
    if ($projectId !== NULL) {
      if (!in_array($projectId, $projects, TRUE)) {
        throw CockpitError::notFound('no such project.');
      }
      $projects = [$projectId];
    }
    $query = $this->unit->em->createQueryBuilder()
      ->select('s.id', 's.title', 's.summary', 's.source', 's.author', 's.updatedBy', 's.byPerson', 's.revision', 's.createdAt', 's.updatedAt', 'p.slug')
      ->from(Scratchpad::class, 's')
      ->leftJoin('s.project', 'p')
      ->where('s.removedAt IS NULL')
      ->andWhere('p.removedAt IS NULL')
      ->orderBy('s.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($projects === []) {
      $query->andWhere('s.project IS NULL');
    }
    else {
      $query->andWhere('s.project IN (:projects) OR s.project IS NULL')->setParameter('projects', $projects);
    }
    $rows = $query->getQuery()->getArrayResult();
    $latest = [];
    foreach ($rows as $row) {
      if (!is_array($row)) {
        continue;
      }
      $latest[] = [
        'id' => is_numeric($row['id'] ?? NULL) ? (int) $row['id'] : 0,
        'project' => is_string($row['slug'] ?? NULL) ? $row['slug'] : NULL,
        'title' => self::text($row['title'] ?? NULL),
        'summary' => self::text($row['summary'] ?? NULL),
        'source' => self::text($row['source'] ?? NULL),
        'author' => self::text($row['author'] ?? NULL),
        'updated_by' => self::text($row['updatedBy'] ?? NULL),
        'by_person' => ($row['byPerson'] ?? NULL) === TRUE,
        'revision' => is_numeric($row['revision'] ?? NULL) ? (int) $row['revision'] : 0,
        'created_at' => self::time($row['createdAt'] ?? NULL),
        'updated_at' => self::time($row['updatedAt'] ?? NULL),
      ];
    }
    return $latest;
  }

  /**
   * The current scratchpad for an actor: the newest they reach, or NULL.
   */
  public function current(ActorInterface $by, ?int $projectId = NULL): ?Scratchpad {
    $newest = $this->latest($by, $projectId, 1)[0]['id'] ?? NULL;
    return is_int($newest) ? $this->unit->em->find(Scratchpad::class, $newest) : NULL;
  }

  /**
   * A scratchpad as the cockpit answers it, whole.
   *
   * @return array<string, mixed>
   *   The scratchpad, with its body and its revision.
   */
  public static function shape(Scratchpad $pad): array {
    return [
      'id' => $pad->id,
      'project' => $pad->project?->slug,
      'title' => $pad->title,
      'summary' => $pad->summary,
      'source' => $pad->source,
      'author' => $pad->author,
      'updated_by' => $pad->updatedBy,
      'by_person' => $pad->byPerson,
      'revision' => $pad->revision,
      'created_at' => Time::text($pad->createdAt),
      'updated_at' => Time::text($pad->updatedAt),
      'body' => $pad->body,
    ];
  }

  /**
   * A title as it is kept: one line, with something in it.
   */
  private static function title(string $title): string {
    $title = self::checked('title', self::line($title), self::TITLE);
    if ($title === '') {
      throw CockpitError::invalid('a scratchpad needs a title. Nothing was saved.');
    }
    return $title;
  }

  /**
   * A body as it is kept: its line ends are the plain ones.
   *
   * A form sends each line end as two characters; they are counted, and
   * kept, as one.
   */
  private static function body(string $body): string {
    return self::checked('body', str_replace(["\r\n", "\r"], "\n", $body), self::BODY);
  }

  /**
   * Words on one line: every run of spaces and line ends is one space.
   *
   * Words that are not valid UTF-8 are given back as they came, for
   * checked() to refuse.
   */
  private static function line(string $words): string {
    return preg_replace('/\s+/u', ' ', trim($words)) ?? $words;
  }

  /**
   * Refuses words that are not valid UTF-8, or longer than they may be.
   *
   * @param string $what
   *   What the words are: title, summary, source, body.
   * @param string $words
   *   The words.
   * @param int $most
   *   The most characters they may have.
   *
   * @return string
   *   The words.
   */
  private static function checked(string $what, string $words, int $most): string {
    if (!mb_check_encoding($words, 'UTF-8')) {
      throw CockpitError::invalid(sprintf('the %s is not valid UTF-8. Nothing was saved.', $what));
    }
    $length = mb_strlen($words, 'UTF-8');
    if ($length > $most) {
      throw CockpitError::invalid(sprintf('the %s is %s characters, and a scratchpad\'s %s is at most %s. Nothing was saved.', $what, number_format($length), $what, number_format($most)));
    }
    return $words;
  }

  /**
   * A column's value as text.
   */
  private static function text(mixed $value): string {
    return is_scalar($value) ? (string) $value : '';
  }

  /**
   * A column's time as the cockpit writes one.
   */
  private static function time(mixed $value): ?string {
    return $value instanceof \DateTimeInterface ? Time::text($value) : NULL;
  }

}
