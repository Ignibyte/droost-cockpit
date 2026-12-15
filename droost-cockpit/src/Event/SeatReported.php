<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Entity\Seat;

/**
 * A seat said what it is doing (its heartbeat).
 *
 * `changed` says whether its state or its line differ from what it said
 * last. A runner and an idle supervisor report every twenty seconds; most
 * of those say the same again.
 */
final class SeatReported {

  public function __construct(
    public readonly Seat $seat,
    public readonly bool $changed = TRUE,
  ) {}

}
