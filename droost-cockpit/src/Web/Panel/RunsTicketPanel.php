<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\TicketPanelInterface;
use Twig\Environment;

/**
 * Beside a ticket: its runs, and the questions they wait on.
 */
final class RunsTicketPanel implements TicketPanelInterface {

  public function __construct(
    private readonly Environment $twig,
    private readonly Runs $runs,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 10;
  }

  /**
   * {@inheritdoc}
   */
  public function render(Ticket $ticket): ?string {
    $runs = $this->runs->entities($ticket->project->id, NULL, $ticket->key, 10);
    return $runs === [] ? NULL : $this->twig->render('panel/ticket_runs.html.twig', [
      'ticket' => $ticket,
      'runs' => $runs,
    ]);
  }

}
