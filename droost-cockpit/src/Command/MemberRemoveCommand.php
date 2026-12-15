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
 * The `cockpit member:remove` command: takes a person out of a project.
 */
#[AsCommand(name: 'cockpit:member:remove', description: 'Take a person out of a project: its pages are no longer there for them')]
final class MemberRemoveCommand extends CockpitCommand {

  public function __construct(
    private readonly Projects $projects,
    private readonly People $people,
    private readonly Members $members,
  ) {}

  /**
   * Takes the person out, as the operator.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project\'s slug.')]
    string $project,
    #[Argument('The name the person signs in with.')]
    string $person,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($project, $person): int {
      $in = $this->projects->bySlug($project);
      $who = $this->people->entity($person);
      $this->members->remove($in, $who, new Operator());
      $to->say(sprintf('%s is out of the project %s%s.', $who->username, $in->slug, $who->isAdmin() ? '; as an admin they still see it' : ''));
      return 0;
    });
  }

}
