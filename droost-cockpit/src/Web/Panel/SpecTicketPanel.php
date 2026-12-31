<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Specs;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\TicketPanelInterface;
use Twig\Environment;

/**
 * Beside a ticket: the spec it builds, or the one kept for it from a run.
 */
final class SpecTicketPanel implements TicketPanelInterface {

  public function __construct(
    private readonly Environment $twig,
    private readonly Specs $specs,
  ) {}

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
    $spec = $this->specs->of($ticket);
    return $spec === NULL ? NULL : $this->twig->render('panel/ticket_spec.html.twig', [
      'ticket' => $ticket,
      'spec' => $spec,
      'kept' => $ticket->spec === NULL,
    ]);
  }

}
