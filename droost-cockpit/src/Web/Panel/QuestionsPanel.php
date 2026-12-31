<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Domain\Sessions;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Extension\DashboardPanelTitleInterface;
use Droost\Cockpit\Web\Workbench;
use Twig\Environment;

/**
 * The questions agents are waiting on a person to answer.
 */
final class QuestionsPanel implements DashboardPanelInterface, DashboardPanelTitleInterface {

  public function __construct(
    private readonly Environment $twig,
    private readonly Runs $runs,
    private readonly Sessions $sessions,
    private readonly Workbench $workbench,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'questions';
  }

  /**
   * {@inheritdoc}
   */
  public function title(): string {
    return 'Questions';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 10;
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
    $of = $project === NULL ? $this->workbench->ids() : $project->id;
    return $this->twig->render('panel/questions.html.twig', [
      'requests' => $this->sessions->waiting($of),
      'questions' => $this->runs->questionEntities($of, 'open'),
    ]);
  }

}
