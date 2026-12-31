<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\DocumentEdits;
use Droost\Cockpit\Domain\Projects;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit project:edited` command: a waiting edit's text, on stdout.
 *
 * How a person's edit of AGENTS.md or CLAUDE.md reaches the project: the
 * person runs this where the checkout is and their shell writes the file,
 * `cockpit project:edited my-site AGENTS.md > AGENTS.md`. It prints the
 * edit's bytes and nothing else, and writes no file itself. With no edit
 * waiting it prints nothing, says so on stderr and exits 1, so a file is
 * not emptied without a word.
 */
#[AsCommand(name: 'cockpit:project:edited', description: 'Print the edit that waits for a project\'s AGENTS.md or CLAUDE.md, to put into the checkout')]
final class ProjectEditedCommand extends CockpitCommand {

  public function __construct(
    private readonly Projects $projects,
    private readonly DocumentEdits $edits,
  ) {}

  /**
   * Prints the edit's text; exits 1 when none waits.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project.')]
    string $slug,
    #[Argument('The file: AGENTS.md or CLAUDE.md.')]
    string $path,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($output, $slug, $path): int {
      $project = $this->projects->find($slug);
      if ($project === NULL) {
        // The refusal every command gives for a slug that is no project's.
        $this->projects->id($slug);
        return 1;
      }
      $text = $this->edits->text($project, $path);
      // The bytes as they were saved: no line end is added, and --quiet
      // does not silence them.
      $output->write($text, FALSE, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);
      return 0;
    });
  }

}
