<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Entity\Seat;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit seat:agent` command: which agent a seat's supervisor starts.
 *
 * What an admin does on the seat's page, held to the same rule, as the
 * operator.
 */
#[AsCommand(name: 'cockpit:seat:agent', description: 'Choose which agent a seat\'s supervisor starts: claude-code or codex')]
final class SeatAgentCommand extends CockpitCommand {

  public function __construct(private readonly Seats $seats) {}

  /**
   * Sets the seat's agent; exits 1 with the rule's line when it is refused.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The seat.')]
    string $name,
    #[Argument('The agent its supervisor starts: claude-code or codex.')]
    string $agent,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($name, $agent): int {
      $seat = $this->seats->setAgent($name, $agent, new Operator());
      $to->say(sprintf('The seat %s\'s supervisor starts %s from its next ticket.', $seat->name, $seat->agent === Seat::CODEX ? 'Codex' : 'Claude Code'));
      return 0;
    });
  }

}
