<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Check;

use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\HealthCheckInterface;
use Droost\Cockpit\Extension\HealthFinding;
use Droost\Cockpit\Support\Time;

/**
 * A ready ticket the seat has held for a while without starting it.
 */
final class HeldTicketsCheck implements HealthCheckInterface {

  /**
   * A ready ticket held longer than this many seconds is worth a look.
   */
  public const WAIT = 1800;

  public function __construct(private readonly Seats $seats) {}

  /**
   * {@inheritdoc}
   */
  public function check(Seat $seat): ?HealthFinding {
    $waiting = [];
    foreach ($this->seats->holding($seat) as $ticket) {
      $held = Time::ago($ticket->claimedAt);
      if ($ticket->status === 'ready' && $held !== NULL && $held > self::WAIT) {
        $waiting[] = sprintf('%s (%s)', $ticket->key, LastSeenCheck::words($held));
      }
    }
    return $waiting === [] ? NULL : new HealthFinding(HealthFinding::WARN, sprintf('Holds ready work it has not started: %s.', implode(', ', $waiting)));
  }

}
