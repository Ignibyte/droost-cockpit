<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Domain\Actor;
use Droost\Cockpit\Entity\Ticket;

/**
 * Someone commented on a ticket.
 */
final class TicketCommented extends TicketEvent {

  public function __construct(
    Ticket $ticket,
    ?Actor $actor,
    public readonly string $text,
  ) {
    parent::__construct($ticket, $actor);
  }

}
