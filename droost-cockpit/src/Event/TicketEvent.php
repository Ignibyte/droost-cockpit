<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Entity\Ticket;

/**
 * Something about one ticket.
 *
 * An extension listens for the events under this one with Symfony's
 * #[AsEventListener]. Each is sent after the change is kept, apart from
 * TicketMoving, which is sent before and can refuse the move.
 */
abstract class TicketEvent {

  public function __construct(
    public readonly Ticket $ticket,
    public readonly ?ActorInterface $actor,
  ) {}

}
