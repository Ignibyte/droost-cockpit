<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Entity\Ticket;

/**
 * A ticket changed without moving.
 *
 * `what` is one of edited, assigned, claimed, released or diff; `detail`
 * says the rest (the fields edited, the seat it went to).
 */
final class TicketChanged extends TicketEvent {

  public function __construct(
    Ticket $ticket,
    ?ActorInterface $actor,
    public readonly string $what,
    public readonly string $detail = '',
  ) {
    parent::__construct($ticket, $actor);
  }

}
