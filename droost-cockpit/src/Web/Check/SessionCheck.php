<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Check;

use Droost\Cockpit\Domain\Sessions;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\HealthCheckInterface;
use Droost\Cockpit\Extension\HealthFinding;
use Droost\Cockpit\Support\Time;

/**
 * The seat's open sessions: one that waits, is paused, or went quiet.
 */
final class SessionCheck implements HealthCheckInterface {

  /**
   * A session whose supervisor has not synced for this long went quiet.
   */
  public const QUIET = 120;

  public function __construct(private readonly Sessions $sessions) {}

  /**
   * {@inheritdoc}
   */
  public function check(Seat $seat): ?HealthFinding {
    $waiting = [];
    $paused = [];
    $quiet = [];
    $working = [];
    foreach ($this->sessions->entities($seat->projectId(), TRUE, $seat) as $session) {
      $name = $session->ticketKey ?? $session->title;
      $ago = Time::ago($session->heartbeatAt) ?? 0;
      if ($ago > self::QUIET) {
        $quiet[] = sprintf('%s (%s)', $name, LastSeenCheck::words($ago));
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
    if ($waiting !== []) {
      return new HealthFinding(HealthFinding::WARN, sprintf('Its session waits on a person: %s.', implode(', ', $waiting)));
    }
    if ($quiet !== []) {
      return new HealthFinding(HealthFinding::WARN, sprintf('Its supervisor has gone quiet on: %s.', implode(', ', $quiet)));
    }
    if ($paused !== []) {
      return new HealthFinding(HealthFinding::WARN, sprintf('Paused, a person has it: %s.', implode(', ', $paused)));
    }
    return $working === [] ? NULL : new HealthFinding(HealthFinding::OK, sprintf('In a session on %s.', implode(', ', $working)), 'working');
  }

}
