<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Entity\Seat;

/**
 * A seat said what it is doing (its heartbeat).
 */
final class SeatReported {

  public function __construct(public readonly Seat $seat) {}

}
