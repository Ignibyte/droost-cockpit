<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Cli\TicketImport;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit ticket:import` command: droost's Markdown tickets.
 */
#[AsCommand(name: 'cockpit:ticket:import', description: 'Bring in a folder of droost Markdown tickets (droost/tickets)')]
final class TicketImportCommand extends CockpitCommand {

  public function __construct(private readonly TicketImport $import) {}

  /**
   * Imports the folder's tickets and says how many came in.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project.')]
    string $slug,
    #[Argument('The folder of tickets, e.g. droost/tickets.')]
    string $dir,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($slug, $dir): int {
      $this->import->folder($slug, $dir, $to);
      return 0;
    });
  }

}
