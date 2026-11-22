<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

/**
 * One party that talks to the cockpit.
 *
 * A manager is a person's desktop app: it may do everything, in every
 * project when it is bound to none. An agent works tickets in one project:
 * it reads, files, claims and comments, and never moves a ticket, since a
 * ticket moves on its run's events or on a person's word.
 */
final class Seat {

  public const MANAGER = 'manager';
  public const AGENT = 'agent';
  public const ROLES = [self::MANAGER, self::AGENT];

  public function __construct(
    public readonly int $id,
    public readonly ?int $projectId,
    public readonly string $name,
    public readonly string $role,
    public readonly string $host,
  ) {}

  /**
   * Whether this is a person's seat.
   */
  public function isManager(): bool {
    return $this->role === self::MANAGER;
  }

  /**
   * Whether the seat may work in a project.
   */
  public function mayUse(int $projectId): bool {
    return $this->projectId === NULL ? $this->isManager() : $this->projectId === $projectId;
  }

}
