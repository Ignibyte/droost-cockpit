<?php

declare(strict_types=1);

namespace Droost\Cockpit\Component\Ticket;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Extension\Given;
use Droost\Cockpit\Extension\PageComponentInterface;

/**
 * One ticket in a page: its key, its title and its state, as they are now.
 *
 * It is read each time the page is, for whoever reads it. A reader who may
 * not use the ticket's project is shown the line that says there is nothing
 * to show, as is the reader of a ticket that is not there.
 */
final class TicketComponent implements PageComponentInterface {

  public function __construct(
    private readonly Projects $projects,
    private readonly Tickets $tickets,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function name(): string {
    return 'ticket';
  }

  /**
   * {@inheritdoc}
   */
  public function draws(): string {
    return 'One ticket as it is when the page is read: its key, its title and its state, with a link to it. A reader who is not in the ticket\'s project is shown a line that says there is nothing to show.';
  }

  /**
   * {@inheritdoc}
   */
  public function takes(): array {
    return [
      'project' => 'the slug of the ticket\'s project; needed',
      'key' => 'the ticket\'s key, as TICKET-12; needed',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function example(): string {
    return '{"project": "demo", "key": "TICKET-12"}';
  }

  /**
   * {@inheritdoc}
   */
  public function check(array $attributes): void {
    Given::only($attributes, ['project', 'key']);
    Given::word($attributes, 'project', 60);
    Given::word($attributes, 'key', 60);
  }

  /**
   * {@inheritdoc}
   */
  public function view(array $attributes, ?ActorInterface $reader): ?array {
    $project = $this->projects->find(Given::word($attributes, 'project', 60));
    if ($reader === NULL || $project === NULL || !$reader->mayUse($project->id)) {
      return NULL;
    }
    $ticket = $this->tickets->find($project->id, Given::word($attributes, 'key', 60));
    if ($ticket === NULL) {
      return NULL;
    }
    return [
      'project' => $project->slug,
      'key' => $ticket['id'],
      'title' => $ticket['title'],
      'state' => $ticket['status'],
    ];
  }

}
