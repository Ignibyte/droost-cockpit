<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Cli\Users;
use Droost\Cockpit\Support\Time;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit user:list` command: the people who can sign in.
 */
#[AsCommand(name: 'cockpit:user:list', description: 'The people who can sign in to the cockpit\'s pages')]
final class UserListCommand extends CockpitCommand {

  public function __construct(private readonly Users $users) {}

  /**
   * Prints a line for each person.
   */
  public function __invoke(OutputInterface $output): int {
    return $this->attempt($output, function (Streams $to): int {
      foreach ($this->users->all() as $user) {
        $to->say(sprintf(
          '%-24s %-30s %-6s last signed in %s',
          $user->username,
          $user->displayName,
          in_array('ROLE_ADMIN', $user->roles, TRUE) ? 'admin' : '',
          Time::text($user->lastLoginAt) ?? 'never',
        ));
      }
      return 0;
    });
  }

}
