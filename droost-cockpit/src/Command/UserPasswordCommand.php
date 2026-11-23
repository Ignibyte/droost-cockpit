<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Cli\Users;
use Droost\Cockpit\CockpitError;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit user:password` command: a new password for a person.
 *
 * The old one stops working.
 */
#[AsCommand(name: 'cockpit:user:password', description: 'A new password for a person; the old one stops working')]
final class UserPasswordCommand extends CockpitCommand {

  public function __construct(private readonly Users $users) {}

  /**
   * Sets the password, asking for it when none is given.
   */
  public function __invoke(
    InputInterface $input,
    OutputInterface $output,
    #[Argument('The name they sign in with.')]
    string $username,
    #[Option('The new password; asked for, hidden, when left out.')]
    ?string $password = NULL,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($input, $output, $username, $password): int {
      // Nobody is asked for a password for a person the cockpit lacks.
      if ($this->users->find($username) === NULL) {
        throw CockpitError::notFound(sprintf('no user named %s.', trim($username)));
      }
      $this->users->password($username, $password ?? self::askPassword($input, $output));
      $to->say(sprintf('User %s has a new password.', trim($username)));
      return 0;
    });
  }

}
