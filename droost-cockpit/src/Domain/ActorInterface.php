<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

/**
 * Whoever does something in the cockpit: a seat, or a person signed in.
 *
 * A seat is a program: a desktop app in a manager's seat, or an agent in an
 * agent's. A person is someone signed in to the cockpit's pages. The rules
 * ask an actor two things: whether it may do what a manager does, and
 * whether it is a person, since an answer that goes back into a run has to
 * be a person's.
 */
interface ActorInterface {

  /**
   * The name the cockpit's logs give this actor.
   */
  public function actorName(): string;

  /**
   * Whether this actor may do what is a manager's to do.
   */
  public function isManager(): bool;

  /**
   * Whether this is a person signed in, and not a program in a seat.
   */
  public function isPerson(): bool;

  /**
   * Whether the actor may work in a project.
   */
  public function mayUse(int $projectId): bool;

}
