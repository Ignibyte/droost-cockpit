<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Removal;
use Droost\Cockpit\Entity\ResearchPiece;
use Droost\Cockpit\Support\Time;

/**
 * Research: what a seat found when it was asked to look into something.
 *
 * A piece of research is kept as a scratchpad is: for one project or for
 * every project, written by a seat or a person, rewritten in place at a
 * revision its writer must name, and removed by a person only. Whoever may
 * use its project reads and rewrites it; one of no project is everyone's.
 * Another project's is answered as one that is not there.
 *
 * What it holds that a scratchpad does not ask for is in parts of its own,
 * so a reader finds each in the same place every time: the question that
 * was asked, the sources that were checked, what is verified, what is only
 * inferred, how old the data is, and the decisions left open. A title and
 * the question are needed. Any other part may be empty, and the page says
 * of an empty one that it is missing.
 *
 * Research can be turned off for the whole cockpit (COCKPIT_RESEARCH=0):
 * then it has no page, no link and no tool. These rules, and the rows, are
 * as they were, for when it is turned on again.
 */
final class Research {

  /**
   * The parts of a piece, in the order its page shows them.
   *
   * Each: what its heading says, the most characters it has, and whether
   * it is kept on one line.
   */
  public const PARTS = [
    'question' => ['The question asked', 2000, FALSE],
    'sources' => ['Sources checked', 100000, FALSE],
    'verified' => ['Verified', 100000, FALSE],
    'inferred' => ['Only inferred', 100000, FALSE],
    'age' => ['How old the data is', 255, TRUE],
    'decisions' => ['Decisions left open', 100000, FALSE],
    'body' => ['Findings', 500000, FALSE],
  ];

  /**
   * The most characters a title has.
   */
  public const TITLE = 120;

  public function __construct(
    private readonly Unit $unit,
    private readonly Members $members,
    private readonly Removals $removals,
    private readonly bool $researchOn,
  ) {}

  /**
   * Whether this cockpit has Research: its pages, its link and its tools.
   */
  public function on(): bool {
    return $this->researchOn;
  }

  /**
   * Writes a new piece of research.
   *
   * @param int|null $projectId
   *   The project it is about, or NULL for every project.
   * @param array<string, string> $parts
   *   Its `title` and its `question`, and any of `sources`, `verified`,
   *   `inferred`, `age`, `decisions` and `body`; one left out is empty.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who writes it: a seat or a person who may use the project.
   *
   * @return array<string, mixed>
   *   The piece, whole.
   */
  public function write(?int $projectId, array $parts, ActorInterface $by): array {
    $project = NULL;
    if ($projectId !== NULL) {
      Members::within($projectId, $by);
      $project = $this->unit->em->find(Project::class, $projectId);
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project.');
      }
    }
    $title = self::title($parts['title'] ?? '');
    $kept = [];
    foreach (array_keys(self::PARTS) as $part) {
      $kept[$part] = self::part($part, $parts[$part] ?? '');
    }
    $piece = new ResearchPiece(
      $project,
      $title,
      $kept['question'],
      $kept['sources'],
      $kept['verified'],
      $kept['inferred'],
      $kept['age'],
      $kept['decisions'],
      $kept['body'],
      mb_substr($by->actorName(), 0, 190),
      $by->isPerson(),
    );
    $this->unit->atomic(fn () => $this->unit->em->persist($piece));
    return self::shape($piece);
  }

  /**
   * Rewrites a piece in place, if it is as its writer read it.
   *
   * @param int $id
   *   The piece.
   * @param int $revision
   *   The revision the writer read. Refused when it is at another by now:
   *   nothing is saved then.
   * @param array<string, string> $parts
   *   The parts that change, each whole: any of `title`, `question`,
   *   `sources`, `verified`, `inferred`, `age`, `decisions` and `body`.
   *   One left out stays as it was.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who rewrites it: a seat or a person who reaches it.
   *
   * @return array<string, mixed>
   *   The piece, whole, at its new revision.
   */
  public function rewrite(int $id, int $revision, array $parts, ActorInterface $by): array {
    $piece = $this->entity($id, $by);
    // Every check comes before anything is changed, so a refusal leaves
    // the piece in memory as the database has it.
    $title = isset($parts['title']) ? self::title($parts['title']) : $piece->title;
    $kept = [];
    foreach (array_keys(self::PARTS) as $part) {
      if (isset($parts[$part])) {
        $kept[$part] = self::part($part, $parts[$part]);
      }
    }
    $this->unit->atomic(function () use ($piece, $revision, $title, $kept, $by): void {
      // The row is held until this unit is kept: of two rewrites that read
      // the same revision, the second waits here and is then refused.
      $row = $this->unit->em->getConnection()->fetchAssociative('SELECT revision, updated_by FROM research WHERE id = ? FOR UPDATE', [$piece->id]);
      $at = is_array($row) && is_numeric($row['revision'] ?? NULL) ? (int) $row['revision'] : 0;
      if ($at !== $revision) {
        $last = is_array($row) && is_string($row['updated_by'] ?? NULL) ? $row['updated_by'] : $piece->updatedBy;
        throw CockpitError::conflict(sprintf('research %d was rewritten since you read it: it is at revision %d, last written by %s, and you read revision %d. Nothing was saved. Read it again and make your change to what it says now.', $piece->id, $at, $last, $revision));
      }
      $piece->title = $title;
      $piece->question = $kept['question'] ?? $piece->question;
      $piece->sources = $kept['sources'] ?? $piece->sources;
      $piece->verified = $kept['verified'] ?? $piece->verified;
      $piece->inferred = $kept['inferred'] ?? $piece->inferred;
      $piece->age = $kept['age'] ?? $piece->age;
      $piece->decisions = $kept['decisions'] ?? $piece->decisions;
      $piece->body = $kept['body'] ?? $piece->body;
      $piece->revision = $at + 1;
      $piece->updatedBy = mb_substr($by->actorName(), 0, 190);
      $piece->byPerson = $by->isPerson();
      $piece->updatedAt = Time::now();
    });
    return self::shape($piece);
  }

  /**
   * Removes a piece, on a person's word: it is hidden, and kept.
   *
   * @param int $id
   *   The piece.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who removes it: a person who reaches it.
   * @param string $reason
   *   Why, for the removals log.
   */
  public function remove(int $id, ActorInterface $by, string $reason = ''): Removal {
    Removals::byPerson($by);
    $piece = $this->entity($id, $by);
    return $this->unit->atomic(function () use ($piece, $by, $reason): Removal {
      $piece->removedAt = Time::now();
      $piece->removedBy = mb_substr($by->actorName(), 0, 190);
      return $this->removals->record(Removal::RESEARCH, (string) $piece->id, $piece->title, $piece->project, $by, $reason, sprintf('at revision %d', $piece->revision));
    });
  }

  /**
   * One piece, whole, with the revision a rewrite of it must name.
   *
   * @return array<string, mixed>
   *   The piece.
   */
  public function get(int $id, ActorInterface $by): array {
    return self::shape($this->entity($id, $by));
  }

  /**
   * One piece's entity, or the cockpit's "no research".
   *
   * One that was removed, one of a removed project, and one of a project
   * the actor may not use are all answered as one that is not there.
   */
  public function entity(int $id, ActorInterface $by): ResearchPiece {
    $piece = $this->unit->em->find(ResearchPiece::class, $id);
    if ($piece === NULL || $piece->removedAt !== NULL || $piece->project?->removedAt !== NULL || ($piece->project !== NULL && !$by->mayUse($piece->project->id))) {
      throw CockpitError::notFound(sprintf('no research %d.', $id));
    }
    return $piece;
  }

  /**
   * The pieces an actor reaches, the newest written first.
   *
   * Those of the projects the actor may use, and those of no project.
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
   *   Each piece with its title, its question and how old its data is, and
   *   none of its longer parts; none removed, none of a removed project.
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
      ->select('r.id', 'r.title', 'r.question', 'r.age', 'r.author', 'r.updatedBy', 'r.byPerson', 'r.revision', 'r.createdAt', 'r.updatedAt', 'p.slug')
      ->from(ResearchPiece::class, 'r')
      ->leftJoin('r.project', 'p')
      ->where('r.removedAt IS NULL')
      ->andWhere('p.removedAt IS NULL')
      ->orderBy('r.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($projects === []) {
      $query->andWhere('r.project IS NULL');
    }
    else {
      $query->andWhere('r.project IN (:projects) OR r.project IS NULL')->setParameter('projects', $projects);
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
        'question' => self::text($row['question'] ?? NULL),
        'age' => self::text($row['age'] ?? NULL),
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
   * A piece as the cockpit answers it, whole.
   *
   * @return array<string, mixed>
   *   The piece, with every part and its revision, and `missing`: the
   *   parts nobody wrote.
   */
  public static function shape(ResearchPiece $piece): array {
    $parts = self::parts($piece);
    return [
      'id' => $piece->id,
      'project' => $piece->project?->slug,
      'title' => $piece->title,
    ] + $parts + [
      'missing' => array_keys(array_filter($parts, static fn (string $words): bool => trim($words) === '')),
      'author' => $piece->author,
      'updated_by' => $piece->updatedBy,
      'by_person' => $piece->byPerson,
      'revision' => $piece->revision,
      'created_at' => Time::text($piece->createdAt),
      'updated_at' => Time::text($piece->updatedAt),
    ];
  }

  /**
   * A piece's parts by name, in the order its page shows them.
   *
   * @return array<string, string>
   *   Each part's words; '' for one nobody wrote.
   */
  public static function parts(ResearchPiece $piece): array {
    return [
      'question' => $piece->question,
      'sources' => $piece->sources,
      'verified' => $piece->verified,
      'inferred' => $piece->inferred,
      'age' => $piece->age,
      'decisions' => $piece->decisions,
      'body' => $piece->body,
    ];
  }

  /**
   * A title as it is kept: one line, with something in it.
   */
  private static function title(string $title): string {
    $title = self::checked('title', self::line($title), self::TITLE);
    if ($title === '') {
      throw CockpitError::invalid('a piece of research needs a title. Nothing was saved.');
    }
    return $title;
  }

  /**
   * A part as it is kept.
   *
   * One that is a line is on one line. Any other keeps its lines, and its
   * line ends are the plain ones: a form sends each as two characters, and
   * they are counted, and kept, as one. The question has something in it.
   */
  private static function part(string $part, string $words): string {
    [, $most, $line] = self::PARTS[$part] ?? ['', 0, TRUE];
    $words = $line ? self::line($words) : str_replace(["\r\n", "\r"], "\n", $words);
    if ($part === 'question') {
      $words = trim($words);
      if ($words === '') {
        throw CockpitError::invalid('a piece of research needs the question that was asked. Nothing was saved.');
      }
    }
    return self::checked($part === 'body' ? 'findings' : $part, $words, $most);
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
   *   What the words are: title, question, sources, and so on.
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
      throw CockpitError::invalid(sprintf('the %s is %s characters, and a piece of research\'s %s is at most %s. Nothing was saved.', $what, number_format($length), $what, number_format($most)));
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
