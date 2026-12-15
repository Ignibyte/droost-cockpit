<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Web\Workbench;
use Twig\Environment;

/**
 * The latest things that happened to tickets.
 */
final class ActivityPanel implements DashboardPanelInterface {

  public function __construct(
    private readonly Environment $twig,
    private readonly Tickets $tickets,
    private readonly Workbench $workbench,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'activity';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 40;
  }

  /**
   * {@inheritdoc}
   */
  public function width(): string {
    return 'half';
  }

  /**
   * {@inheritdoc}
   */
  public function render(?Project $project): string {
    return $this->twig->render('panel/activity.html.twig', ['entries' => $this->tickets->activity($project === NULL ? $this->workbench->ids() : $project->id, 12)]);
  }

}
