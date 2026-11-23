<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

/**
 * Whoever runs the cockpit's own command at a terminal.
 *
 * A person with a shell on the cockpit's host: what they do there is a
 * manager's to do, in every project.
 */
final class Operator implements ActorInterface {

  public function __construct(private readonly string $name = 'operator') {}

  /**
   * {@inheritdoc}
   */
  public function actorName(): string {
    return $this->name;
  }

  /**
   * {@inheritdoc}
   */
  public function isManager(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function isPerson(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function mayUse(int $projectId): bool {
    return TRUE;
  }

}
