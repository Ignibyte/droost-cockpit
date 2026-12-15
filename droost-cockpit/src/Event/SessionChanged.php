<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Entity\AgentSession;

/**
 * An agent's session changed: it opened, changed state, ended, or got lines.
 *
 * `what` is one of the constants. A sync that changes the session's state
 * and brings lines sends two, one of each. A sync that brings nothing new
 * and keeps the state sends none.
 */
final class SessionChanged {

  /**
   * A supervisor opened it.
   */
  public const OPENED = 'opened';

  /**
   * It changed state, or what the cockpit noticed of it was cleared.
   */
  public const STATE = 'state';

  /**
   * It ended: done, failed, or stopped.
   */
  public const ENDED = 'ended';

  /**
   * Steps or journal lines were kept, from its supervisor or a person.
   */
  public const LINES = 'lines';

  /**
   * Constructs the event.
   *
   * @param \Droost\Cockpit\Entity\AgentSession $session
   *   The session.
   * @param string $what
   *   One of OPENED, STATE, ENDED, LINES.
   */
  public function __construct(
    public readonly AgentSession $session,
    public readonly string $what,
  ) {}

}
