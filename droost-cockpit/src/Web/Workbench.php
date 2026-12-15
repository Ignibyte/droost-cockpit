<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web;

use Droost\Cockpit\Domain\Members;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * What the person at the pages may see, and which project they look at.
 *
 * A person sees the projects they are in, and an admin every project. A
 * page under /p/<project> says which one it is of. Elsewhere it is the one
 * they last looked at, or the first of theirs. A page, a panel or an
 * extension that lists across projects asks here which ones: it is never
 * given a project the person may not use.
 */
final class Workbench {

  public function __construct(
    private readonly RequestStack $requests,
    private readonly Members $members,
    private readonly Security $security,
  ) {}

  /**
   * The person signed in, or NULL when nobody is.
   */
  public function person(): ?User {
    $user = $this->security->getUser();
    return $user instanceof User ? $user : NULL;
  }

  /**
   * The projects the person may use, by slug; none when nobody is signed in.
   *
   * @return list<\Droost\Cockpit\Entity\Project>
   *   The projects.
   */
  public function projects(): array {
    $person = $this->person();
    return $person === NULL ? [] : $this->members->projects($person);
  }

  /**
   * The ids of the projects the person may use.
   *
   * What a list across projects is kept to. With none it finds nothing.
   *
   * @return list<int>
   *   The ids.
   */
  public function ids(): array {
    return array_map(static fn (Project $project): int => $project->id, $this->projects());
  }

  /**
   * The project being looked at, or NULL when the person has none.
   *
   * Only ever one of theirs: a project they were taken out of is no longer
   * the one they last looked at.
   */
  public function project(): ?Project {
    $mine = $this->projects();
    $request = $this->requests->getMainRequest();
    $named = $request?->attributes->get('project');
    $session = $request !== NULL && $request->hasSession() ? $request->getSession() : NULL;
    $kept = $session?->get('cockpit.project');
    foreach ([$named, $kept] as $slug) {
      foreach ($mine as $project) {
        if (is_string($slug) && $project->slug === strtolower(trim($slug))) {
          return $project;
        }
      }
    }
    if ($session !== NULL && $kept !== NULL && $this->person() !== NULL) {
      $session->remove('cockpit.project');
    }
    return $mine[0] ?? NULL;
  }

  /**
   * Remembers the project a person turned to.
   */
  public function remember(Project $project): void {
    $request = $this->requests->getMainRequest();
    if ($request !== NULL && $request->hasSession()) {
      $request->getSession()->set('cockpit.project', $project->slug);
    }
  }

  /**
   * The seats the person is shown, by name.
   *
   * @return list<\Droost\Cockpit\Entity\Seat>
   *   The seats.
   */
  public function seats(): array {
    $person = $this->person();
    return $person === NULL ? [] : $this->members->seats($person);
  }

  /**
   * Whether the person is shown a seat: whether its page is theirs to open.
   */
  public function sees(Seat $seat): bool {
    $person = $this->person();
    return $person !== NULL && $this->members->sees($person, $seat);
  }

  /**
   * Of some tickets, those of the projects the person may use.
   *
   * @param list<\Droost\Cockpit\Entity\Ticket> $tickets
   *   The tickets.
   *
   * @return list<\Droost\Cockpit\Entity\Ticket>
   *   Those the person may see.
   */
  public function theirs(array $tickets): array {
    $person = $this->person();
    return array_values(array_filter($tickets, static fn (Ticket $ticket): bool => $person !== NULL && $person->mayUse($ticket->project->id)));
  }

}
