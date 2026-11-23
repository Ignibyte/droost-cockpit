<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Seats;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit seat:token` command: a new token for a seat.
 *
 * The old one stops working.
 */
#[AsCommand(name: 'cockpit:seat:token', description: 'A new token for a seat; the old one stops working')]
final class SeatTokenCommand extends CockpitCommand {

  public function __construct(private readonly Seats $seats) {}

  /**
   * Gives the seat a new token and prints it on a line of its own.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The seat.')]
    string $name,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($name): int {
      $token = $this->seats->rotate($name);
      $to->say(sprintf('Seat %s has a new token, shown this once:', $name));
      $to->say($token);
      return 0;
    });
  }

}
