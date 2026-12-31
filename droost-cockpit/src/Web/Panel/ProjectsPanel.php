<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Extension\DashboardPanelTitleInterface;
use Droost\Cockpit\Web\Workbench;
use Twig\Environment;

/**
 * Each project: its tickets by state and its queue, and the plan over all.
 *
 * Each entry says the project's queue in one line, how many tickets are
 * being worked there and what today has cost there. Once, over all the
 * projects, it says the same two numbers against the cockpit's limits: the
 * totals are numbers only, whatever projects the person is in.
 */
final class ProjectsPanel implements DashboardPanelInterface, DashboardPanelTitleInterface {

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
  public function title(): string {
    return 'Projects';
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
    // Worked out once for the panel, and handed to each project's queue.
    $overAll = $this->queue->overAll();
    $rows = [];
    foreach ($project === NULL ? $this->workbench->projects() : [$project] as $one) {
      $rows[] = [
        'project' => $one,
        'counts' => $this->projects->counts($one),
        'queue' => $this->queue->look($one, $overAll),
      ];
    }
    return $this->twig->render('panel/projects.html.twig', [
      'rows' => $rows,
      'over_all' => $project === NULL && $rows !== [] ? $overAll : NULL,
    ]);
  }

}
