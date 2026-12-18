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
 * The `cockpit seat:limit` command: what one session of a seat may cost.
 *
 * What an admin does on the seat's page, held to the same rule, as the
 * operator.
 */
#[AsCommand(name: 'cockpit:seat:limit', description: 'Set what one session of a seat may cost in US dollars, or none for no limit')]
final class SeatLimitCommand extends CockpitCommand {

  public function __construct(private readonly Seats $seats) {}

  /**
   * Sets the seat's limit; exits 1 with the rule's line when it is refused.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The seat.')]
    string $name,
    #[Argument('The most one session may cost, in US dollars (5, 2.50, $10), or none for no limit.')]
    string $amount,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($name, $amount): int {
      $typed = trim(ltrim(trim($amount), '$'));
      $given = strtolower($typed) === 'none' ? NULL : (is_numeric($typed) ? (float) $typed : $typed);
      $to->say(Seats::budgetLine($this->seats->setSessionBudget($name, $given, new Operator())));
      return 0;
    });
  }

}
