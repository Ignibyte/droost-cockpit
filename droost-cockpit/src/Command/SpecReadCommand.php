<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\SpecRead;
use Droost\Cockpit\Cli\Streams;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit spec:read` command: the specs of a checkout's droost runs, kept.
 *
 * The open run's spec and every archived run's, each under its ticket's key,
 * the oldest run first. It is how the specs of runs that are over get in,
 * and the spec of a run no supervisor hosts.
 */
#[AsCommand(name: 'cockpit:spec:read', description: 'Keep the specs of the droost runs in a project\'s directory, each under its ticket\'s key')]
final class SpecReadCommand extends CockpitCommand {

  public function __construct(private readonly SpecRead $specs) {}

  /**
   * Reads the directory's droost folder and keeps what it finds.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project.')]
    string $slug,
    #[Argument('Its directory: the checkout droost ran in.')]
    string $dir,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($slug, $dir): int {
      $this->specs->read($slug, $dir, $to);
      return 0;
    });
  }

}
