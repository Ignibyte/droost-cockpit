<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Members;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Support\Time;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit member:list` command: who is in a project.
 */
#[AsCommand(name: 'cockpit:member:list', description: 'Who is in a project, and who let each in')]
final class MemberListCommand extends CockpitCommand {

  public function __construct(
    private readonly Projects $projects,
    private readonly Members $members,
  ) {}

  /**
   * Prints a line for each person let in, and one for the admins.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project\'s slug.')]
    string $project,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($project): int {
      foreach ($this->members->of($this->projects->bySlug($project)) as $membership) {
        $to->say(sprintf(
          '%-24s %-30s let in by %s, %s',
          $membership->user->username,
          $membership->user->displayName,
          $membership->addedBy,
          Time::text($membership->addedAt),
        ));
      }
      $admins = array_map(static fn (User $admin): string => $admin->username, $this->members->admins());
      if ($admins !== []) {
        $to->say(sprintf('An admin is in every project: %s.', implode(', ', $admins)));
      }
      return 0;
    });
  }

}
