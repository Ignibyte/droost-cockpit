<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Removal;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Event\Removed;

/**
 * What people removed, and who may remove.
 *
 * Removing is a person's: on the cockpit's pages, after a second page asked
 * them once more, or the operator ending a seat at the command line. A seat
 * is never let remove anything, whatever tool it reaches the rule through.
 * What is removed is hidden and kept, and each removal is one line here,
 * never rewritten.
 */
final class Removals {

  /**
   * What a seat is told when it reaches a rule for removing.
   */
  public const A_PERSONS = 'removing is a person\'s, on the cockpit\'s pages: a seat does not remove anything.';

  public function __construct(private readonly Unit $unit) {}

  /**
   * Refuses whoever is not a person: before anything else is asked.
   */
  public static function byPerson(ActorInterface $by): void {
    if (!$by->isPerson()) {
      throw CockpitError::forbidden(self::A_PERSONS);
    }
  }

  /**
   * Refuses a person who is not an admin: a seat and a project are theirs.
   *
   * The operator at the command line is let through.
   *
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who removes.
   * @param string $what
   *   What they would remove, as "a seat".
   */
  public static function byAdmin(ActorInterface $by, string $what): void {
    self::byPerson($by);
    if ($by instanceof User && !$by->isAdmin()) {
      throw CockpitError::forbidden(sprintf('only an admin removes %s.', $what));
    }
  }

  /**
   * Whether an actor reads every line: an admin, or the operator.
   */
  public static function readsAll(ActorInterface $by): bool {
    return $by instanceof Operator || ($by instanceof User && $by->isAdmin());
  }

  /**
   * Writes a removal's line and sends its event once it is kept.
   *
   * Called inside the unit that removes, so a removal that is undone leaves
   * no line and sends nothing.
   *
   * @param string $kind
   *   One of Removal::KINDS.
   * @param string $name
   *   Which one: a ticket's id, a spec's short name, a seat's name, a slug.
   * @param string $title
   *   Its title, or '' for a seat.
   * @param \Droost\Cockpit\Entity\Project|null $project
   *   The project it was in, or the project removed; NULL for a seat of none.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who removed it.
   * @param string $reason
   *   Why, as they typed it.
   * @param string $note
   *   What went with it.
   */
  public function record(string $kind, string $name, string $title, ?Project $project, ActorInterface $by, string $reason, string $note = ''): Removal {
    $removal = new Removal(
      $kind,
      mb_substr($name, 0, 190),
      mb_substr($title, 0, 255),
      $project === NULL ? '' : $project->slug,
      mb_substr($by->actorName(), 0, 190),
      trim($reason),
      mb_substr($note, 0, 255),
    );
    $removal->project = $project;
    $removal->user = $by instanceof User ? $by : NULL;
    $this->unit->em->persist($removal);
    $this->unit->raise(new Removed($removal, $by));
    return $removal;
  }

  /**
   * The latest removals someone may read, newest first.
   *
   * An admin reads every line. Anyone else reads the lines about the
   * tickets, specs and seats of the projects they are in: no line about a
   * project's own removal, and none about a seat bound to no project.
   *
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who reads.
   * @param list<int> $projects
   *   The projects they are in.
   * @param int|null $in
   *   One of those projects, to read its lines only; NULL for all of them.
   * @param int $limit
   *   At most this many.
   *
   * @return list<\Droost\Cockpit\Entity\Removal>
   *   The lines.
   */
  public function latest(ActorInterface $by, array $projects, ?int $in = NULL, int $limit = 50): array {
    $query = $this->unit->em->createQueryBuilder()
      ->select('r')
      ->from(Removal::class, 'r')
      ->orderBy('r.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($in !== NULL) {
      $query->andWhere('r.project = :in')->setParameter('in', $in);
    }
    if (!self::readsAll($by)) {
      if ($projects === []) {
        return [];
      }
      $query->andWhere('r.project IN (:projects)')->setParameter('projects', $projects)
        ->andWhere('r.kind <> :project')->setParameter('project', Removal::PROJECT);
    }
    return $query->getQuery()->getResult();
  }

}
