<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Seats;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit seat:revoke` command: ends a seat, so its token no longer works.
 */
#[AsCommand(name: 'cockpit:seat:revoke', description: 'End a seat: its token stops working')]
final class SeatRevokeCommand extends CockpitCommand {

  public function __construct(private readonly Seats $seats) {}

  /**
   * Ends the seat.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The seat.')]
    string $name,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($name): int {
      $this->seats->revoke($name);
      $to->say(sprintf('Seat %s revoked: its token no longer works.', $name));
      return 0;
    });
  }

}
