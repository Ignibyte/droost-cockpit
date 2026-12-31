<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Page;
use Droost\Cockpit\Entity\PageVersion;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Removal;
use Droost\Cockpit\Support\Time;

/**
 * Pages: the long writing of the cockpit, in Markdown.
 *
 * A page is a note (a working document: where a piece of work stands, a
 * plan to read), a piece of research (what was found when something was
 * looked into) or a report (figures, a summary, a chart): its kind says
 * which, and is a label and nothing more. A seat writes one through a tool
 * and a person on the page, and either rewrites it. It is for one project
 * or for every project, rewritten at a revision its writer must name, and
 * removed by a person only. Whoever may use its project reads and rewrites
 * it; one of no project is everyone's. Another project's is answered as
 * one that is not there.
 *
 * Every version is kept: each write and each rewrite adds a PageVersion,
 * which is never rewritten, and any of them is read by its revision. And
 * what a page may hold is held to before it is saved: PageContent refuses
 * markup, script, images, a component there is none of and one that cannot
 * be drawn, and says that a page which needs more is an extension.
 *
 * Scratchpads and research were kinds of their own once, each with a table.
 * They were carried into the pages (`carriedFrom` says what each was), and
 * the addresses they had lead to the page by carried().
 *
 * Pages can be turned off for the whole cockpit (COCKPIT_PAGES=0): then
 * they have no address, no link and no tool. These rules, and the rows, are
 * as they were, for when they are turned on again.
 */
final class Pages {

  /**
   * The kinds a page is of, each with the name the pages show for it.
   */
  public const KINDS = [
    'note' => 'Note',
    'research' => 'Research',
    'report' => 'Report',
  ];

  /**
   * The headings a new piece of research starts with, in their order.
   *
   * They are the parts a piece of research had when it was a thing of its
   * own. Nothing holds a page to them once it is written.
   */
  public const RESEARCH = [
    'question' => 'The question asked',
    'sources' => 'Sources checked',
    'verified' => 'Verified',
    'inferred' => 'Only inferred',
    'decisions' => 'Decisions left open',
    'body' => 'Findings',
  ];

  /**
   * What a scratchpad or a piece of research is carried from, by its name.
   */
  public const CARRIED = ['scratchpad', 'research'];

  /**
   * The most characters a title has, a summary, a source line and the content.
   */
  public const TITLE = 120;
  public const SUMMARY = 400;
  public const SOURCE = 255;
  public const CONTENT = 500000;

  public function __construct(
    private readonly Unit $unit,
    private readonly Members $members,
    private readonly Removals $removals,
    private readonly PageContent $holds,
    public readonly PageComponents $components,
    private readonly bool $pagesOn,
  ) {}

  /**
   * Whether this cockpit has Pages: their addresses, link and tools.
   */
  public function on(): bool {
    return $this->pagesOn;
  }

  /**
   * Writes a new page.
   *
   * @param int|null $projectId
   *   The project it is about, or NULL for every project.
   * @param string $kind
   *   One of KINDS' keys.
   * @param string $title
   *   One line.
   * @param string $summary
   *   What it holds, in a few lines; may be empty.
   * @param string $source
   *   Where its content came from and how old that is; may be empty.
   * @param string $content
   *   Markdown and components, and nothing PageContent refuses.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who writes it: a seat or a person who may use the project.
   *
   * @return array<string, mixed>
   *   The page, without its content.
   */
  public function write(?int $projectId, string $kind, string $title, string $summary, string $source, string $content, ActorInterface $by): array {
    $project = NULL;
    if ($projectId !== NULL) {
      Members::within($projectId, $by);
      $project = $this->unit->em->find(Project::class, $projectId);
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project.');
      }
    }
    $kind = self::kind($kind);
    $title = self::title($title);
    $summary = self::checked('summary', trim(self::plain($summary)), self::SUMMARY);
    $source = self::checked('source', self::line($source), self::SOURCE);
    $content = $this->content($content);
    $page = new Page($project, $kind, $title, $summary, $source, $content, mb_substr($by->actorName(), 0, 190), $by->isPerson());
    $this->unit->atomic(function () use ($page): void {
      $this->unit->em->persist($page);
      $this->unit->em->persist(new PageVersion($page, 1, $page->title, $page->summary, $page->source, $page->content, $page->author, $page->byPerson));
    });
    return self::shape($page);
  }

  /**
   * Rewrites a page, if it is as its writer read it; what it was is kept.
   *
   * @param int $id
   *   The page.
   * @param int $revision
   *   The revision the writer read. Refused when it is at another by now:
   *   nothing is saved then.
   * @param array{title?: string, kind?: string, summary?: string, source?: string, content?: string} $changes
   *   What changes, each whole: any of the title, the kind, the summary,
   *   the source and the content. One left out stays as it was.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who rewrites it: a seat or a person who reaches it.
   *
   * @return array<string, mixed>
   *   The page at its new revision, without its content.
   */
  public function rewrite(int $id, int $revision, array $changes, ActorInterface $by): array {
    $page = $this->entity($id, $by);
    // Every check comes before anything is changed, so a refusal leaves
    // the page in memory as the database has it.
    if (array_intersect_key($changes, array_flip(['title', 'kind', 'summary', 'source', 'content'])) === []) {
      throw CockpitError::invalid('a rewrite says what changes: any of the title, the kind, the summary, the source and the content. Nothing was saved.');
    }
    $kind = isset($changes['kind']) ? self::kind($changes['kind']) : $page->kind;
    $title = isset($changes['title']) ? self::title($changes['title']) : $page->title;
    $summary = isset($changes['summary']) ? self::checked('summary', trim(self::plain($changes['summary'])), self::SUMMARY) : $page->summary;
    $source = isset($changes['source']) ? self::checked('source', self::line($changes['source']), self::SOURCE) : $page->source;
    $content = isset($changes['content']) ? $this->content($changes['content']) : $page->content;
    $this->unit->atomic(function () use ($page, $revision, $kind, $title, $summary, $source, $content, $by): void {
      // The row is held until this unit is kept: of two rewrites that read
      // the same revision, the second waits here and is then refused.
      $row = $this->unit->em->getConnection()->fetchAssociative('SELECT revision, updated_by FROM pages WHERE id = ? FOR UPDATE', [$page->id]);
      $at = is_array($row) && is_numeric($row['revision'] ?? NULL) ? (int) $row['revision'] : 0;
      if ($at !== $revision) {
        $last = is_array($row) && is_string($row['updated_by'] ?? NULL) ? $row['updated_by'] : $page->updatedBy;
        throw CockpitError::conflict(sprintf('page %d was rewritten since you read it: it is at revision %d, last written by %s, and you read revision %d. Nothing was saved. Read it again and make your change to what it says now.', $page->id, $at, $last, $revision));
      }
      $page->kind = $kind;
      $page->title = $title;
      $page->summary = $summary;
      $page->source = $source;
      $page->content = $content;
      $page->revision = $at + 1;
      $page->updatedBy = mb_substr($by->actorName(), 0, 190);
      $page->byPerson = $by->isPerson();
      $page->updatedAt = Time::now();
      $this->unit->em->persist(new PageVersion($page, $page->revision, $title, $summary, $source, $content, $page->updatedBy, $page->byPerson));
    });
    return self::shape($page);
  }

  /**
   * Removes a page, on a person's word: it is hidden, and kept.
   *
   * @param int $id
   *   The page.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who removes it: a person who reaches it.
   * @param string $reason
   *   Why, for the removals log.
   */
  public function remove(int $id, ActorInterface $by, string $reason = ''): Removal {
    Removals::byPerson($by);
    $page = $this->entity($id, $by);
    return $this->unit->atomic(function () use ($page, $by, $reason): Removal {
      $page->removedAt = Time::now();
      $page->removedBy = mb_substr($by->actorName(), 0, 190);
      return $this->removals->record(Removal::PAGE, (string) $page->id, $page->title, $page->project, $by, $reason, sprintf('at revision %d', $page->revision));
    });
  }

  /**
   * One page, whole, as it stands or as it stood at an earlier revision.
   *
   * @param int $id
   *   The page.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who reads.
   * @param int|null $revision
   *   An earlier revision, or NULL for the page as it stands.
   *
   * @return array<string, mixed>
   *   The page with its content, the revision that is answered, the
   *   revision the page is at (`current_revision`: a rewrite names that
   *   one), and `versions`: every version, the newest first.
   */
  public function get(int $id, ActorInterface $by, ?int $revision = NULL): array {
    $page = $this->entity($id, $by);
    $version = $revision === NULL || $revision === $page->revision ? NULL : $this->version($page, $revision);
    $whole = self::shape($page);
    if ($version !== NULL) {
      $whole = [
        'title' => $version->title,
        'summary' => $version->summary,
        'source' => $version->source,
        'updated_by' => $version->author,
        'by_person' => $version->byPerson,
        'revision' => $version->revision,
        'updated_at' => Time::text($version->createdAt),
      ] + $whole;
    }
    return [
      'id' => $whole['id'],
      'project' => $whole['project'],
      'title' => $whole['title'],
      'content' => $version === NULL ? $page->content : $version->content,
    ] + $whole + [
      'current_revision' => $page->revision,
      'versions' => $this->versions($page),
    ];
  }

  /**
   * One page's entity, or the cockpit's "no page".
   *
   * One that was removed, one of a removed project, and one of a project
   * the actor may not use are all answered as one that is not there.
   */
  public function entity(int $id, ActorInterface $by): Page {
    $page = $this->unit->em->find(Page::class, $id);
    if ($page === NULL || $page->removedAt !== NULL || $page->project?->removedAt !== NULL || ($page->project !== NULL && !$by->mayUse($page->project->id))) {
      throw CockpitError::notFound(sprintf('no page %d.', $id));
    }
    return $page;
  }

  /**
   * The page a scratchpad or a piece of research was carried to.
   *
   * @param string $from
   *   What it was: one of CARRIED.
   * @param int $id
   *   The id it had then.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who asks.
   *
   * @return \Droost\Cockpit\Entity\Page
   *   The page; when there is none the actor reaches, the cockpit's "no
   *   such", in the words of what was asked for.
   */
  public function carried(string $from, int $id, ActorInterface $by): Page {
    $none = CockpitError::notFound(sprintf('no %s %d.', $from === 'research' ? 'piece of research' : 'scratchpad', $id));
    if (!in_array($from, self::CARRIED, TRUE)) {
      throw $none;
    }
    $page = $this->unit->em->getRepository(Page::class)->findOneBy(['carriedFrom' => $from . ':' . $id]);
    if ($page === NULL) {
      throw $none;
    }
    try {
      return $this->entity($page->id, $by);
    }
    catch (CockpitError) {
      throw $none;
    }
  }

  /**
   * What a new page of a kind starts with: research's headings, or nothing.
   */
  public static function template(string $kind): string {
    if ($kind !== 'research') {
      return '';
    }
    return implode("\n\n", array_map(static fn (string $heading): string => '## ' . $heading, self::RESEARCH)) . "\n";
  }

  /**
   * A page as it stood at one revision, or the cockpit's "no revision".
   */
  public function version(Page $page, int $revision): PageVersion {
    $version = $this->unit->em->getRepository(PageVersion::class)->findOneBy(['page' => $page, 'revision' => $revision]);
    if ($version === NULL) {
      throw CockpitError::notFound(sprintf('page %d has no revision %d: it is at revision %d.', $page->id, $revision, $page->revision));
    }
    return $version;
  }

  /**
   * Every version of a page, the newest first, without its content.
   *
   * @return list<array{revision: int, title: string, written_by: string, by_person: bool, written_at: string}>
   *   Each version: its revision, its title then, who wrote it and when.
   */
  public function versions(Page $page): array {
    $versions = [];
    foreach ($this->unit->em->getRepository(PageVersion::class)->findBy(['page' => $page], ['revision' => 'DESC']) as $version) {
      $versions[] = [
        'revision' => $version->revision,
        'title' => $version->title,
        'written_by' => $version->author,
        'by_person' => $version->byPerson,
        'written_at' => Time::text($version->createdAt),
      ];
    }
    return $versions;
  }

  /**
   * The pages an actor reaches, the newest written first.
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
   * @param string|null $kind
   *   One of KINDS' keys, for the pages of that kind; NULL for every kind.
   *
   * @return list<array<string, mixed>>
   *   Each page without its content; none removed, none of a removed
   *   project.
   */
  public function latest(ActorInterface $by, ?int $projectId = NULL, int $limit = 100, ?string $kind = NULL): array {
    $projects = $this->members->ids($by);
    if ($projectId !== NULL) {
      if (!in_array($projectId, $projects, TRUE)) {
        throw CockpitError::notFound('no such project.');
      }
      $projects = [$projectId];
    }
    $query = $this->unit->em->createQueryBuilder()
      ->select('g.id', 'g.kind', 'g.title', 'g.summary', 'g.source', 'g.author', 'g.updatedBy', 'g.byPerson', 'g.revision', 'g.createdAt', 'g.updatedAt', 'p.slug')
      ->from(Page::class, 'g')
      ->leftJoin('g.project', 'p')
      ->where('g.removedAt IS NULL')
      ->andWhere('p.removedAt IS NULL')
      // The newest written first. A page carried from a scratchpad or a
      // piece of research keeps the day it was written, so it stands
      // where it stood, whatever id it was given.
      ->orderBy('g.createdAt', 'DESC')
      ->addOrderBy('g.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($kind !== NULL) {
      $query->andWhere('g.kind = :kind')->setParameter('kind', self::kind($kind));
    }
    if ($projects === []) {
      $query->andWhere('g.project IS NULL');
    }
    else {
      $query->andWhere('g.project IN (:projects) OR g.project IS NULL')->setParameter('projects', $projects);
    }
    $rows = $query->getQuery()->getArrayResult();
    $latest = [];
    foreach ($rows as $row) {
      if (!is_array($row)) {
        continue;
      }
      $id = is_numeric($row['id'] ?? NULL) ? (int) $row['id'] : 0;
      $latest[] = [
        'id' => $id,
        'project' => is_string($row['slug'] ?? NULL) ? $row['slug'] : NULL,
        'kind' => self::text($row['kind'] ?? NULL),
        'title' => self::text($row['title'] ?? NULL),
        'summary' => self::text($row['summary'] ?? NULL),
        'source' => self::text($row['source'] ?? NULL),
        'path' => self::path($id),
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
   * A page as the cockpit answers it, without its content.
   *
   * @return array<string, mixed>
   *   The page: its id, its project, its kind, its title, its summary and
   *   source, its address, who wrote it and who last did, and its revision.
   */
  public static function shape(Page $page): array {
    return [
      'id' => $page->id,
      'project' => $page->project?->slug,
      'kind' => $page->kind,
      'title' => $page->title,
      'summary' => $page->summary,
      'source' => $page->source,
      'path' => self::path($page->id),
      'author' => $page->author,
      'updated_by' => $page->updatedBy,
      'by_person' => $page->byPerson,
      'revision' => $page->revision,
      'created_at' => Time::text($page->createdAt),
      'updated_at' => Time::text($page->updatedAt),
    ];
  }

  /**
   * A page's address, under the cockpit's own.
   */
  public static function path(int $id): string {
    return '/pages/' . $id;
  }

  /**
   * A kind as it is kept, or a refusal that names the kinds there are.
   */
  public static function kind(string $kind): string {
    $kind = strtolower(trim($kind));
    if (!isset(self::KINDS[$kind])) {
      throw CockpitError::invalid(sprintf('a page\'s kind is one of %s, and not %s. Nothing was saved.', implode(', ', array_keys(self::KINDS)), json_encode(mb_substr($kind, 0, 40), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)));
    }
    return $kind;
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
   * Words with the plain line ends: a form sends each as two characters.
   */
  private static function plain(string $words): string {
    return str_replace(["\r\n", "\r"], "\n", $words);
  }

  /**
   * A title as it is kept: one line, with something in it.
   */
  private static function title(string $title): string {
    $title = self::checked('title', self::line($title), self::TITLE);
    if ($title === '') {
      throw CockpitError::invalid('a page needs a title. Nothing was saved.');
    }
    return $title;
  }

  /**
   * Content as it is kept, or a refusal of what a page may not hold.
   *
   * Its line ends are the plain ones: a form sends each as two characters.
   */
  private function content(string $content): string {
    $content = self::checked('content', self::plain($content), self::CONTENT);
    if (trim($content) === '') {
      throw CockpitError::invalid('a page needs content. Nothing was saved.');
    }
    $this->holds->check($content);
    return $content;
  }

  /**
   * Refuses words that are not valid UTF-8, or longer than they may be.
   */
  private static function checked(string $what, string $words, int $most): string {
    if (!mb_check_encoding($words, 'UTF-8')) {
      throw CockpitError::invalid(sprintf('the %s is not valid UTF-8. Nothing was saved.', $what));
    }
    $length = mb_strlen($words, 'UTF-8');
    if ($length > $most) {
      throw CockpitError::invalid(sprintf('the %s is %s characters, and a page\'s %s is at most %s. Nothing was saved.', $what, number_format($length), $what, number_format($most)));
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
