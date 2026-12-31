<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Removal;
use Droost\Cockpit\Entity\Spec;
use Droost\Cockpit\Entity\SpecRevision;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Event\SpecSaved;
use Droost\Cockpit\Support\Time;

/**
 * The specs: what is to be built, in words, with every change kept.
 *
 * Anyone in a project may write a spec or a new revision of one: a person
 * on its page, or a seat that drafts it. A revision never changes. A spec
 * that changes is a draft again, and approving it is a manager's: a person
 * signed in, or a person's desktop app on their word.
 *
 * A spec no longer wanted is retired, and stays on its page. One made by
 * mistake is removed by a person: hidden and kept with its revisions, and
 * its short name free for a new spec.
 */
final class Specs {

  public function __construct(
    private readonly Unit $unit,
    private readonly Removals $removals,
  ) {}

  /**
   * Writes a spec, or a new revision of one.
   *
   * @param int $projectId
   *   The project.
   * @param string $slug
   *   Its short name; '' to make one from the title.
   * @param string $title
   *   Its title.
   * @param string $body
   *   Its text, Markdown.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who writes it.
   * @param string $note
   *   What changed, in a line.
   *
   * @return array<string, mixed>
   *   The spec as it now stands.
   */
  public function save(int $projectId, string $slug, string $title, string $body, ActorInterface $by, string $note = ''): array {
    Members::within($projectId, $by);
    $title = trim($title);
    $slug = self::slug($slug !== '' ? $slug : $title);
    if ($slug === '') {
      throw CockpitError::invalid('a spec needs a title, or a short name of lower case letters, digits and dashes.');
    }
    if (trim($body) === '') {
      throw CockpitError::invalid('a spec needs its text.');
    }
    if (strlen($body) > 1048576) {
      throw CockpitError::tooLarge('a spec is at most 1 MiB.');
    }
    $project = $this->unit->em->find(Project::class, $projectId);
    if ($project === NULL || $project->removedAt !== NULL) {
      throw CockpitError::notFound('no such project.');
    }
    $spec = $this->find($projectId, $slug);
    if ($spec === NULL && $title === '') {
      throw CockpitError::invalid('a new spec needs a title.');
    }
    if ($spec !== NULL && $spec->body === $body && ($title === '' || $spec->title === $title)) {
      return $this->shape($spec, TRUE);
    }
    $this->unit->atomic(function () use (&$spec, $project, $slug, $title, $body, $by, $note): void {
      if ($spec === NULL) {
        $spec = new Spec($project, $slug, mb_substr($title, 0, 255));
        $this->unit->em->persist($spec);
      }
      elseif ($title !== '') {
        $spec->title = mb_substr($title, 0, 255);
      }
      $spec->revision++;
      $spec->body = $body;
      $spec->status = 'draft';
      $spec->updatedBy = mb_substr($by->actorName(), 0, 190);
      $spec->updatedAt = Time::now();
      $revision = new SpecRevision($spec, $spec->revision, $spec->title, $body, $spec->updatedBy, $by->isPerson(), mb_substr(trim($note), 0, 255));
      $this->unit->em->persist($revision);
      $this->unit->raise(new SpecSaved($spec, $revision, $by));
    });
    assert($spec instanceof Spec);
    return $this->shape($spec, TRUE);
  }

  /**
   * Keeps the spec a droost run wrote for a ticket, under the ticket's key.
   *
   * A run's spec is a file droost writes in the project's checkout. This
   * keeps what that file says as a spec of the project whose short name is
   * the ticket's key in lower case, so one ticket has one spec however many
   * runs it has, and each change is a revision. The same text sent again
   * adds nothing. The ticket is not made to build it: it is found by its
   * name, and the queue does not wait for it to be approved.
   *
   * @param int $projectId
   *   The project.
   * @param string $key
   *   The ticket the run is on.
   * @param string $body
   *   The spec's text, Markdown.
   * @param string $title
   *   Its title; '' for the text's first heading, or the ticket's key when
   *   it has none.
   * @param string $run
   *   The run's id, for the revision's note; '' when it is not known.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who sends it.
   *
   * @return array{spec: string, revision: int, changed: bool}
   *   The spec's short name, its revision, and whether this added one.
   */
  public function keep(int $projectId, string $key, string $body, string $title, string $run, ActorInterface $by): array {
    Members::within($projectId, $by);
    $ticket = $this->unit->em->getRepository(Ticket::class)->findOneBy([
      'project' => $projectId,
      'key' => trim($key),
      'removedAt' => NULL,
    ]);
    if ($ticket === NULL) {
      throw CockpitError::notFound(sprintf('no ticket %s.', $key));
    }
    $slug = self::slug($ticket->key);
    $had = $this->find($projectId, $slug);
    if ($had !== NULL && $had->body === $body) {
      return ['spec' => $had->slug, 'revision' => $had->revision, 'changed' => FALSE];
    }
    $title = trim($title);
    if ($title === '') {
      $title = preg_match('/^ {0,3}#{1,6}[ \t]+(.*?)[ \t#]*$/m', $body, $heading) === 1 && trim($heading[1]) !== '' ? trim($heading[1]) : $ticket->key;
    }
    $run = mb_substr(trim($run), 0, 100);
    $this->save($projectId, $slug, $title, $body, $by, $run === '' ? 'from a droost run' : 'from the droost run ' . $run);
    $spec = $this->entity($projectId, $slug);
    return ['spec' => $spec->slug, 'revision' => $spec->revision, 'changed' => TRUE];
  }

  /**
   * Whether the spec kept for a ticket has a revision with this very text.
   *
   * A command that reads a folder of runs a second time asks this: a run's
   * spec that is already a revision is not written again.
   */
  public function keeps(int $projectId, string $key, string $body): bool {
    $spec = $this->find($projectId, self::slug($key));
    if ($spec === NULL) {
      return FALSE;
    }
    foreach ($this->revisions($spec) as $revision) {
      if ($revision->body === $body) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * The spec to read for a ticket: the one it builds, or the one kept for it.
   *
   * A ticket that names a spec it builds has that one. Any other has the
   * spec kept under its key, when a run's spec was kept (keep()).
   */
  public function of(Ticket $ticket): ?Spec {
    if ($ticket->spec !== NULL) {
      return $ticket->spec->removedAt === NULL ? $ticket->spec : NULL;
    }
    return $this->find($ticket->project->id, self::slug($ticket->key));
  }

  /**
   * The ticket a spec is kept for: the one whose key is its short name.
   *
   * NULL when no ticket has that key, and when the ticket builds a spec it
   * names: that ticket shows the one it builds.
   */
  public function keptFor(Spec $spec): ?Ticket {
    if (preg_match('/-(\d+)$/', $spec->slug, $m) !== 1) {
      return NULL;
    }
    $found = $this->unit->em->getRepository(Ticket::class)->findBy([
      'project' => $spec->project,
      'number' => (int) $m[1],
      'removedAt' => NULL,
    ]);
    foreach ($found as $ticket) {
      if ($ticket->spec === NULL && self::slug($ticket->key) === $spec->slug) {
        return $ticket;
      }
    }
    return NULL;
  }

  /**
   * Changes a spec's state: approved, retired, or a draft again.
   *
   * @return array<string, mixed>
   *   The spec as it now stands.
   */
  public function mark(int $projectId, string $slug, string $status, ActorInterface $by): array {
    Members::within($projectId, $by);
    if (!$by->isManager()) {
      throw CockpitError::forbidden('approving or retiring a spec is a manager\'s: an agent\'s seat writes a revision and says so in a comment.');
    }
    if (!in_array($status, Spec::STATES, TRUE)) {
      throw CockpitError::invalid(sprintf('a spec is %s, not "%s".', implode(', ', Spec::STATES), $status));
    }
    $spec = $this->entity($projectId, $slug);
    if ($spec->status === $status) {
      return $this->shape($spec, TRUE);
    }
    $spec->status = $status;
    $spec->updatedAt = Time::now();
    if ($status === 'approved') {
      $spec->approvedRevision = $spec->revision;
      $spec->approvedBy = mb_substr($by->actorName(), 0, 190);
    }
    $this->unit->atomic(fn () => $this->unit->raise(new SpecSaved($spec, NULL, $by)));
    return $this->shape($spec, TRUE);
  }

  /**
   * Removes a spec, on a person's word: it is hidden, and kept.
   *
   * Refused while a ticket that is not removed builds it: the person
   * retires it instead, or changes what those tickets build. Its revisions
   * are kept, and its short name is free for a new spec.
   *
   * @param int $projectId
   *   The project.
   * @param string $slug
   *   The spec.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who removes it: a person in the project.
   * @param string $reason
   *   Why, for the removals log.
   */
  public function remove(int $projectId, string $slug, ActorInterface $by, string $reason = ''): Removal {
    Removals::byPerson($by);
    Members::within($projectId, $by);
    $spec = $this->entity($projectId, $slug);
    $building = array_map(static fn (Ticket $ticket): string => $ticket->key, $this->tickets($spec));
    if ($building !== []) {
      throw CockpitError::conflict(sprintf('%s %s the spec %s: retire the spec instead, or change what %s first.', implode(', ', $building), count($building) === 1 ? 'builds' : 'build', $spec->slug, count($building) === 1 ? 'it builds' : 'they build'));
    }
    $revisions = count($this->revisions($spec));
    return $this->unit->atomic(function () use ($spec, $by, $reason, $revisions): Removal {
      $spec->removedAt = Time::now();
      $spec->removedBy = mb_substr($by->actorName(), 0, 190);
      $spec->live = NULL;
      return $this->removals->record(Removal::SPEC, $spec->slug, $spec->title, $spec->project, $by, $reason, sprintf('with %d revision%s', $revisions, $revisions === 1 ? '' : 's'));
    });
  }

  /**
   * One spec, whole; or as it stood at one revision.
   *
   * @return array<string, mixed>
   *   The spec.
   */
  public function get(int $projectId, string $slug, ?int $revision = NULL): array {
    $spec = $this->entity($projectId, $slug);
    $shape = $this->shape($spec, TRUE);
    if ($revision !== NULL && $revision !== $spec->revision) {
      $then = $this->revision($spec, $revision);
      $shape = ['title' => $then->title, 'body' => $then->body, 'shown_revision' => $then->number] + $shape;
    }
    return $shape + [
      'revisions' => array_map(static fn (SpecRevision $r): array => [
        'number' => $r->number,
        'author' => $r->author,
        'by_person' => $r->byPerson,
        'note' => $r->note,
        'at' => Time::text($r->createdAt),
      ], $this->revisions($spec)),
      'tickets' => array_map(static fn (Ticket $t): array => [
        'id' => $t->key,
        'title' => $t->title,
        'status' => $t->status,
      ], $this->tickets($spec)),
    ];
  }

  /**
   * A project's specs, the latest changed first, without their text.
   *
   * @return list<array<string, mixed>>
   *   The specs.
   */
  public function list(int $projectId, bool $retired = FALSE): array {
    return array_map(fn (Spec $spec): array => $this->shape($spec, FALSE), $this->entities($projectId, $retired));
  }

  /**
   * Specs as entities, the latest changed first.
   *
   * @param int|null $projectId
   *   One project, or NULL for every project.
   * @param bool $retired
   *   Whether to give the retired ones too.
   *
   * @return list<\Droost\Cockpit\Entity\Spec>
   *   The specs; never a removed one, nor one of a removed project.
   */
  public function entities(?int $projectId, bool $retired = FALSE): array {
    $query = $this->unit->em->createQueryBuilder()
      ->select('s')
      ->from(Spec::class, 's')
      ->join('s.project', 'p')
      ->where('s.removedAt IS NULL')
      ->andWhere('p.removedAt IS NULL')
      ->orderBy('s.updatedAt', 'DESC')
      ->addOrderBy('s.id', 'DESC');
    if ($projectId !== NULL) {
      $query->andWhere('s.project = :project')->setParameter('project', $projectId);
    }
    if (!$retired) {
      $query->andWhere("s.status <> 'retired'");
    }
    return $query->getQuery()->getResult();
  }

  /**
   * A spec's entity, or the cockpit's "no spec".
   */
  public function entity(int $projectId, string $slug): Spec {
    $spec = $this->find($projectId, $slug);
    if ($spec === NULL) {
      throw CockpitError::notFound(sprintf('no spec %s.', $slug));
    }
    return $spec;
  }

  /**
   * A spec's entity, or NULL; a removed spec is not found.
   */
  public function find(int $projectId, string $slug): ?Spec {
    return $this->unit->em->getRepository(Spec::class)->findOneBy([
      'project' => $projectId,
      'slug' => strtolower(trim($slug)),
      'removedAt' => NULL,
    ]);
  }

  /**
   * A spec's revisions, the latest first.
   *
   * @return list<\Droost\Cockpit\Entity\SpecRevision>
   *   The revisions.
   */
  public function revisions(Spec $spec): array {
    return $this->unit->em->getRepository(SpecRevision::class)->findBy(['spec' => $spec], ['number' => 'DESC']);
  }

  /**
   * One revision of a spec, or the cockpit's "no revision".
   */
  public function revision(Spec $spec, int $number): SpecRevision {
    $revision = $this->unit->em->getRepository(SpecRevision::class)->findOneBy(['spec' => $spec, 'number' => $number]);
    if ($revision === NULL) {
      throw CockpitError::notFound(sprintf('the spec %s has no revision %d.', $spec->slug, $number));
    }
    return $revision;
  }

  /**
   * The unified diff between two revisions of a spec.
   */
  public function diff(Spec $spec, int $from, int $to): string {
    $old = $from === 0 ? '' : $this->revision($spec, $from)->body;
    return Diff::between($old, $this->revision($spec, $to)->body, $spec->slug . '.md');
  }

  /**
   * The tickets that build a spec, by number.
   *
   * @return list<\Droost\Cockpit\Entity\Ticket>
   *   The tickets; a removed ticket builds nothing.
   */
  public function tickets(Spec $spec): array {
    return $this->unit->em->getRepository(Ticket::class)->findBy(['spec' => $spec, 'removedAt' => NULL], ['number' => 'ASC']);
  }

  /**
   * A spec as the cockpit answers it.
   *
   * @return array<string, mixed>
   *   The spec.
   */
  public function shape(Spec $spec, bool $whole): array {
    return [
      'spec' => $spec->slug,
      'project' => $spec->project->slug,
      'title' => $spec->title,
      'status' => $spec->status,
      'revision' => $spec->revision,
      'approved_revision' => $spec->approvedRevision,
      'approved_by' => $spec->approvedBy === '' ? NULL : $spec->approvedBy,
      'updated_by' => $spec->updatedBy,
      'updated_at' => Time::text($spec->updatedAt),
    ] + ($whole ? ['body' => $spec->body] : []);
  }

  /**
   * A short name out of any words: lower case, digits and dashes.
   */
  public static function slug(string $words): string {
    $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $words), '-'));
    return trim(substr($slug, 0, 100), '-');
  }

}
