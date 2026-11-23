<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Sessions;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\TicketPanelInterface;
use Twig\Environment;

/**
 * Beside a ticket: the agent sessions that work on it.
 */
final class SessionTicketPanel implements TicketPanelInterface {

  public function __construct(
    private readonly Environment $twig,
    private readonly Sessions $sessions,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 5;
  }

  /**
   * {@inheritdoc}
   */
  public function render(Ticket $ticket): ?string {
    $sessions = $this->sessions->entities($ticket->project->id, FALSE, NULL, $ticket->key, 5);
    return $sessions === [] ? NULL : $this->twig->render('panel/ticket_sessions.html.twig', ['sessions' => $sessions]);
  }

}
