<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Entity\SessionRequest;

/**
 * A session waits on a person: a question, or a step that needs approval.
 *
 * The moment to tell someone, wherever they are.
 */
final class SessionRequested {

  public function __construct(public readonly SessionRequest $request) {}

}
