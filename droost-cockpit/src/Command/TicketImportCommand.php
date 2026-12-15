<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Cli\TicketImport;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit ticket:import` command: droost's Markdown tickets.
 */
#[AsCommand(name: 'cockpit:ticket:import', description: 'Bring in a folder of droost Markdown tickets (droost/tickets)')]
final class TicketImportCommand extends CockpitCommand {

  public function __construct(private readonly TicketImport $import) {}

  /**
   * Imports the folder's tickets and says how many came in.
   *
   * With --update, a ticket the project has is brought up to its file.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project.')]
    string $slug,
    #[Argument('The folder of tickets, e.g. droost/tickets.')]
    string $dir,
    #[Option('Bring each ticket the project has up to its file: its words, state, order and what it waits on.')]
    bool $update = FALSE,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($slug, $dir, $update): int {
      $this->import->folder($slug, $dir, $to, $update);
      return 0;
    });
  }

}
