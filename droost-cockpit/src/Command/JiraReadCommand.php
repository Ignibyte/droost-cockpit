<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Jira;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Projects;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit jira:read` command: read the tickets of Jira, now.
 *
 * For an operator, or a timer: the cockpit has no daemon that reads. With
 * no project it reads every project that reads Jira, one after another,
 * and goes on past one that fails. It only reads Jira.
 */
#[AsCommand(name: 'cockpit:jira:read', description: 'Read a project\'s tickets from Jira: those updated since the last read, or the ones named; with no project, every project that reads Jira')]
final class JiraReadCommand extends CockpitCommand {

  public function __construct(
    private readonly Jira $jira,
    private readonly Projects $projects,
  ) {}

  /**
   * Reads, says what was read, and exits 1 when a read failed.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command's output.
   * @param string|null $slug
   *   The project, or NULL for every project that reads Jira.
   * @param list<string> $keys
   *   The tickets to read, by key; none for those that changed.
   * @param bool $all
   *   Whether every ticket is asked for.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project. Leave it out for every project that reads Jira.')]
    ?string $slug = NULL,
    #[Argument('The tickets to read, by key (EDG-12). Leave them out for the tickets updated since the last read.')]
    array $keys = [],
    #[Option('Ask for every ticket of the Jira project, and not only those updated since the last read.')]
    bool $all = FALSE,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($slug, $keys, $all): int {
      if ($slug !== NULL) {
        $to->say(Jira::line($this->jira->read($this->projects->bySlug($slug), $keys, $all, new Operator())));
        return 0;
      }
      $reading = $this->jira->reading();
      if ($reading === []) {
        $to->say('No project reads its tickets from Jira: nothing was asked. An admin sets one on its page, or: cockpit project:jira <slug> --account=<name> --project=<KEY>.');
        return 0;
      }
      $failed = 0;
      foreach ($reading as $project) {
        try {
          $to->say(Jira::line($this->jira->read($project, [], $all, new Operator())));
        }
        catch (CockpitError $refused) {
          $to->complain($project->slug . ': ' . $refused->getMessage());
          $failed++;
        }
      }
      return $failed === 0 ? 0 : 1;
    });
  }

}
