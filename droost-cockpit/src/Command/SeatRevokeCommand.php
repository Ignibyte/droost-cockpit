<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Seats;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit seat:revoke` command: removes a seat, as its page does.
 *
 * By the same rules: refused while a session of it is open or a ticket it
 * holds is in progress. Its token stops working, the tickets it holds are
 * let go of, its name is free, and the removals log has it as the
 * operator's.
 */
#[AsCommand(name: 'cockpit:seat:revoke', description: 'Remove a seat: its token stops working, its tickets are let go of, its name is free')]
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
      $removal = $this->seats->revoke($name, new Operator());
      $to->say(sprintf('Seat %s removed: its token no longer works, and its name is free.%s', $name, $removal->note === '' ? '' : ' It ' . $removal->note . '.'));
      return 0;
    });
  }

}
