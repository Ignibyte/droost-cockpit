<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Extension\DashboardPanelTitleInterface;
use Droost\Cockpit\Web\Workbench;
use Twig\Environment;

/**
 * The agents and how each is.
 */
final class AgentsPanel implements DashboardPanelInterface, DashboardPanelTitleInterface {

  public function __construct(
    private readonly Environment $twig,
    private readonly Seats $seats,
    private readonly Workbench $workbench,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'agents';
  }

  /**
   * {@inheritdoc}
   */
  public function title(): string {
    return 'Agents';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 30;
  }

  /**
   * {@inheritdoc}
   */
  public function width(): string {
    return 'full';
  }

  /**
   * {@inheritdoc}
   */
  public function render(?Project $project): string {
    $seats = $project === NULL
      ? $this->workbench->seats()
      : array_values(array_filter($this->seats->all($project->id), $this->workbench->sees(...)));
    return $this->twig->render('panel/agents.html.twig', ['seats' => $seats]);
  }

}
