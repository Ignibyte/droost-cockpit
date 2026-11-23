<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\TicketPanelInterface;

/**
 * An extension's panel beside a ticket.
 */
final class StampTicketPanel implements TicketPanelInterface {

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 50;
  }

  /**
   * {@inheritdoc}
   */
  public function render(Ticket $ticket): ?string {
    return $ticket->type === 'bug' ? '<div class="card"><div class="card__body">Bugs go out with the next patch release.</div></div>' : NULL;
  }

}
