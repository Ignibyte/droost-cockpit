<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The two streams a command writes: what it says, and what it complains of.
 *
 * Lines are written as they are. A ticket's title or a seat's token is
 * never read as Symfony's `<tags>`.
 */
#[Exclude]
final class Streams {

  /**
   * Where a command says what it did: stdout.
   */
  private readonly OutputInterface $out;

  /**
   * Where it complains: stderr, when the output has one.
   */
  private readonly OutputInterface $err;

  public function __construct(OutputInterface $output) {
    $this->out = $output;
    $this->err = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
  }

  /**
   * Writes a line on stdout.
   */
  public function say(string $line): void {
    $this->out->writeln($line, OutputInterface::OUTPUT_RAW);
  }

  /**
   * Writes a line on stdout that is not for a person and is never left out.
   *
   * A protocol's message: `--quiet` does not silence it.
   */
  public function send(string $line): void {
    $this->out->writeln($line, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);
  }

  /**
   * Writes a line on stderr.
   */
  public function complain(string $line): void {
    $this->err->writeln($line, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);
  }

}
