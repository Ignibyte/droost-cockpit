<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\TicketPanelInterface;
use Twig\Environment;

/**
 * Beside a ticket: the spec it builds.
 */
final class SpecTicketPanel implements TicketPanelInterface {

  public function __construct(private readonly Environment $twig) {}

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 0;
  }

  /**
   * {@inheritdoc}
   */
  public function render(Ticket $ticket): ?string {
    return $ticket->spec === NULL ? NULL : $this->twig->render('panel/ticket_spec.html.twig', [
      'ticket' => $ticket,
      'spec' => $ticket->spec,
    ]);
  }

}
