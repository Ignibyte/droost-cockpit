<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Seats;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit seat:add` command: a new seat, and its token.
 */
#[AsCommand(name: 'cockpit:seat:add', description: 'Add a seat; prints its token, once')]
final class SeatAddCommand extends CockpitCommand {

  public function __construct(
    private readonly Projects $projects,
    private readonly Seats $seats,
  ) {}

  /**
   * Makes the seat and prints its token on a line of its own.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('Its name, unique in the cockpit.')]
    string $name,
    #[Option('Either manager or agent.')]
    string $role = '',
    #[Option('The project it is bound to; none only for a manager.')]
    ?string $project = NULL,
    #[Option('What sits in it: claude-desktop, codex, claude-code.')]
    string $host = '',
  ): int {
    return $this->attempt($output, function (Streams $to) use ($name, $role, $project, $host): int {
      $made = $this->seats->create($name, $role, $project === NULL ? NULL : $this->projects->id($project), $host);
      $bound = $project === NULL ? '' : ', ' . $project;
      $to->say(sprintf('Seat %s (%s%s) added. Its token, shown this once:', $made['seat']->name, $made['seat']->role, $bound));
      $to->say($made['token']);
      return 0;
    });
  }

}
