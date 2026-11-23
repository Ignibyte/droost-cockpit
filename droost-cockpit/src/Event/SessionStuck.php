<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Entity\AgentSession;

/**
 * The cockpit noticed that an agent's session is stuck.
 *
 * Sent once when it is noticed: its supervisor went silent, the agent has
 * done nothing for a long while, or it does one step over and over. The
 * moment to tell someone, wherever they are.
 */
final class SessionStuck {

  /**
   * Constructs the event.
   *
   * @param \Droost\Cockpit\Entity\AgentSession $session
   *   The session.
   * @param string $kind
   *   One of AgentSession::STUCK.
   * @param string $detail
   *   What the cockpit saw, in one line.
   * @param bool $paused
   *   Whether the cockpit paused the session for a person.
   */
  public function __construct(
    public readonly AgentSession $session,
    public readonly string $kind,
    public readonly string $detail,
    public readonly bool $paused,
  ) {}

}
