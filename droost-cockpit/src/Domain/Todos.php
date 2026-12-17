<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\ORM\QueryBuilder;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Removal;
use Droost\Cockpit\Entity\Todo;
use Droost\Cockpit\Support\Time;

/**
 * The to-do list: what a person must do or decide, and reminders with a time.
 *
 * A seat writes a to-do down for the people, and a person crosses it off.
 * Whoever may use its project reads and edits it, a seat or a person; one
 * of no project is everyone's. Another project's is answered as one that is
 * not there.
 *
 * Crossing off and putting back are a person's: a person on the page, or a
 * manager's seat, which is a person's desktop app acting on their word. An
 * agent's seat is refused. A list a program could tick for itself would say
 * nothing about what the person has done.
 *
 * The cockpit keeps every time in UTC and has no time zone of its own, so a
 * time due that names no offset is UTC, and a date alone is 09:00 UTC.
 *
 * Removing one is a person's: it is hidden, and kept.
 */
final class Todos {

  /**
   * The most characters a title has.
   */
  public const TITLE = 200;

  /**
   * The most characters a description has.
   */
  public const DESCRIPTION = 20000;

  /**
   * The most tags a to-do has.
   */
  public const TAGS = 10;

  /**
   * The most characters a tag has.
   */
  public const TAG = 40;

  /**
   * How many days a crossed off to-do stays on the list.
   */
  public const DAYS = 7;

  /**
   * The hour of the day, UTC, a to-do is due when only its date is given.
   */
  public const HOUR = 9;

  /**
   * What an agent's seat is told when it asks to cross off or put back.
   */
  public const A_PERSONS = 'crossing a to-do off, and putting one back, is a person\'s: on the To-do page, or through their own desktop app. An agent\'s seat does neither. Nothing was saved. Leave it open, and say what you did in its description (todo_edit).';

  /**
   * The forms a time due is given in, as a refusal says them.
   */
  public const DUE = 'Give a date and time as 2026-12-31T17:00:00Z (UTC when it names no offset), a date alone as 2026-12-31 (09:00 UTC that day), or a number and m, h or d for minutes, hours or days from now, as 90m, 2h or 3d.';

  public function __construct(
    private readonly Unit $unit,
    private readonly Members $members,
    private readonly Removals $removals,
  ) {}

  /**
   * Writes a to-do down. It is open.
   *
   * @param int|null $projectId
   *   The project it is about, or NULL for every project.
   * @param string $title
   *   One line.
   * @param string $description
   *   More about it, Markdown; may be empty.
   * @param string $due
   *   When it is due, in one of the forms due() reads; '' for no time.
   * @param list<string> $tags
   *   Its tags.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who writes it: a seat or a person who may use the project.
   * @param \DateTimeImmutable|null $now
   *   The moment it is written; NULL for now.
   *
   * @return array<string, mixed>
   *   The to-do.
   */
  public function add(?int $projectId, string $title, string $description, string $due, array $tags, ActorInterface $by, ?\DateTimeImmutable $now = NULL): array {
    $now ??= Time::now();
    $project = NULL;
    if ($projectId !== NULL) {
      $project = $by->mayUse($projectId) ? $this->unit->em->find(Project::class, $projectId) : NULL;
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project. Nothing was saved.');
      }
    }
    $todo = new Todo(
      $project,
      self::title($title),
      self::description($description),
      self::due($due, $now),
      self::tags($tags),
      mb_substr($by->actorName(), 0, 190),
      $by->isPerson(),
    );
    $todo->createdAt = $now;
    $todo->updatedAt = $now;
    $this->unit->atomic(fn () => $this->unit->em->persist($todo));
    return self::shape($todo, $now);
  }

  /**
   * Changes a to-do's title, description, time due or tags.
   *
   * @param int $id
   *   The to-do.
   * @param string|null $title
   *   Its title; NULL to keep the one it has.
   * @param string|null $description
   *   Its description; NULL to keep the one it has, '' for none.
   * @param string|null $due
   *   When it is due; NULL to keep the time it has, '' for no time.
   * @param list<string>|null $tags
   *   Its tags; NULL to keep the ones it has, an empty list for none.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who edits it: a seat or a person who reaches it.
   * @param \DateTimeImmutable|null $now
   *   The moment it is edited; NULL for now.
   *
   * @return array<string, mixed>
   *   The to-do.
   */
  public function edit(int $id, ?string $title, ?string $description, ?string $due, ?array $tags, ActorInterface $by, ?\DateTimeImmutable $now = NULL): array {
    $now ??= Time::now();
    $todo = $this->entity($id, $by, TRUE);
    // Every check comes before anything is changed, so a refusal leaves the
    // one in memory as the database has it.
    $title = $title === NULL ? $todo->title : self::title($title);
    $description = $description === NULL ? $todo->description : self::description($description);
    $dueAt = $due === NULL ? $todo->dueAt : self::due($due, $now);
    $tags = $tags === NULL ? $todo->tags : self::tags($tags);
    $this->unit->atomic(function () use ($todo, $title, $description, $dueAt, $tags, $now): void {
      $todo->title = $title;
      $todo->description = $description;
      $todo->dueAt = $dueAt;
      $todo->tags = $tags;
      $todo->updatedAt = $now;
    });
    return self::shape($todo, $now);
  }

  /**
   * Crosses a to-do off, on a person's word.
   *
   * One that is crossed off stays as it is: the first time and name are
   * kept.
   *
   * @param int $id
   *   The to-do.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who crosses it off: a person, or a manager's seat.
   * @param \DateTimeImmutable|null $now
   *   The moment it is crossed off; NULL for now.
   *
   * @return array<string, mixed>
   *   The to-do.
   */
  public function done(int $id, ActorInterface $by, ?\DateTimeImmutable $now = NULL): array {
    $now ??= Time::now();
    self::byPerson($by);
    $todo = $this->entity($id, $by, TRUE);
    if ($todo->doneAt === NULL) {
      $this->unit->atomic(function () use ($todo, $by, $now): void {
        $todo->doneAt = $now;
        $todo->doneBy = mb_substr($by->actorName(), 0, 190);
      });
    }
    return self::shape($todo, $now);
  }

  /**
   * Puts a crossed off to-do back on the list, on a person's word.
   *
   * An open one stays as it is.
   *
   * @param int $id
   *   The to-do.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who puts it back: a person, or a manager's seat.
   * @param \DateTimeImmutable|null $now
   *   The moment it is put back; NULL for now.
   *
   * @return array<string, mixed>
   *   The to-do.
   */
  public function reopen(int $id, ActorInterface $by, ?\DateTimeImmutable $now = NULL): array {
    $now ??= Time::now();
    self::byPerson($by);
    $todo = $this->entity($id, $by, TRUE);
    if ($todo->doneAt !== NULL) {
      $this->unit->atomic(function () use ($todo): void {
        $todo->doneAt = NULL;
        $todo->doneBy = NULL;
      });
    }
    return self::shape($todo, $now);
  }

  /**
   * Removes a to-do, on a person's word: it is hidden, and kept.
   *
   * @param int $id
   *   The to-do.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who removes it: a person who reaches it.
   * @param string $reason
   *   Why, for the removals log.
   */
  public function remove(int $id, ActorInterface $by, string $reason = ''): Removal {
    Removals::byPerson($by);
    $todo = $this->entity($id, $by, TRUE);
    return $this->unit->atomic(function () use ($todo, $by, $reason): Removal {
      $todo->removedAt = Time::now();
      $todo->removedBy = mb_substr($by->actorName(), 0, 190);
      return $this->removals->record(Removal::TODO, (string) $todo->id, $todo->title, $todo->project, $by, $reason, $todo->doneAt === NULL ? 'open' : 'crossed off');
    });
  }

  /**
   * One to-do.
   *
   * @return array<string, mixed>
   *   The to-do.
   */
  public function get(int $id, ActorInterface $by, ?\DateTimeImmutable $now = NULL): array {
    return self::shape($this->entity($id, $by), $now ?? Time::now());
  }

  /**
   * One to-do's entity, or the cockpit's "no to-do".
   *
   * One that was removed, one of a removed project, and one of a project
   * the actor may not use are all answered as one that is not there.
   *
   * @param int $id
   *   The to-do.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who asks.
   * @param bool $saving
   *   Whether the actor asked to change it: the refusal then says that
   *   nothing was saved.
   */
  public function entity(int $id, ActorInterface $by, bool $saving = FALSE): Todo {
    $todo = $this->unit->em->find(Todo::class, $id);
    if ($todo === NULL || $todo->removedAt !== NULL || $todo->project?->removedAt !== NULL || ($todo->project !== NULL && !$by->mayUse($todo->project->id))) {
      throw CockpitError::notFound(sprintf('no to-do %d.%s', $id, $saving ? ' Nothing was saved.' : ''));
    }
    return $todo;
  }

  /**
   * The to-dos an actor reaches: the open ones, and the ones crossed off.
   *
   * Those of the projects the actor may use, and those of no project. None
   * that was removed, and none of a removed project.
   *
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who reads.
   * @param int|null $projectId
   *   One of the actor's projects, for its own and those of no project;
   *   NULL for all the actor reaches.
   * @param string|null $tag
   *   Only those with this tag, whatever its case; NULL or '' for all.
   * @param bool $all
   *   Whether every crossed off one is listed, and not only those crossed
   *   off in the last DAYS days.
   * @param int|null $dueWithin
   *   Only the open ones due at or before the moment plus this many
   *   minutes: 0 for what is due now. NULL for every open one.
   * @param \DateTimeImmutable|null $now
   *   The moment asked about; NULL for now.
   *
   * @return array{open: list<array<string, mixed>>, done: list<array<string, mixed>>, older: int}
   *   The open ones, those with a time due first, soonest first, then the
   *   undated, each by id; the crossed off ones, newest crossed off first;
   *   and how many crossed off ones were left out as older.
   */
  public function listing(ActorInterface $by, ?int $projectId = NULL, ?string $tag = NULL, bool $all = FALSE, ?int $dueWithin = NULL, ?\DateTimeImmutable $now = NULL): array {
    $now ??= Time::now();
    $projects = $this->members->ids($by);
    if ($projectId !== NULL) {
      if (!in_array($projectId, $projects, TRUE)) {
        throw CockpitError::notFound('no such project.');
      }
      $projects = [$projectId];
    }
    $tag = $tag === NULL || trim($tag) === '' ? NULL : mb_strtolower(self::line($tag));
    $since = $now->modify(sprintf('-%d days', self::DAYS));

    $open = $this->reached($projects)->andWhere('t.doneAt IS NULL');
    if ($dueWithin !== NULL) {
      $open->andWhere('t.dueAt <= :by')->setParameter('by', $now->modify(sprintf('%+d minutes', max(0, min(5256000, $dueWithin)))));
    }
    $done = $this->reached($projects)->andWhere('t.doneAt IS NOT NULL')->orderBy('t.doneAt', 'DESC')->addOrderBy('t.id', 'DESC');
    if (!$all) {
      $done->andWhere('t.doneAt >= :since')->setParameter('since', $since);
    }
    $older = 0;
    if (!$all) {
      $rows = $this->reached($projects)->select('t.tags')->andWhere('t.doneAt < :since')->setParameter('since', $since)->getQuery()->getArrayResult();
      foreach ($rows as $row) {
        $older += is_array($row) && self::tagged(is_array($row['tags'] ?? NULL) ? $row['tags'] : [], $tag) ? 1 : 0;
      }
    }

    $listed = ['open' => [], 'done' => [], 'older' => $older];
    foreach (['open' => $open, 'done' => $done] as $which => $query) {
      /** @var list<\Droost\Cockpit\Entity\Todo> $found */
      $found = $query->getQuery()->getResult();
      $todos = array_values(array_filter($found, static fn (Todo $todo): bool => self::tagged($todo->tags, $tag)));
      if ($which === 'open') {
        // Those with a time due first, soonest first; then by id.
        $place = static fn (Todo $todo): array => [$todo->dueAt === NULL, $todo->dueAt?->getTimestamp(), $todo->id];
        usort($todos, static fn (Todo $a, Todo $b): int => $place($a) <=> $place($b));
      }
      $listed[$which] = array_map(static fn (Todo $todo): array => self::shape($todo, $now), $todos);
    }
    return $listed;
  }

  /**
   * A to-do as the cockpit answers it.
   *
   * @param \Droost\Cockpit\Entity\Todo $todo
   *   The to-do.
   * @param \DateTimeImmutable $now
   *   The moment asked about: an open one due before it is overdue.
   *
   * @return array<string, mixed>
   *   The to-do, with its times as the cockpit writes them, UTC.
   */
  public static function shape(Todo $todo, \DateTimeImmutable $now): array {
    return [
      'id' => $todo->id,
      'project' => $todo->project?->slug,
      'title' => $todo->title,
      'description' => $todo->description,
      'due_at' => Time::text($todo->dueAt),
      'overdue' => $todo->doneAt === NULL && $todo->dueAt !== NULL && $todo->dueAt < $now,
      'tags' => array_values(array_filter($todo->tags, is_string(...))),
      'author' => $todo->author,
      'by_person' => $todo->byPerson,
      'created_at' => Time::text($todo->createdAt),
      'updated_at' => Time::text($todo->updatedAt),
      'done' => $todo->doneAt !== NULL,
      'done_at' => Time::text($todo->doneAt),
      'done_by' => $todo->doneBy,
    ];
  }

  /**
   * Reads when a to-do is due, as UTC; NULL for no time.
   *
   * @param string $due
   *   An ISO 8601 date and time, which is UTC when it names no offset
   *   (2026-12-31T17:00:00Z, 2026-12-31T17:00-06:00, 2026-12-31 17:00); a
   *   date alone (2026-12-31), which is 09:00 UTC that day; or a whole
   *   number and m, h or d, for that many minutes, hours or days from now
   *   (90m, 2h, 3d). '' is no time.
   * @param \DateTimeImmutable $now
   *   The moment a relative time counts from.
   */
  public static function due(string $due, \DateTimeImmutable $now): ?\DateTimeImmutable {
    $due = trim($due);
    if ($due === '') {
      return NULL;
    }
    $utc = new \DateTimeZone('UTC');
    if (preg_match('/^(\d{1,6})\s*([mhd])$/i', $due, $found) === 1) {
      $unit = ['m' => 'minutes', 'h' => 'hours', 'd' => 'days'][strtolower($found[2])];
      return $now->setTimezone($utc)->modify(sprintf('+%d %s', (int) $found[1], $unit));
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,9})?)?\s?(Z|[+-]\d{2}(?::?\d{2})?)?)?$/i', $due, $found) === 1) {
      [$year, $month, $day] = [(int) $found[1], (int) $found[2], (int) $found[3]];
      // With no time of day it is the hour a date alone means.
      $timed = ($found[4] ?? '') !== '';
      $hour = $timed ? (int) $found[4] : self::HOUR;
      $minute = (int) ($found[5] ?? 0);
      $second = (int) ($found[6] ?? 0);
      $offset = strtoupper($found[7] ?? '');
      $offset = $offset === '' || $offset === 'Z' ? '+00:00' : substr($offset, 0, 3) . ':' . (substr(str_replace(':', '', $offset), 3) ?: '00');
      if ($year >= 1970 && checkdate($month, $day, $year) && $hour < 24 && $minute < 60 && $second < 60) {
        $at = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s P', sprintf('%04d-%02d-%02d %02d:%02d:%02d %s', $year, $month, $day, $hour, $minute, $second, $offset));
        if ($at instanceof \DateTimeImmutable) {
          return $at->setTimezone($utc);
        }
      }
    }
    $said = mb_check_encoding($due, 'UTF-8') ? sprintf('"%s"', mb_strlen($due) > 60 ? mb_substr($due, 0, 60) . '…' : $due) : 'that';
    throw CockpitError::invalid(sprintf('%s is not a time a to-do can be due. %s Nothing was saved.', $said, self::DUE));
  }

  /**
   * Refuses whoever is neither a person nor a person's desktop app.
   */
  private static function byPerson(ActorInterface $by): void {
    if (!$by->isPerson() && !$by->isManager()) {
      throw CockpitError::forbidden(self::A_PERSONS);
    }
  }

  /**
   * A query for the to-dos of some projects and of none, not removed.
   *
   * @param list<int> $projects
   *   The projects.
   */
  private function reached(array $projects): QueryBuilder {
    $query = $this->unit->em->createQueryBuilder()
      ->select('t')
      ->from(Todo::class, 't')
      ->leftJoin('t.project', 'p')
      ->where('t.removedAt IS NULL')
      ->andWhere('p.removedAt IS NULL');
    if ($projects === []) {
      $query->andWhere('t.project IS NULL');
    }
    else {
      $query->andWhere('t.project IN (:projects) OR t.project IS NULL')->setParameter('projects', $projects);
    }
    return $query;
  }

  /**
   * Whether some tags hold one, whatever its case; TRUE when none is asked.
   *
   * @param array<array-key, mixed> $tags
   *   The tags.
   * @param string|null $tag
   *   The tag asked for, in lower case; NULL for any.
   */
  private static function tagged(array $tags, ?string $tag): bool {
    if ($tag === NULL) {
      return TRUE;
    }
    foreach ($tags as $one) {
      if (is_string($one) && mb_strtolower($one) === $tag) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * A title as it is kept: one line, with something in it.
   */
  private static function title(string $title): string {
    $title = self::checked('title', self::line($title), self::TITLE);
    if ($title === '') {
      throw CockpitError::invalid('a to-do needs a title. Nothing was saved.');
    }
    return $title;
  }

  /**
   * A description as it is kept: its line ends are the plain ones.
   */
  private static function description(string $description): string {
    return self::checked('description', trim(str_replace(["\r\n", "\r"], "\n", $description)), self::DESCRIPTION);
  }

  /**
   * Tags as they are kept: each one line, none empty, none twice.
   *
   * @param array<array-key, mixed> $tags
   *   The tags as given.
   *
   * @return list<string>
   *   The tags.
   */
  private static function tags(array $tags): array {
    $kept = [];
    foreach ($tags as $tag) {
      if (!is_string($tag) || !mb_check_encoding($tag, 'UTF-8')) {
        throw CockpitError::invalid('a tag is not valid UTF-8. Nothing was saved.');
      }
      $tag = self::line($tag);
      if ($tag === '') {
        continue;
      }
      $length = mb_strlen($tag, 'UTF-8');
      if ($length > self::TAG) {
        throw CockpitError::invalid(sprintf('the tag "%s…" is %s characters, and a tag is at most %d. Nothing was saved.', mb_substr($tag, 0, 20), number_format($length), self::TAG));
      }
      if (str_contains($tag, ',')) {
        throw CockpitError::invalid(sprintf('the tag "%s" holds a comma, and a tag holds none: give each tag on its own. Nothing was saved.', $tag));
      }
      $kept[mb_strtolower($tag)] ??= $tag;
    }
    if (count($kept) > self::TAGS) {
      throw CockpitError::invalid(sprintf('a to-do has at most %d tags, and this one was given %d. Nothing was saved.', self::TAGS, count($kept)));
    }
    return array_values($kept);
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
   *   What the words are: title, description.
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
      throw CockpitError::invalid(sprintf('the %s is %s characters, and a to-do\'s %s is at most %s. Nothing was saved.', $what, number_format($length), $what, number_format($most)));
    }
    return $words;
  }

}
