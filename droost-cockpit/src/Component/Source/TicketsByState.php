<?php

declare(strict_types=1);

namespace Droost\Cockpit\Component\Source;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Extension\Given;
use Droost\Cockpit\Extension\PageSourceInterface;

/**
 * How many tickets a project has in each state, counted when it is asked.
 *
 * A reader who may not use the project is given no figures.
 */
final class TicketsByState implements PageSourceInterface {

  public function __construct(private readonly Projects $projects) {}

  /**
   * {@inheritdoc}
   */
  public function name(): string {
    return 'tickets-by-state';
  }

  /**
   * {@inheritdoc}
   */
  public function gives(): string {
    return 'How many tickets a project has in each state (' . implode(', ', Tickets::STATES) . '), counted when the page is read. A reader who is not in the project is shown a line that says there is nothing to show.';
  }

  /**
   * {@inheritdoc}
   */
  public function takes(): array {
    return ['project' => 'the project\'s slug; needed'];
  }

  /**
   * {@inheritdoc}
   */
  public function check(array $given): void {
    Given::only($given, ['project']);
    Given::word($given, 'project', 60);
  }

  /**
   * {@inheritdoc}
   */
  public function figures(array $given, ?ActorInterface $reader): ?array {
    $project = $this->projects->find(Given::word($given, 'project', 60));
    if ($reader === NULL || $project === NULL || !$reader->mayUse($project->id)) {
      return NULL;
    }
    $counts = $this->projects->counts($project);
    $labels = [];
    $values = [];
    foreach (Tickets::STATES as $state) {
      $labels[] = ucfirst(str_replace('_', ' ', $state));
      $values[] = $counts[$state] ?? 0;
    }
    return ['labels' => $labels, 'series' => [['name' => 'Tickets', 'values' => $values]]];
  }

}
