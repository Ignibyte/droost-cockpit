<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Support\Json;
use Droost\Cockpit\Support\Time;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpError;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Jira as where a project's tickets come from: read, and never written.
 *
 * A project reads Jira once an admin names an account of the cockpit's
 * environment (JiraAccounts) and the Jira project's key, which must be the
 * project's ticket prefix, so a ticket keeps its own key. Until then
 * nothing of Jira is asked or shown, and a cockpit whose environment names
 * no account has no project that reads Jira: that is the whole switch.
 *
 * Reading is one thing a command, a manager's tool and a button do; there
 * is no daemon. Each read asks Jira Cloud's REST API, version 3, with GET
 * and nothing else: the search for a project's tickets, all of them the
 * first time and afterwards those updated since the last read, or the
 * issue endpoint for tickets named by key. The user and the token go in
 * the Authorization header, a redirect is not followed, and the client
 * that asks refuses an address on a private network.
 *
 * When Jira cannot be read, no ticket is changed and the project keeps why,
 * in words written here. Nothing the HTTP client says is ever repeated:
 * its errors can carry the request.
 */
final class Jira {

  /**
   * The state a ticket is in for each of Jira's kinds of status.
   */
  public const STATES = ['new' => 'backlog', 'indeterminate' => 'in_progress', 'done' => 'done'];

  /**
   * How many tickets one question to Jira asks for.
   */
  private const PAGE = 100;

  /**
   * How many such questions one read asks at most: 20,000 tickets.
   */
  private const MOST_PAGES = 200;

  /**
   * How many tickets one read may name by key.
   */
  public const MOST_KEYS = 20;

  /**
   * How many minutes before the last read a later read asks from.
   *
   * Jira's clock and the cockpit's need not agree to the minute.
   */
  private const OVERLAP = 10;

  /**
   * Constructs the service.
   *
   * @param \Droost\Cockpit\Domain\Unit $unit
   *   The unit of work.
   * @param \Droost\Cockpit\Domain\Projects $projects
   *   The projects.
   * @param \Droost\Cockpit\Domain\Tickets $tickets
   *   The tickets: the only code that writes one.
   * @param \Droost\Cockpit\Domain\JiraAccounts $accounts
   *   The accounts the environment names.
   * @param \Symfony\Contracts\HttpClient\HttpClientInterface $http
   *   What asks Jira: it refuses an address on a private network.
   * @param \Psr\Log\LoggerInterface $logger
   *   Where a failed read is written, in the cockpit's own words.
   */
  public function __construct(
    private readonly Unit $unit,
    private readonly Projects $projects,
    private readonly Tickets $tickets,
    private readonly JiraAccounts $accounts,
    #[Autowire(service: 'cockpit.jira_http')]
    private readonly HttpClientInterface $http,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Whether a project of this cockpit can read Jira at all.
   *
   * It can when the environment names an account. When it names none the
   * cockpit shows no setting, tool or line of Jira.
   */
  public function available(): bool {
    return $this->accounts->names() !== [];
  }

  /**
   * The accounts an admin may choose from, by name.
   *
   * @return list<string>
   *   The names.
   */
  public function accounts(): array {
    return $this->accounts->names();
  }

  /**
   * Sets a project to read its tickets from Jira. An admin's.
   *
   * @param string $slug
   *   The project.
   * @param string $account
   *   The account, by its name in the environment.
   * @param string $jiraProject
   *   The Jira project's key: the project's ticket prefix.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who sets it: an admin, or the operator.
   *
   * @return array<string, mixed>
   *   What now holds, as about() says it.
   */
  public function set(string $slug, string $account, string $jiraProject, ActorInterface $by): array {
    self::byAdmin($by);
    $project = $this->projects->bySlug($slug);
    $account = strtolower(trim($account));
    $jiraProject = trim($jiraProject);
    if ($account === '' || $jiraProject === '') {
      throw CockpitError::invalid('name the Jira account and the Jira project\'s key.');
    }
    // The site is read too: an account whose site the cockpit would not
    // ask is refused now, and not at the first read.
    $this->accounts->site($account);
    if ($jiraProject !== $project->ticketPrefix) {
      throw CockpitError::invalid(sprintf('a ticket read from Jira keeps its own key, so the Jira project\'s key has to be the project\'s ticket prefix: %s has %s, not %s. Add the project with that prefix (cockpit project:add <slug> --prefix=%s).', $project->slug, $project->ticketPrefix, mb_substr($jiraProject, 0, 40), mb_substr($jiraProject, 0, 40)));
    }
    if ($project->jiraAccount !== $account || $project->jiraProject !== $jiraProject) {
      $project->jiraAccount = $account;
      $project->jiraProject = $jiraProject;
      $project->jiraSetBy = mb_substr($by->actorName(), 0, 190);
      // What was read with another account or from another project says
      // nothing of this one.
      $project->jiraReadAt = NULL;
      $project->jiraFailedAt = NULL;
      $project->jiraError = '';
      $project->updatedAt = Time::now();
      $this->unit->atomic(static fn () => NULL);
    }
    return $this->about($project);
  }

  /**
   * Stops a project reading Jira. An admin's.
   *
   * Its tickets stay, and are ordinary tickets from then on.
   *
   * @return array<string, mixed>
   *   What now holds, as about() says it.
   */
  public function off(string $slug, ActorInterface $by): array {
    self::byAdmin($by);
    $project = $this->projects->bySlug($slug);
    if ($project->readsJira() || $project->jiraError !== '') {
      $project->jiraAccount = '';
      $project->jiraProject = '';
      $project->jiraSetBy = mb_substr($by->actorName(), 0, 190);
      $project->jiraReadAt = NULL;
      $project->jiraFailedAt = NULL;
      $project->jiraError = '';
      $project->updatedAt = Time::now();
      $this->unit->atomic(static fn () => NULL);
    }
    return $this->about($project);
  }

  /**
   * Where a project's tickets are read from, for a page or a command.
   *
   * @return array{on: bool, account: string, site: string, project: string, set_by: string, read_at: \DateTimeImmutable|null, failed_at: \DateTimeImmutable|null, error: string}
   *   Whether it reads Jira; the account's name; the site's host, or ''
   *   when the environment no longer names the account; the Jira project;
   *   who set it; when Jira was last read; and when and why a read failed
   *   since. Never the user or the token.
   */
  public function about(Project $project): array {
    $site = '';
    if ($project->readsJira()) {
      try {
        $site = $this->accounts->host($project->jiraAccount);
      }
      catch (CockpitError) {
        // The next read says what the environment lacks.
      }
    }
    return [
      'on' => $project->readsJira(),
      'account' => $project->jiraAccount,
      'site' => $site,
      'project' => $project->jiraProject,
      'set_by' => $project->jiraSetBy,
      'read_at' => $project->jiraReadAt,
      'failed_at' => $project->jiraFailedAt,
      'error' => $project->jiraError,
    ];
  }

  /**
   * The projects that read Jira, by slug.
   *
   * @return list<\Droost\Cockpit\Entity\Project>
   *   The projects.
   */
  public function reading(): array {
    return array_values(array_filter($this->projects->all(), static fn (Project $project): bool => $project->readsJira()));
  }

  /**
   * Reads a project's tickets from Jira, now.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param list<string> $keys
   *   The tickets to read, by key; none for the project's tickets: every
   *   one the first time, and afterwards those Jira updated since.
   * @param bool $all
   *   Whether every ticket is asked for, whatever was read before.
   * @param \Droost\Cockpit\Domain\ActorInterface|null $by
   *   Who reads: a manager in the project; NULL for the cockpit itself.
   *
   * @return array{project: string, jira_project: string, site: string, asked: string, read: int, new: int, changed: int, unchanged: int, passed_over: int, read_at: string|null}
   *   What was read: how many tickets, and how many of them were new here,
   *   changed, as they were, and passed over (removed here, or not a
   *   ticket of the Jira project).
   */
  public function read(Project $project, array $keys = [], bool $all = FALSE, ?ActorInterface $by = NULL): array {
    Members::within($project->id, $by);
    if ($by !== NULL && !$by->isManager()) {
      throw CockpitError::forbidden('reading Jira is a manager\'s: an agent\'s seat reads the ticket it was given.');
    }
    if (!$project->readsJira()) {
      throw CockpitError::conflict(sprintf('%1$s does not read its tickets from Jira. An admin sets that on the project\'s page, or: cockpit project:jira %1$s --account=<name> --project=<KEY>.', $project->slug));
    }
    $keys = array_values(array_unique(array_map(trim(...), $keys)));
    if (count($keys) > self::MOST_KEYS) {
      throw CockpitError::invalid(sprintf('name %d tickets at most, or none for all that changed.', self::MOST_KEYS));
    }
    foreach ($keys as $key) {
      if (preg_match('/\A' . preg_quote($project->jiraProject, '/') . '-[1-9]\d{0,8}\z/', $key) !== 1) {
        throw CockpitError::invalid(sprintf('%s is not a ticket of the Jira project %s: its tickets are %s-<n>.', mb_substr($key, 0, 60), $project->jiraProject, $project->jiraProject));
      }
    }
    $at = Time::now();
    $since = $all || $keys !== [] ? NULL : $project->jiraReadAt;
    try {
      $account = $this->accounts->account($project->jiraAccount);
      $issues = $keys === [] ? $this->search($account, $project, $since, $at) : $this->named($account, $project, $keys);
    }
    catch (CockpitError $failed) {
      // A ticket Jira does not have is an answer, and Jira was read.
      if ($failed->status !== 404) {
        $this->failed($project, $failed->getMessage());
      }
      throw $failed;
    }
    $host = substr($account['site'], strlen('https://'));
    $counts = ['new' => 0, 'changed' => 0, 'unchanged' => 0, 'removed' => 0];
    $passed = 0;
    $this->unit->atomic(function () use ($project, $issues, $account, $at, $keys, &$counts, &$passed): void {
      foreach ($issues as $issue) {
        $read = self::ticket($issue, $project->jiraProject, $account['site']);
        if ($read === NULL) {
          $passed++;
          continue;
        }
        $counts[$this->tickets->readFromJira($project->id, $read['number'], $read, $at)]++;
      }
      if ($keys === []) {
        $project->jiraReadAt = $at;
      }
      $project->jiraFailedAt = NULL;
      $project->jiraError = '';
    });
    return [
      'project' => $project->slug,
      'jira_project' => $project->jiraProject,
      'site' => $host,
      'asked' => $keys !== [] ? 'the tickets named' : ($since === NULL ? 'every ticket' : 'the tickets updated since the last read'),
      'read' => count($issues),
      'new' => $counts['new'],
      'changed' => $counts['changed'],
      'unchanged' => $counts['unchanged'],
      'passed_over' => $passed + $counts['removed'],
      'read_at' => Time::text($project->jiraReadAt),
    ];
  }

  /**
   * What a read did, in one line.
   *
   * @param array<string, mixed> $read
   *   What read() answered.
   */
  public static function line(array $read): string {
    $n = static fn (string $key): int => is_int($read[$key] ?? NULL) ? $read[$key] : 0;
    $line = sprintf(
      '%s: %d ticket(s) read from %s at %s (%s): %d new, %d changed, %d unchanged.',
      Json::string($read, 'project'),
      $n('read'),
      Json::string($read, 'jira_project'),
      Json::string($read, 'site'),
      Json::string($read, 'asked'),
      $n('new'),
      $n('changed'),
      $n('unchanged'),
    );
    return $n('passed_over') === 0 ? $line : $line . sprintf(' %d passed over: removed here, or not a ticket of that Jira project.', $n('passed_over'));
  }

  /**
   * A project's tickets, as Jira's search answers them.
   *
   * @param array{site: string, user: string, token: string} $account
   *   The account.
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param \DateTimeImmutable|null $since
   *   When Jira was last read; NULL to ask for every ticket.
   * @param \DateTimeImmutable $now
   *   When this read began.
   *
   * @return list<array<string, mixed>>
   *   The issues.
   */
  private function search(#[\SensitiveParameter] array $account, Project $project, ?\DateTimeImmutable $since, \DateTimeImmutable $now): array {
    $jql = sprintf('project = "%s"', $project->jiraProject);
    if ($since !== NULL) {
      // A length of time and not a date: Jira reads a date in the clock of
      // the account that asks.
      $minutes = intdiv(max(0, $now->getTimestamp() - $since->getTimestamp()), 60) + 1 + self::OVERLAP;
      $jql .= sprintf(' AND updated >= -%dm', $minutes);
    }
    $jql .= ' ORDER BY key ASC';
    $issues = [];
    $next = NULL;
    for ($page = 0; $page < self::MOST_PAGES; $page++) {
      $query = [
        'jql' => $jql,
        'fields' => 'summary,description,status,issuetype',
        'maxResults' => self::PAGE,
      ] + ($next === NULL ? [] : ['nextPageToken' => $next]);
      $answer = $this->get($account, '/rest/api/3/search/jql', $query, sprintf('it may have no project %s, or the account may not see it', $project->jiraProject));
      if (!is_array($answer['issues'] ?? NULL)) {
        throw self::fail($account, 'answered what is not its list of tickets');
      }
      foreach ($answer['issues'] as $issue) {
        $issues[] = Json::record($issue);
      }
      $next = is_string($answer['nextPageToken'] ?? NULL) && $answer['nextPageToken'] !== '' ? $answer['nextPageToken'] : NULL;
      if ($next === NULL) {
        return $issues;
      }
    }
    throw self::fail($account, sprintf('has more than %d tickets to give at once, which is more than one read takes: read them by key', self::PAGE * self::MOST_PAGES));
  }

  /**
   * Tickets named by key, each as Jira's issue endpoint answers it.
   *
   * @param array{site: string, user: string, token: string} $account
   *   The account.
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param list<string> $keys
   *   The keys, each one of the Jira project's.
   *
   * @return list<array<string, mixed>>
   *   The issues.
   */
  private function named(#[\SensitiveParameter] array $account, Project $project, array $keys): array {
    $issues = [];
    foreach ($keys as $key) {
      $fields = ['fields' => 'summary,description,status,issuetype'];
      $issue = $this->get($account, '/rest/api/3/issue/' . $key, $fields, '', $key);
      // Jira answers a ticket that was moved under its new key: that is
      // another project's ticket now.
      if (Json::string($issue, 'key') !== $key) {
        throw CockpitError::notFound(sprintf('Jira has no %s in the project %s: it may have been moved.', $key, $project->jiraProject));
      }
      $issues[] = $issue;
    }
    return $issues;
  }

  /**
   * One GET to Jira, answered as its decoded JSON object.
   *
   * Every failure is a CockpitError in words written here. The client's
   * own error is never read: it can hold the address and the headers.
   *
   * @param array{site: string, user: string, token: string} $account
   *   The account.
   * @param string $path
   *   The path under the site.
   * @param array<string, int|string> $query
   *   The query.
   * @param string $refused
   *   What a 400 may mean, for the line that says it.
   * @param string $ticket
   *   The ticket asked for, when it is one: a 404 is then "no such ticket".
   *
   * @return array<string, mixed>
   *   The answer.
   */
  private function get(#[\SensitiveParameter] array $account, string $path, array $query, string $refused = '', string $ticket = ''): array {
    try {
      $response = $this->http->request('GET', $account['site'] . $path, [
        'query' => $query,
        'auth_basic' => [$account['user'], $account['token']],
        'headers' => ['Accept' => 'application/json'],
        'max_redirects' => 0,
        'timeout' => 20,
        'max_duration' => 60,
      ]);
      $status = $response->getStatusCode();
      $body = $status === 200 ? $response->getContent(FALSE) : '';
      if ($status !== 200) {
        $response->cancel();
      }
    }
    catch (HttpError) {
      throw self::fail($account, 'did not answer, or its address is on a private network, which the cockpit does not ask');
    }
    if ($status === 404 && $ticket !== '') {
      throw CockpitError::notFound(sprintf('Jira has no %s, or the account may not see it.', $ticket));
    }
    if ($status !== 200) {
      throw self::fail($account, match (TRUE) {
        $status === 401 => 'refused the account (401): its user or its token is not accepted',
        $status === 403 => 'refused the account (403): it may not read there',
        $status === 400 && $refused !== '' => sprintf('refused the question (400): %s', $refused),
        $status === 429 => 'asked the cockpit to wait (429): read again later',
        $status >= 300 && $status < 400 => sprintf('answered %d, a redirect, which the cockpit does not follow', $status),
        default => sprintf('answered %d, not 200', $status),
      });
    }
    $decoded = json_decode($body, TRUE);
    if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
      throw self::fail($account, 'answered what is not JSON as Jira writes it');
    }
    return Json::record($decoded);
  }

  /**
   * A failed read, in one line: the site's host and what it did.
   *
   * @param array{site: string, user: string, token: string} $account
   *   The account: only its site is said.
   * @param string $what
   *   What Jira did.
   */
  private static function fail(#[\SensitiveParameter] array $account, string $what): CockpitError {
    return CockpitError::conflict(sprintf('Jira at %s %s. Nothing was changed.', substr($account['site'], strlen('https://')), $what));
  }

  /**
   * Keeps that a read failed and why, and writes it to the log.
   */
  private function failed(Project $project, string $why): void {
    $project->jiraFailedAt = Time::now();
    $project->jiraError = mb_substr(ucfirst($why), 0, 255);
    $this->unit->atomic(static fn () => NULL);
    $this->logger->warning('Jira could not be read for the project {project}: {why}', [
      'project' => $project->slug,
      'why' => $why,
    ]);
  }

  /**
   * One of Jira's issues as the ticket it is here, or NULL.
   *
   * @param array<string, mixed> $issue
   *   The issue.
   * @param string $jiraProject
   *   The Jira project's key.
   * @param string $site
   *   The site, for the ticket's address there.
   *
   * @return array{number: int, title: string, type: string, body: string, state: string, status: string, category: string, url: string}|null
   *   The ticket, or NULL for an issue of another project.
   */
  private static function ticket(array $issue, string $jiraProject, string $site): ?array {
    $key = Json::string($issue, 'key');
    if (preg_match('/\A' . preg_quote($jiraProject, '/') . '-([1-9]\d{0,8})\z/', $key, $m) !== 1) {
      return NULL;
    }
    $fields = Json::record($issue['fields'] ?? NULL);
    $status = Json::record($fields['status'] ?? NULL);
    $category = Json::string(Json::record($status['statusCategory'] ?? NULL), 'key');
    // A status of no kind Jira names is one nobody has started.
    $category = isset(self::STATES[$category]) ? $category : 'new';
    $type = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(Json::string(Json::record($fields['issuetype'] ?? NULL), 'name'))) ?? '', '-');
    return [
      'number' => (int) $m[1],
      'title' => trim(preg_replace('/\s+/u', ' ', Json::string($fields, 'summary')) ?? ''),
      'type' => $type === '' ? 'feature' : mb_substr($type, 0, 32),
      'body' => Adf::markdown($fields['description'] ?? NULL),
      'state' => self::STATES[$category],
      'status' => Json::string($status, 'name'),
      'category' => $category,
      'url' => $site . '/browse/' . $key,
    ];
  }

  /**
   * Refuses whoever is no admin: where tickets come from is an admin's.
   */
  private static function byAdmin(ActorInterface $by): void {
    if ($by instanceof Operator || ($by instanceof User && $by->isAdmin())) {
      return;
    }
    throw CockpitError::forbidden('only an admin says where a project\'s tickets are read from.');
  }

}
