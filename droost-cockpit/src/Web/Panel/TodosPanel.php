<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Panel;

use Droost\Cockpit\Domain\Todos;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Extension\DashboardPanelTitleInterface;
use Droost\Cockpit\Web\Workbench;
use Twig\Environment;

/**
 * The open to-dos that are overdue, or due within a day.
 *
 * It is on the dashboard only when there is one.
 */
final class TodosPanel implements DashboardPanelInterface, DashboardPanelTitleInterface {

  /**
   * How many minutes ahead a to-do is due soon: a day.
   */
  public const SOON = 1440;

  public function __construct(
    private readonly Environment $twig,
    private readonly Todos $todos,
    private readonly Workbench $workbench,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'todos';
  }

  /**
   * {@inheritdoc}
   */
  public function title(): string {
    return 'To-dos';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 15;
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
  public function render(?Project $project): ?string {
    $person = $this->workbench->person();
    if ($person === NULL || ($project !== NULL && !$person->mayUse($project->id))) {
      return NULL;
    }
    $due = $this->todos->listing($person, $project?->id, NULL, FALSE, self::SOON)['open'];
    return $due === [] ? NULL : $this->twig->render('panel/todos.html.twig', ['todos' => $due]);
  }

}
