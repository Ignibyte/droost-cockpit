<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Entity\Spec;
use Droost\Cockpit\Entity\SpecRevision;

/**
 * A spec got a new revision, or its state changed.
 *
 * `revision` is the new revision, or NULL when only the state changed
 * (approved, retired, back to draft).
 */
final class SpecSaved {

  public function __construct(
    public readonly Spec $spec,
    public readonly ?SpecRevision $revision,
    public readonly ?ActorInterface $actor,
  ) {}

}
