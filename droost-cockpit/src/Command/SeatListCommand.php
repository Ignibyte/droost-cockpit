<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit seat:list` command: the seats and what each holds.
 */
#[AsCommand(name: 'cockpit:seat:list', description: 'The seats, when each was last seen and what it holds')]
final class SeatListCommand extends CockpitCommand {

  public function __construct(private readonly Seats $seats) {}

  /**
   * Prints a line for each seat that has not been ended.
   */
  public function __invoke(OutputInterface $output): int {
    return $this->attempt($output, function (Streams $to): int {
      foreach ($this->seats->list() as $seat) {
        $holding = is_array($seat['holding']) ? array_filter($seat['holding'], is_string(...)) : [];
        $to->say(sprintf(
          '%-24s %-8s %-18s %-16s %-12s last seen %s%s%s',
          Json::string($seat, 'name'),
          Json::string($seat, 'role'),
          Json::string($seat, 'project', '(every project)'),
          Json::string($seat, 'host'),
          Json::string($seat, 'agent', '-'),
          Json::string($seat, 'last_seen_at', 'never'),
          $holding === [] ? '' : '  holds ' . implode(', ', $holding),
          // What one session may cost is said of a seat that hosts one.
          Json::string($seat, 'role') !== Seat::AGENT ? '' : (is_float($seat['session_budget_usd']) ? sprintf('  a session may cost $%s', number_format($seat['session_budget_usd'], 2)) : '  no limit on a session\'s cost'),
        ));
      }
      return 0;
    });
  }

}
