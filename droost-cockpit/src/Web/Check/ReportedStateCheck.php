<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Check;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\HealthCheckInterface;
use Droost\Cockpit\Extension\HealthFinding;
use Droost\Cockpit\Support\Time;

/**
 * What the seat last said it was doing, while that is still fresh.
 */
final class ReportedStateCheck implements HealthCheckInterface {

  /**
   * {@inheritdoc}
   */
  public function check(Seat $seat): ?HealthFinding {
    $ago = Time::ago($seat->stateAt);
    if ($seat->state === '' || $ago === NULL || $ago > LastSeenCheck::IDLE) {
      return NULL;
    }
    $note = $seat->stateNote === '' ? '' : ': ' . $seat->stateNote;
    return match ($seat->state) {
      'blocked' => new HealthFinding(HealthFinding::DANGER, 'It says it is blocked' . $note . '.', 'blocked'),
      'working' => $ago <= LastSeenCheck::ONLINE ? new HealthFinding(HealthFinding::OK, 'Working' . $note . '.', 'working') : NULL,
      'waiting' => new HealthFinding(HealthFinding::WARN, 'Waiting' . $note . '.'),
      default => NULL,
    };
  }

}
