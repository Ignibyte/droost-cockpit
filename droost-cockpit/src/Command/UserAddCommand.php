<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Cli\Users;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit user:add` command: a person who signs in to the cockpit's pages.
 */
#[AsCommand(name: 'cockpit:user:add', description: 'Add a person who signs in to the cockpit\'s pages')]
final class UserAddCommand extends CockpitCommand {

  public function __construct(private readonly Users $users) {}

  /**
   * Adds the person, asking for a password when none is given.
   *
   * Someone who is no admin is told that they are in no project yet.
   */
  public function __invoke(
    InputInterface $input,
    OutputInterface $output,
    #[Argument('The name they sign in with.')]
    string $username,
    #[Option('Their name as the pages show it.')]
    string $name = '',
    #[Option('Their password; asked for, hidden, when left out.')]
    ?string $password = NULL,
    #[Option('Give them ROLE_ADMIN.')]
    bool $admin = FALSE,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($input, $output, $username, $name, $password, $admin): int {
      $user = $this->users->add($username, $password ?? self::askPassword($input, $output), $name, $admin);
      $to->say(sprintf('User %s added%s.', $user->username, $admin ? ', an admin' : ''));
      if (!$admin) {
        // An admin is in every project; anyone else is let into each.
        $to->say(sprintf('They are in no project yet. To let them into one: cockpit member:add <project> %s', $user->username));
      }
      return 0;
    });
  }

}
