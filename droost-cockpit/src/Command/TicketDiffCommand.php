<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Checkout;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Support\Json;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit ticket:diff` command: a checkout's change, kept.
 *
 * What `git diff <base>` says in the project's directory: the working tree
 * against a commit or a branch. A newer diff replaces the one the cockpit
 * had; a tree with no change leaves it as it was.
 */
#[AsCommand(name: 'cockpit:ticket:diff', description: 'Keep a checkout\'s change against a base as a ticket\'s diff')]
final class TicketDiffCommand extends CockpitCommand {

  public function __construct(
    private readonly Projects $projects,
    private readonly Tickets $tickets,
    private readonly Checkout $checkout,
  ) {}

  /**
   * Reads the diff from git and keeps it; exits 1 where there is no git.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project.')]
    string $slug,
    #[Argument('The ticket.')]
    string $ticket,
    #[Option('The checkout; by default the cockpit\'s own checkout of the project.')]
    string $dir = '',
    #[Option('What the change is measured from: a branch, a tag or a commit.')]
    string $base = 'HEAD',
  ): int {
    return $this->attempt($output, function (Streams $to) use ($slug, $ticket, $dir, $base): int {
      $project = $this->projects->id($slug);
      // The ticket is looked up first: an id the project lacks is refused
      // before git is asked anything.
      $id = Json::string($this->tickets->get($project, $ticket), 'id', $ticket);
      $read = $this->checkout->diff($base, $dir === '' ? NULL : rtrim($dir, '/'));
      if (trim($read['diff']) === '') {
        $to->say(sprintf('%s: nothing differs from %s; its diff is as it was.', $id, $base));
        return 0;
      }
      $kept = $this->tickets->putDiff($project, $id, $read['diff'], $base, $read['head'], new Operator());
      $to->say(sprintf(
        '%s: %d file(s), %d line(s) added, %d removed, against %s%s.',
        $id,
        Json::int($kept, 'files'),
        Json::int($kept, 'additions'),
        Json::int($kept, 'deletions'),
        $base,
        ($kept['truncated'] ?? FALSE) === TRUE ? '; cut to the first 1 MiB' : '',
      ));
      return 0;
    });
  }

}
