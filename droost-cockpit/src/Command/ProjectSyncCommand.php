<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\ProjectSync;
use Droost\Cockpit\Cli\Streams;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit project:sync` command: a project's own account of itself, kept.
 *
 * Its AGENTS.md, droost wiki and lever file, and with --droost its facts
 * from `droost brief`.
 */
#[AsCommand(name: 'cockpit:project:sync', description: 'Keep a project\'s documents, and with --droost its facts')]
final class ProjectSyncCommand extends CockpitCommand {

  public function __construct(private readonly ProjectSync $sync) {}

  /**
   * Keeps the documents, then the facts when droost is named.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project.')]
    string $slug,
    #[Argument('Its directory.')]
    string $dir,
    #[Option('Its droost command, whose brief becomes its facts.')]
    string $droost = '',
  ): int {
    return $this->attempt($output, function (Streams $to) use ($slug, $dir, $droost): int {
      $this->sync->documents($slug, $dir, $to);
      if ($droost !== '') {
        $this->sync->brief($slug, $dir, $droost, $to);
      }
      return 0;
    });
  }

}
