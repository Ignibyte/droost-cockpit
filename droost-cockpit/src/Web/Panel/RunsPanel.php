<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Extension\DashboardPanelTitleInterface;
use Droost\Cockpit\Web\Workbench;
use Twig\Environment;

/**
 * The runs under way: where each is and what is failing.
 */
final class RunsPanel implements DashboardPanelInterface, DashboardPanelTitleInterface {

  public function __construct(
    private readonly Environment $twig,
    private readonly Runs $runs,
    private readonly Workbench $workbench,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'runs';
  }

  /**
   * {@inheritdoc}
   */
  public function title(): string {
    return 'Runs';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 20;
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
    return $this->twig->render('panel/runs.html.twig', ['runs' => $this->runs->entities($project === NULL ? $this->workbench->ids() : $project->id, 'active', NULL, 20)]);
  }

}
