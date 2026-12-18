<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Entity\Removal;

/**
 * A person removed something.
 *
 * A ticket, a spec, a scratchpad, a piece of research, a page, a to-do, a
 * seat or a project. `removal` is the line in the removals log: its `kind`, its
 * `name`, its `title`, the `projectSlug` it was in, and the `reason`. Sent
 * once the removal is kept, and never for one that was refused.
 */
final class Removed {

  public function __construct(
    public readonly Removal $removal,
    public readonly ActorInterface $actor,
  ) {}

}
