<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Schema;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit migrate` command: brings the database to this code's schema.
 */
#[AsCommand(name: 'cockpit:migrate', description: 'Bring the database to this code\'s schema')]
final class MigrateCommand extends CockpitCommand {

  public function __construct(private readonly Schema $schema) {}

  /**
   * Runs the migrations the database has not run, and names them.
   */
  public function __invoke(OutputInterface $output): int {
    return $this->attempt($output, function (Streams $to): int {
      $ran = $this->schema->migrate();
      $to->say($ran === [] ? 'The schema is current.' : 'Ran ' . implode(', ', $ran) . '.');
      return 0;
    });
  }

}
