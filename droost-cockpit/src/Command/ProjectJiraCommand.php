<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Jira;
use Droost\Cockpit\Domain\JiraAccounts;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Support\Time;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit project:jira` command: whether a project reads Jira.
 *
 * What an admin does on the project's Settings page, held to the same rule,
 * as the operator. It takes an account's name and never a site, a user or a
 * token: those are lines of the cockpit's environment, and none of them is
 * printed here but the site.
 */
#[AsCommand(name: 'cockpit:project:jira', description: 'Say which Jira account and project a project\'s tickets are read from, or that it reads none; alone, show what is set')]
final class ProjectJiraCommand extends CockpitCommand {

  public function __construct(
    private readonly Jira $jira,
    private readonly Projects $projects,
  ) {}

  /**
   * Sets it, turns it off, or says what holds.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project.')]
    string $slug,
    #[Option('The Jira account, by its name in the cockpit\'s environment: main for COCKPIT_JIRA_MAIN_SITE, _USER and _TOKEN.')]
    ?string $account = NULL,
    #[Option('The Jira project\'s key, which is the project\'s ticket prefix.')]
    ?string $project = NULL,
    #[Option('Stop reading Jira: the tickets stay, as ordinary tickets.')]
    bool $off = FALSE,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($slug, $account, $project, $off): int {
      if ($off && ($account !== NULL || $project !== NULL)) {
        throw CockpitError::invalid('give --off alone, or --account and --project.');
      }
      if ($off) {
        $this->jira->off($slug, new Operator());
      }
      elseif ($account !== NULL || $project !== NULL) {
        $this->jira->set($slug, $account ?? '', $project ?? '', new Operator());
      }
      $about = $this->jira->about($this->projects->bySlug($slug));
      if (!$about['on']) {
        $accounts = $this->jira->accounts();
        $to->say(sprintf('%s does not read its tickets from Jira. %s', $slug, $accounts === [] ? ucfirst(JiraAccounts::NONE) : 'The accounts the environment names: ' . implode(', ', $accounts) . '.'));
        return 0;
      }
      $to->say(sprintf(
        '%s reads its tickets from the Jira project %s at %s, with the account %s. %s',
        $slug,
        $about['project'],
        $about['site'] === '' ? 'a site the environment no longer names' : $about['site'],
        $about['account'],
        $about['read_at'] === NULL ? 'Not read yet: cockpit jira:read ' . $slug . '.' : 'Last read ' . Time::text($about['read_at']) . '.',
      ));
      if ($about['error'] !== '') {
        $to->say(sprintf('The last read failed, %s: %s', Time::text($about['failed_at']), $about['error']));
      }
      return 0;
    });
  }

}
