<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Support\Json;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit ticket:list` command: a project's tickets, in the queue's order.
 */
#[AsCommand(name: 'cockpit:ticket:list', description: 'A project\'s tickets')]
final class TicketListCommand extends CockpitCommand {

  public function __construct(
    private readonly Projects $projects,
    private readonly Tickets $tickets,
  ) {}

  /**
   * Prints a line for each ticket.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project.')]
    string $slug,
    #[Option('Only the tickets in this state.')]
    ?string $status = NULL,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($slug, $status): int {
      foreach ($this->tickets->list($this->projects->id($slug), $status) as $ticket) {
        $to->say(sprintf(
          '%-12s %-12s %-8s %s%s',
          Json::string($ticket, 'id'),
          Json::string($ticket, 'status'),
          Json::string($ticket, 'type'),
          Json::string($ticket, 'title'),
          is_string($ticket['assignee']) ? '  [' . $ticket['assignee'] . ']' : '',
        ));
      }
      return 0;
    });
  }

}
