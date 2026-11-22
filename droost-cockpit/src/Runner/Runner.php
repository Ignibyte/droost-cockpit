<?php

declare(strict_types=1);

namespace Droost\Cockpit\Runner;

/**
 * Starts an agent for each ticket handed to a seat.
 *
 * The runner sits beside a project, on the machine where the agent's
 * command runs. It sits in the project's agent seat and speaks only
 * `/work-items/v1`: it asks who it is, takes the ready tickets handed to
 * that seat one at a time, and runs the command the person gave it for
 * each. It moves nothing. The agent the command starts runs droost, and
 * the run's events move the ticket.
 *
 * A ticket that is still ready after its command ended started no run. The
 * runner lets go of it, with why, so it is in the queue with nobody holding
 * it and no runner starts it again until a person hands it over again: a
 * command that fails is not run in a loop.
 */
final class Runner {

  /**
   * The tickets this runner has started.
   *
   * @var array<string, true>
   */
  private array $started = [];

  /**
   * Makes a runner.
   *
   * @param \Closure(string, string, array<string, mixed>|null): array{status: int, body: array<string, mixed>} $http
   *   Sends a request under `/work-items/v1` (method, path, JSON body) and
   *   answers the status and the decoded body.
   * @param \Closure(string, array<string, string>): int $exec
   *   Runs a shell command with extra environment variables and answers
   *   its exit code.
   * @param \Closure(string): void $log
   *   Writes a line for the person.
   */
  public function __construct(
    private readonly \Closure $http,
    private readonly \Closure $exec,
    private readonly \Closure $log,
  ) {}

  /**
   * Looks once: starts at most one ticket.
   *
   * @param string $command
   *   The command to run for a ticket. `{ticket}` in it is the ticket's
   *   id, quoted for the shell; COCKPIT_TICKET and COCKPIT_TICKET_TITLE
   *   are in its environment.
   *
   * @return string|null
   *   The ticket it started, or NULL when none was waiting.
   */
  public function tick(string $command): ?string {
    $me = $this->seat();
    $list = ($this->http)('GET', '/items?status=ready', NULL);
    if ($list['status'] !== 200) {
      throw new \RuntimeException(sprintf('the cockpit answered %d to the list of ready tickets.', $list['status']));
    }
    foreach (is_array($list['body']['items'] ?? NULL) ? $list['body']['items'] : [] as $item) {
      if (!is_array($item) || ($item['assignee'] ?? NULL) !== $me) {
        continue;
      }
      $id = $item['id'] ?? NULL;
      if (!is_string($id) || isset($this->started[$id])) {
        continue;
      }
      $this->started[$id] = TRUE;
      $title = is_string($item['title'] ?? NULL) ? $item['title'] : '';
      ($this->log)(sprintf('%s: starting "%s".', $id, $title));
      $this->comment($id, 'The runner started an agent for this ticket.');
      $exit = ($this->exec)(str_replace('{ticket}', escapeshellarg($id), $command), [
        'COCKPIT_TICKET' => $id,
        'COCKPIT_TICKET_TITLE' => $title,
      ]);
      $after = ($this->http)('GET', '/items/' . rawurlencode($id), NULL);
      $status = is_array($after['body']['item'] ?? NULL) && is_string($after['body']['item']['status'] ?? NULL) ? $after['body']['item']['status'] : 'unknown';
      ($this->log)(sprintf('%s: the command ended with %d; the ticket is %s.', $id, $exit, $status));
      if ($status === 'ready') {
        // No run started. The ticket goes back to the queue with nobody
        // holding it, so no runner starts it again until a person hands it
        // over again.
        ($this->http)('POST', '/items/' . rawurlencode($id) . '/release', [
          'reason' => sprintf('the agent\'s command ended with %d and no run started', $exit),
        ]);
      }
      return $id;
    }
    return NULL;
  }

  /**
   * The name of the seat the runner's token belongs to.
   */
  public function seat(): string {
    $answer = ($this->http)('GET', '/seat', NULL);
    $name = is_array($answer['body']['seat'] ?? NULL) ? ($answer['body']['seat']['name'] ?? NULL) : NULL;
    if ($answer['status'] !== 200 || !is_string($name)) {
      throw new \RuntimeException(sprintf('the cockpit answered %d when asked whose token this is.', $answer['status']));
    }
    return $name;
  }

  /**
   * Writes a line on a ticket.
   */
  private function comment(string $id, string $text): void {
    ($this->http)('POST', '/items/' . rawurlencode($id) . '/comments', ['text' => $text]);
  }

}
