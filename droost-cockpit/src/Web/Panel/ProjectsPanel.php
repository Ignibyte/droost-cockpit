<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Web\Workbench;
use Twig\Environment;

/**
 * Each project and how many tickets it has in each state.
 */
final class ProjectsPanel implements DashboardPanelInterface {

  public function __construct(
    private readonly Environment $twig,
    private readonly Projects $projects,
    private readonly Queue $queue,
    private readonly Workbench $workbench,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'projects';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 0;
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
    $rows = [];
    foreach ($project === NULL ? $this->workbench->projects() : [$project] as $one) {
      $rows[] = ['project' => $one, 'counts' => $this->projects->counts($one), 'queue' => $this->queue->look($one)];
    }
    return $this->twig->render('panel/projects.html.twig', ['rows' => $rows]);
  }

}
