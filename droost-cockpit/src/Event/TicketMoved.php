<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Entity\Ticket;

/**
 * A ticket moved from one state to another.
 */
final class TicketMoved extends TicketEvent {

  public function __construct(
    Ticket $ticket,
    ?ActorInterface $actor,
    public readonly string $from,
    public readonly string $to,
    public readonly string $reason,
    public readonly bool $byRun,
  ) {
    parent::__construct($ticket, $actor);
  }

}
