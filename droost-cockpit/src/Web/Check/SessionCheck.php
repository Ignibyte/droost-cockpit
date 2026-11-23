<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Check;

use Droost\Cockpit\Domain\Sessions;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\HealthCheckInterface;
use Droost\Cockpit\Extension\HealthFinding;

/**
 * The seat's open sessions: one that is stuck, waits or is paused.
 */
final class SessionCheck implements HealthCheckInterface {

  public function __construct(private readonly Sessions $sessions) {}

  /**
   * {@inheritdoc}
   */
  public function check(Seat $seat): ?HealthFinding {
    $stuck = [];
    $circling = FALSE;
    $waiting = [];
    $paused = [];
    $working = [];
    foreach ($this->sessions->entities($seat->projectId(), TRUE, $seat) as $session) {
      $name = $session->ticketKey ?? $session->title;
      $how = $this->sessions->stuck($session);
      if ($how !== NULL) {
        $stuck[] = sprintf('%s (%s)', $name, $how['kind']);
        $circling = $circling || $how['kind'] === 'repeating';
      }
      elseif ($session->status === 'waiting') {
        $waiting[] = $name;
      }
      elseif ($session->status === 'paused') {
        $paused[] = $name;
      }
      elseif ($session->status === 'running') {
        $working[] = $name;
      }
    }
    if ($stuck !== []) {
      // One going round in a circle was paused and waits for a person; the
      // others are worth a look.
      return new HealthFinding($circling ? HealthFinding::DANGER : HealthFinding::WARN, sprintf('Its session looks stuck: %s. Its page says what the cockpit saw.', implode(', ', $stuck)));
    }
    if ($waiting !== []) {
      return new HealthFinding(HealthFinding::WARN, sprintf('Its session waits on a person: %s.', implode(', ', $waiting)));
    }
    if ($paused !== []) {
      return new HealthFinding(HealthFinding::WARN, sprintf('Paused, a person has it: %s.', implode(', ', $paused)));
    }
    return $working === [] ? NULL : new HealthFinding(HealthFinding::OK, sprintf('In a session on %s.', implode(', ', $working)), 'working');
  }

}
