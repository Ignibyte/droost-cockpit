<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\ProjectSync;
use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Projects;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit project:facts` command: a project's facts from a brief piped in.
 *
 * For when droost runs where the cockpit cannot start it, in another
 * container: `droost brief | cockpit project:facts my-site`. The same facts
 * are kept as `project:sync --droost` keeps.
 */
#[AsCommand(name: 'cockpit:project:facts', description: 'Keep a project\'s facts from what `droost brief` printed, on stdin')]
final class ProjectFactsCommand extends CockpitCommand {

  public function __construct(
    private readonly Projects $projects,
    private readonly ProjectSync $sync,
  ) {}

  /**
   * Reads the brief on stdin and keeps its facts; exits 1 when it has none.
   */
  public function __invoke(
    InputInterface $input,
    OutputInterface $output,
    #[Argument('The project.')]
    string $slug,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($input, $slug): int {
      $this->projects->id($slug);
      $stream = $input instanceof StreamableInputInterface ? $input->getStream() : NULL;
      if ($stream === NULL && stream_isatty(STDIN)) {
        throw CockpitError::invalid(sprintf('project:facts reads a brief on stdin: droost brief | cockpit project:facts %s', $slug));
      }
      if (!$this->sync->facts($slug, (string) stream_get_contents($stream ?? STDIN), $to)) {
        throw CockpitError::invalid('stdin held no facts: pipe in what `droost brief` prints.');
      }
      return 0;
    });
  }

}
