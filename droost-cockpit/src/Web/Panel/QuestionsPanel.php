<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Domain\Sessions;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Twig\Environment;

/**
 * The questions agents are waiting on a person to answer.
 */
final class QuestionsPanel implements DashboardPanelInterface {

  public function __construct(
    private readonly Environment $twig,
    private readonly Runs $runs,
    private readonly Sessions $sessions,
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
  public function weight(): int {
    return 10;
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
    return $this->twig->render('panel/questions.html.twig', [
      'requests' => $this->sessions->waiting($project?->id),
      'questions' => $this->runs->questionEntities($project?->id, 'open'),
    ]);
  }

}
