<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

/**
 * The cockpit itself, when it answers from what a person put on record.
 *
 * Not a manager and not a person: it only gives again what a person said.
 */
final class TheRecord implements ActorInterface {

  /**
   * {@inheritdoc}
   */
  public function actorName(): string {
    return 'the record';
  }

  /**
   * {@inheritdoc}
   */
  public function isManager(): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function isPerson(): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function mayUse(int $projectId): bool {
    return TRUE;
  }

}
