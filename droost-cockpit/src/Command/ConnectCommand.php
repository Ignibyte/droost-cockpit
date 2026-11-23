<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Connect;
use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Seats;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The `cockpit connect` command: what to paste into each host.
 *
 * The lines that sit Claude Desktop, Claude Code or Codex in a seat.
 */
#[AsCommand(name: 'cockpit:connect', description: 'What to paste into Claude Desktop, Claude Code and Codex')]
final class ConnectCommand extends CockpitCommand {

  public function __construct(
    private readonly Seats $seats,
    #[Autowire('%kernel.project_dir%')]
    private readonly string $root,
  ) {}

  /**
   * Prints each host's lines.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The seat.')]
    string $seat,
    #[Option('The cockpit\'s origin as the host reaches it.')]
    string $url = '',
    #[Option('The seat\'s token, when the lines should carry it.')]
    string $token = '',
    #[Option('The docker container the stdio command runs in.')]
    string $container = '',
    #[Option('Where the cockpit is installed, as that container sees it; by default, where it is.')]
    string $root = '',
  ): int {
    return $this->attempt($output, function (Streams $to) use ($seat, $url, $token, $container, $root): int {
      $sat = $this->seats->byName($seat);
      if ($sat === NULL) {
        throw CockpitError::notFound(sprintf('no seat named %s. Make it with `cockpit seat:add %s --role=manager`.', $seat, $seat));
      }
      $to->say(Connect::text($sat, $url, $token, $container, $root !== '' ? rtrim($root, '/') : $this->root));
      return 0;
    });
  }

}
