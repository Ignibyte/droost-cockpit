<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Entity\Ticket;

/**
 * A ticket is about to move, and a listener may refuse.
 *
 * Sent once the cockpit's own rules allow the move and before anything is
 * kept. A listener that calls refuse() stops it, and its reason is what the
 * person or the seat is told.
 */
final class TicketMoving extends TicketEvent {

  /**
   * Why a listener refused, or NULL when none did.
   */
  private ?string $refusal = NULL;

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

  /**
   * Refuses the move, with the one line the caller is told.
   */
  public function refuse(string $why): void {
    $this->refusal ??= $why;
  }

  /**
   * Why the move was refused, or NULL.
   */
  public function refusal(): ?string {
    return $this->refusal;
  }

}
