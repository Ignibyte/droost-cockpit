<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Extensions;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\Project;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit extension:list` command: the extensions that are for projects.
 */
#[AsCommand(name: 'cockpit:extension:list', description: 'The extensions that are for projects, each with the projects it is on for')]
final class ExtensionListCommand extends CockpitCommand {

  public function __construct(private readonly Extensions $extensions) {}

  /**
   * Prints a line for each such extension, and one for each name given twice.
   */
  public function __invoke(OutputInterface $output): int {
    return $this->attempt($output, function (Streams $to): int {
      $operator = new Operator();
      foreach ($this->extensions->declared() as $name => $extension) {
        $slugs = array_map(static fn (Project $project): string => $project->slug, $this->extensions->projects($name, $operator));
        $to->say(sprintf('%-24s %-30s %s', $name, $extension['title'], $slugs === [] ? 'on for no project' : 'on for ' . implode(', ', $slugs)));
      }
      foreach ($this->extensions->clashLines() as $line) {
        $to->say($line);
      }
      return 0;
    });
  }

}
