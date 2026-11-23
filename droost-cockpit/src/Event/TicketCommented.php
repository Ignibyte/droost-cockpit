<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Entity\Ticket;

/**
 * Someone commented on a ticket.
 */
final class TicketCommented extends TicketEvent {

  public function __construct(
    Ticket $ticket,
    ?ActorInterface $actor,
    public readonly string $text,
  ) {
    parent::__construct($ticket, $actor);
  }

}
