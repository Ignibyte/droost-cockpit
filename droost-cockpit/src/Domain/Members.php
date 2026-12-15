<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Membership;
use Droost\Cockpit\Entity\PersonLog;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;

/**
 * Who is in which project.
 *
 * A person sees and works in the projects they are in, and an admin is in
 * every project. The rule itself is each actor's mayUse(); this says who is
 * let in and taken out, and what an actor may therefore see. Letting in and
 * taking out are an admin's, or the operator's at the cockpit's command,
 * and each is an entry in the people's log.
 */
final class Members {

  public function __construct(
    private readonly Unit $unit,
    private readonly Projects $projects,
    private readonly Seats $seats,
  ) {}

  /**
   * Lets a person into a project.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param \Droost\Cockpit\Entity\User $person
   *   The person.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who lets them in: an admin, or the operator.
   */
  public function add(Project $project, User $person, ActorInterface $by): Membership {
    self::mayChange($by);
    if ($this->find($project, $person) !== NULL) {
      throw CockpitError::conflict(sprintf('%s is already in the project %s.', $person->username, $project->slug));
    }
    $membership = new Membership($project, $person, mb_substr($by->actorName(), 0, 190));
    $this->unit->atomic(function () use ($membership, $by): void {
      $this->unit->em->persist($membership);
      $this->log(PersonLog::LET_IN, $membership, $by);
    });
    // The person's own list is kept in step with the rows, so the rule
    // answers for them at once and not only once they are read again.
    if (!$person->memberships->contains($membership)) {
      $person->memberships->add($membership);
    }
    return $membership;
  }

  /**
   * Takes a person out of a project.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param \Droost\Cockpit\Entity\User $person
   *   The person.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who takes them out: an admin, or the operator.
   */
  public function remove(Project $project, User $person, ActorInterface $by): void {
    self::mayChange($by);
    $membership = $this->find($project, $person);
    if ($membership === NULL) {
      throw CockpitError::conflict(sprintf('%s is not in the project %s.', $person->username, $project->slug));
    }
    $this->unit->atomic(function () use ($membership, $by): void {
      $this->log(PersonLog::TAKEN_OUT, $membership, $by);
      $this->unit->em->remove($membership);
    });
    foreach ($person->memberships as $key => $one) {
      if ($one === $membership || $one->project->id === $project->id) {
        $person->memberships->remove($key);
      }
    }
  }

  /**
   * Who was let into a project, by the name they sign in with.
   *
   * The admins are not among them unless they were let in as well: an admin
   * is in every project without a row (admins()).
   *
   * @return list<\Droost\Cockpit\Entity\Membership>
   *   Each person, with who let them in and when.
   */
  public function of(Project $project): array {
    return $this->unit->em->createQuery('SELECT m, u FROM ' . Membership::class . ' m JOIN m.user u WHERE m.project = :project ORDER BY u.username')
      ->setParameter('project', $project)
      ->getResult();
  }

  /**
   * The admins: the people who are in every project.
   *
   * @return list<\Droost\Cockpit\Entity\User>
   *   The admins, by the name they sign in with.
   */
  public function admins(): array {
    $everyone = $this->unit->em->getRepository(User::class)->findBy([], ['username' => 'ASC']);
    return array_values(array_filter($everyone, static fn (User $person): bool => $person->isAdmin()));
  }

  /**
   * The projects an actor may use, by slug.
   *
   * @return list<\Droost\Cockpit\Entity\Project>
   *   The projects.
   */
  public function projects(ActorInterface $by): array {
    return array_values(array_filter($this->projects->all(), static fn (Project $project): bool => $by->mayUse($project->id)));
  }

  /**
   * The ids of the projects an actor may use.
   *
   * What a list across projects is kept to. With none, it finds nothing.
   *
   * @return list<int>
   *   The ids.
   */
  public function ids(ActorInterface $by): array {
    return array_map(static fn (Project $project): int => $project->id, $this->projects($by));
  }

  /**
   * Whether an actor is shown a seat.
   *
   * A seat of a project is shown to whoever may use the project. A seat
   * bound to no project works in every project, and what it holds and how
   * it is can name any of them: among people, only an admin is shown it.
   */
  public function sees(ActorInterface $by, Seat $seat): bool {
    if ($seat->project !== NULL) {
      return $by->mayUse($seat->project->id);
    }
    return !$by instanceof User || $by->isAdmin();
  }

  /**
   * The seats an actor is shown, by name.
   *
   * @return list<\Droost\Cockpit\Entity\Seat>
   *   The seats.
   */
  public function seats(ActorInterface $by): array {
    return array_values(array_filter($this->seats->all(), fn (Seat $seat): bool => $this->sees($by, $seat)));
  }

  /**
   * Refuses whoever may not use a project, as if it were not there.
   *
   * The services that change a project's things for an actor ask this
   * first, so no page, tool or connector can leave the question out. "Not
   * yours" and "not there" are one answer: a refusal that told them apart
   * would say the project is there.
   *
   * @param int $projectId
   *   The project.
   * @param \Droost\Cockpit\Domain\ActorInterface|null $by
   *   Who acts; NULL for the cockpit itself.
   */
  public static function within(int $projectId, ?ActorInterface $by): void {
    if ($by !== NULL && !$by->mayUse($projectId)) {
      throw CockpitError::notFound('no such project.');
    }
  }

  /**
   * Refuses whoever may not say who is in a project.
   */
  private static function mayChange(ActorInterface $by): void {
    if ($by instanceof Operator || ($by instanceof User && $by->isAdmin())) {
      return;
    }
    throw CockpitError::forbidden('only an admin says who is in a project.');
  }

  /**
   * A person's row in a project, or NULL.
   */
  private function find(Project $project, User $person): ?Membership {
    return $this->unit->em->getRepository(Membership::class)->findOneBy(['project' => $project, 'user' => $person]);
  }

  /**
   * Writes the people's log entry for a person let in or taken out.
   *
   * The entry names the project by its row and never in its words, so it
   * can be kept from whoever may not use the project.
   */
  private function log(string $kind, Membership $membership, ActorInterface $by): void {
    $entry = new PersonLog(mb_substr($by->actorName(), 0, 190), $kind, $membership->user->username);
    $entry->user = $by instanceof User ? $by : NULL;
    $entry->about = $membership->user;
    $entry->project = $membership->project;
    $this->unit->em->persist($entry);
  }

}
