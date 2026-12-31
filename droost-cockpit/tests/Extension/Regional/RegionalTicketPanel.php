<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Regional;

use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\TicketPanelInterface;

/**
 * The extension's panel beside a ticket.
 */
final class RegionalTicketPanel implements TicketPanelInterface {

  /**
   * Each ticket the cockpit asked it about, as "project KEY".
   *
   * @var list<string>
   */
  public array $asked = [];

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 90;
  }

  /**
   * {@inheritdoc}
   */
  public function render(Ticket $ticket): string {
    $this->asked[] = $ticket->project->slug . ' ' . $ticket->key;
    return '<div class="card"><div class="card__body">The north office has it.</div></div>';
  }

}
