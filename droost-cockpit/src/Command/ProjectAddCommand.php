<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Support\Json;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit project:add` command: a new project to run tickets for.
 */
#[AsCommand(name: 'cockpit:project:add', description: 'Add a project')]
final class ProjectAddCommand extends CockpitCommand {

  public function __construct(private readonly Projects $projects) {}

  /**
   * Adds the project and says what its tickets are called.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('Its short name: lower case letters, digits and dashes.')]
    string $slug,
    #[Option('Its name as a person reads it.')]
    string $name = '',
    #[Option('What it is.')]
    string $description = '',
    #[Option('Where its code is: a path or a URL.')]
    string $repo = '',
    #[Option('What its ticket ids start with.')]
    string $prefix = 'TICKET',
  ): int {
    return $this->attempt($output, function (Streams $to) use ($slug, $name, $description, $repo, $prefix): int {
      $project = $this->projects->create($slug, $name, $description, $repo, $prefix);
      $to->say(sprintf('Project %s added. Its tickets are %s-<n>.', Json::string($project, 'slug'), Json::string($project, 'ticket_prefix')));
      return 0;
    });
  }

}
