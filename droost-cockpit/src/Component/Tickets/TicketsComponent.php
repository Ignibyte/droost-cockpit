<?php

declare(strict_types=1);

namespace Droost\Cockpit\Component\Tickets;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Extension\Given;
use Droost\Cockpit\Extension\PageComponentInterface;
use Droost\Cockpit\Support\Json;

/**
 * A project's tickets in one state, in a page, as they are now.
 *
 * The first FIRST of them in the queue's order, and a line that says how
 * many more there are. A reader who may not use the project is shown the
 * line that says there is nothing to show.
 */
final class TicketsComponent implements PageComponentInterface {

  /**
   * The most tickets it lists.
   */
  public const FIRST = 50;

  public function __construct(
    private readonly Projects $projects,
    private readonly Tickets $tickets,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function name(): string {
    return 'tickets';
  }

  /**
   * {@inheritdoc}
   */
  public function draws(): string {
    return sprintf('A project\'s tickets in one state as they are when the page is read, each with its key and title and a link to it: the first %d, and a line that says how many more there are. A reader who is not in the project is shown a line that says there is nothing to show.', self::FIRST);
  }

  /**
   * {@inheritdoc}
   */
  public function takes(): array {
    return [
      'project' => 'the project\'s slug; needed',
      'state' => 'one of ' . implode(', ', Tickets::STATES) . '; needed',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function example(): string {
    return '{"project": "demo", "state": "review"}';
  }

  /**
   * {@inheritdoc}
   */
  public function check(array $attributes): void {
    Given::only($attributes, ['project', 'state']);
    Given::word($attributes, 'project', 60);
    $state = $attributes['state'] ?? NULL;
    if (!is_string($state) || !in_array($state, Tickets::STATES, TRUE)) {
      $short = is_string($state) && mb_strlen($state) > 40 ? mb_substr($state, 0, 39) . '…' : $state;
      throw CockpitError::invalid(sprintf('its "state" is %s, and a ticket is in one of %s.', Json::encode($short), implode(', ', Tickets::STATES)));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function view(array $attributes, ?ActorInterface $reader): ?array {
    $project = $this->projects->find(Given::word($attributes, 'project', 60));
    if ($reader === NULL || $project === NULL || !$reader->mayUse($project->id)) {
      return NULL;
    }
    $state = Given::word($attributes, 'state', 40);
    $tickets = [];
    foreach ($this->tickets->list($project->id, $state, NULL, NULL, self::FIRST) as $ticket) {
      $tickets[] = ['key' => $ticket['id'], 'title' => $ticket['title']];
    }
    return [
      'project' => $project->slug,
      'name' => $project->name,
      'state' => $state,
      'tickets' => $tickets,
      'more' => max(0, ($this->projects->counts($project)[$state] ?? 0) - count($tickets)),
    ];
  }

}
