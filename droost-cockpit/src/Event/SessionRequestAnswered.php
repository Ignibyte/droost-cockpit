<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Entity\SessionRequest;

/**
 * A session's request was answered.
 */
final class SessionRequestAnswered {

  public function __construct(
    public readonly SessionRequest $request,
    public readonly ActorInterface $actor,
  ) {}

}
