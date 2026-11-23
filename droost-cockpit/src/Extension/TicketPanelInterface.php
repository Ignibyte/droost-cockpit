<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Droost\Cockpit\Entity\Ticket;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One panel beside a ticket on its page.
 *
 * The panels there (its spec, its runs) are each one of these. An extension
 * adds one by having a class that implements this.
 */
#[AutoconfigureTag('cockpit.ticket_panel')]
interface TicketPanelInterface {

  /**
   * Its place in the column: lower is higher up.
   */
  public function weight(): int;

  /**
   * The panel's HTML, or NULL when it has nothing to show for this ticket.
   */
  public function render(Ticket $ticket): ?string;

}
