<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit project:list` command: the projects, with their ticket counts.
 */
#[AsCommand(name: 'cockpit:project:list', description: 'The projects, with their ticket counts')]
final class ProjectListCommand extends CockpitCommand {

  public function __construct(private readonly Projects $projects) {}

  /**
   * Prints a line for each project.
   */
  public function __invoke(OutputInterface $output): int {
    return $this->attempt($output, function (Streams $to): int {
      foreach ($this->projects->list() as $project) {
        $counts = self::counts(Json::record($project['tickets']));
        $to->say(sprintf('%-24s %-30s %s', Json::string($project, 'slug'), Json::string($project, 'name'), $counts));
      }
      return 0;
    });
  }

}
