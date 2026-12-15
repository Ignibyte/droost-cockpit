<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Members;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\People;
use Droost\Cockpit\Domain\Projects;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit member:add` command: lets a person into a project.
 */
#[AsCommand(name: 'cockpit:member:add', description: 'Let a person into a project: they see it and work in it')]
final class MemberAddCommand extends CockpitCommand {

  public function __construct(
    private readonly Projects $projects,
    private readonly People $people,
    private readonly Members $members,
  ) {}

  /**
   * Lets the person in, as the operator.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project\'s slug.')]
    string $project,
    #[Argument('The name the person signs in with.')]
    string $person,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($project, $person): int {
      $membership = $this->members->add($this->projects->bySlug($project), $this->people->entity($person), new Operator());
      $to->say(sprintf('%s is in the project %s.', $membership->user->username, $membership->project->slug));
      return 0;
    });
  }

}
