<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\People;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit user:password` command: a new password for a person.
 *
 * The old one stops working, and the people's log says the operator set it.
 */
#[AsCommand(name: 'cockpit:user:password', description: 'A new password for a person; the old one stops working')]
final class UserPasswordCommand extends CockpitCommand {

  public function __construct(private readonly People $people) {}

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
      $this->people->entity($username);
      $this->people->set($username, $password ?? self::askPassword($input, $output), new Operator());
      $to->say(sprintf('User %s has a new password.', trim($username)));
      return 0;
    });
  }

}
