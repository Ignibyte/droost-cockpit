<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Twig\Environment;

/**
 * The agents and how each is.
 */
final class AgentsPanel implements DashboardPanelInterface {

  public function __construct(
    private readonly Environment $twig,
    private readonly Seats $seats,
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
  public function weight(): int {
    return 30;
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
    return $this->twig->render('panel/agents.html.twig', ['seats' => $this->seats->all($project?->id)]);
  }

}
