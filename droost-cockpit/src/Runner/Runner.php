<?php

declare(strict_types=1);

namespace Droost\Cockpit\Runner;

use Droost\Cockpit\Cockpit;

/**
 * Starts an agent for each ticket handed to a seat.
 *
 * The runner sits beside a project, on the machine where the agent's
 * command runs. It sits in the project's agent seat and speaks only
 * `/work-items/v1`: it asks who it is, asks the cockpit's queue for the
 * ticket to start, one at a time, and runs the command the person gave it
 * for each. It moves nothing. The agent the command starts runs droost, and
 * the run's events move the ticket.
 *
 * A ticket that is still ready after its command ended started no run. The
 * runner lets go of it, with why, and the queue then keeps it back until a
 * person has looked: a command that fails is not run in a loop.
 *
 * Two things it tells the cockpit as it goes. Each look, it says what the
 * seat is doing: idle, or working on a ticket. And when a ticket's command
 * has ended, it sends the change the command left in the project's
 * checkout, for a person to read beside the ticket.
 *
 * A run that asked a person something waits for the answer. When the
 * runner is given a command for answers, it hands each answer a person
 * gave in the cockpit to that command, tells the cockpit the project has
 * it, and runs the ticket's command again so the agent goes on.
 *
 * It runs on a person's own machine, where there may be PHP and nothing
 * else: it uses no class that Composer would have to find.
 */
final class Runner {

  /**
   * The most bytes of a diff the cockpit keeps: 1 MiB.
   */
  public const DIFF_BYTES = 1048576;

  /**
   * Why the queue last gave no ticket, so it is said once and not over.
   */
  private string $lastWhy = '';

  /**
   * The answers this runner has handed to the answer command, by id.
   *
   * An answer is handed over once, even when the cockpit did not take the
   * word that it was.
   *
   * @var array<int, true>
   */
  private array $passed = [];

  /**
   * The answers this runner has complained about, by id.
   *
   * @var array<int, true>
   */
  private array $complained = [];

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
   * @param \Closure(list<string>): (string|null)|null $git
   *   Runs git with these arguments where the command runs and answers
   *   what it printed, or NULL when it failed (no git, or no checkout).
   *   Without it no diff is sent.
   * @param (\Closure(string): void)|null $warn
   *   Writes a line about something that went wrong; $log when left out.
   */
  public function __construct(
    private readonly \Closure $http,
    private readonly \Closure $exec,
    private readonly \Closure $log,
    private readonly ?\Closure $git = NULL,
    private readonly ?\Closure $warn = NULL,
  ) {}

  /**
   * Hands the answers people gave in the cockpit to the project.
   *
   * Call it before tick(). Each waiting answer is given to the answer
   * command once. When that ends with 0 the cockpit is told the project
   * has the answer, and the command of the answer's ticket is run again,
   * once for a ticket however many of its answers came. An answer whose
   * command fails stays waiting, and is tried again at the next look.
   *
   * @param string $answerCommand
   *   The command that takes an answer. `{answer}`, `{ticket}` and `{run}`
   *   in it are each one argument, quoted for the shell: an answer is a
   *   person's own words, and whatever they hold is never the shell's to
   *   read. COCKPIT_ANSWER, COCKPIT_TICKET, COCKPIT_RUN and
   *   COCKPIT_QUESTION are in its environment.
   * @param string $command
   *   The command to run for a ticket, as tick() takes it.
   * @param bool $any
   *   Whether an answer a program in a manager's seat gave is taken too.
   *   By default only a person's is.
   *
   * @return int
   *   How many answers were handed over.
   */
  public function answers(string $answerCommand, string $command, bool $any = FALSE): int {
    $list = ($this->http)('GET', '/answers', NULL);
    if ($list['status'] !== 200) {
      throw new \RuntimeException(sprintf('the cockpit answered %d to the answers waiting.', $list['status']));
    }
    $handed = 0;
    $tickets = [];
    foreach (is_array($list['body']['answers'] ?? NULL) ? $list['body']['answers'] : [] as $answer) {
      $id = is_array($answer) ? ($answer['id'] ?? NULL) : NULL;
      if (!is_array($answer) || !is_int($id) || (!$any && ($answer['by_person'] ?? NULL) !== TRUE)) {
        continue;
      }
      $ticket = self::text($answer, 'ticket');
      if (!isset($this->passed[$id])) {
        $text = self::text($answer, 'answer');
        $run = self::text($answer, 'run_id');
        // One pass over the command: a placeholder's name inside an answer
        // stays the answer's own text.
        $exit = ($this->exec)(strtr($answerCommand, [
          '{answer}' => self::quote($text),
          '{ticket}' => self::quote($ticket),
          '{run}' => self::quote($run),
        ]), [
          'COCKPIT_ANSWER' => $text,
          'COCKPIT_TICKET' => $ticket,
          'COCKPIT_RUN' => $run,
          'COCKPIT_QUESTION' => self::text($answer, 'question'),
        ]);
        if ($exit !== 0) {
          $this->complain($id, sprintf('answer %d: the answer command ended with %d; the answer stays waiting.', $id, $exit));
          continue;
        }
        $this->passed[$id] = TRUE;
        unset($this->complained[$id]);
        $handed++;
        ($this->log)(sprintf('answer %d: handed to the project%s.', $id, $ticket === '' ? '' : ' for ' . $ticket));
        if ($ticket !== '') {
          $tickets[$ticket] = TRUE;
        }
      }
      $told = ($this->http)('POST', '/answers/' . $id . '/delivered', NULL);
      if ($told['status'] !== 200) {
        $this->complain($id, sprintf('answer %d: the project has it, but the cockpit answered %d when told so.', $id, $told['status']));
      }
    }
    foreach (array_keys($tickets) as $ticket) {
      $item = ($this->http)('GET', '/items/' . rawurlencode($ticket), NULL);
      $title = is_array($item['body']['item'] ?? NULL) ? self::text($item['body']['item'], 'title') : '';
      ($this->log)(sprintf('%s: its answer is in; starting "%s" again.', $ticket, $title));
      $exit = $this->run($ticket, $title, $command, 'The runner handed on an answer and started the agent again.');
      ($this->log)(sprintf('%s: the command ended with %d.', $ticket, $exit));
    }
    if ($tickets !== []) {
      $this->heartbeat('idle');
    }
    return $handed;
  }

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
    // The queue decides: its order, the project's limits, and whether a
    // ticket may start. It answers one ticket, held by this seat, or none
    // and why.
    $next = ($this->http)('POST', '/queue/next', []);
    if ($next['status'] !== 200) {
      throw new \RuntimeException(sprintf('the cockpit answered %d when asked for the next ticket.', $next['status']));
    }
    $why = is_string($next['body']['why'] ?? NULL) ? $next['body']['why'] : '';
    if (!is_array($next['body']['ticket'] ?? NULL) && $why !== '' && $why !== $this->lastWhy) {
      ($this->log)('No ticket to start: ' . $why);
    }
    $this->lastWhy = $why;
    foreach (is_array($next['body']['ticket'] ?? NULL) ? [$next['body']['ticket']] : [] as $item) {
      $id = $item['id'] ?? NULL;
      if (!is_string($id)) {
        continue;
      }
      $title = self::text($item, 'title');
      ($this->log)(sprintf('%s: starting "%s".', $id, $title));
      $exit = $this->run($id, $title, $command, 'The runner started an agent for this ticket.');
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
      $this->heartbeat('idle');
      return $id;
    }
    $this->heartbeat('idle');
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
   * Runs the command for a ticket, and sends the change it left.
   *
   * @param string $id
   *   The ticket.
   * @param string $title
   *   Its title.
   * @param string $command
   *   The command, with `{ticket}` for the ticket's id.
   * @param string $comment
   *   The line written on the ticket as the command starts.
   *
   * @return int
   *   The command's exit code.
   */
  private function run(string $id, string $title, string $command, string $comment): int {
    $this->heartbeat('working', $id);
    $this->comment($id, $comment);
    $exit = ($this->exec)(str_replace('{ticket}', self::quote($id), $command), [
      'COCKPIT_TICKET' => $id,
      'COCKPIT_TICKET_TITLE' => $title,
    ]);
    $this->sendDiff($id);
    return $exit;
  }

  /**
   * Says what went wrong with an answer, once for each answer.
   *
   * The answer is tried again at every look; the line is not said again.
   */
  private function complain(int $id, string $line): void {
    if (!isset($this->complained[$id])) {
      $this->complained[$id] = TRUE;
      ($this->warn ?? $this->log)($line);
    }
  }

  /**
   * A string as one argument of a shell command, whatever it holds.
   *
   * Between single quotes a POSIX shell reads nothing: no `$(…)`, no
   * backtick, no newline ends the argument. PHP's escapeshellarg() does
   * the same and then drops every character the process's locale cannot
   * read, which under the C locale is every letter outside ASCII, so it is
   * used only where the shell is not a POSIX one.
   */
  private static function quote(string $text): string {
    // An argument cannot hold a NUL byte, and nor can the environment.
    $text = str_replace("\0", '', $text);
    return PHP_OS_FAMILY === 'Windows' ? escapeshellarg($text) : "'" . str_replace("'", "'\\''", $text) . "'";
  }

  /**
   * A string out of an answer or a ticket as the cockpit sent it, or ''.
   *
   * @param array<array-key, mixed> $record
   *   What the cockpit sent.
   * @param string $key
   *   The key.
   */
  private static function text(array $record, string $key): string {
    $value = $record[$key] ?? NULL;
    return is_string($value) ? str_replace("\0", '', $value) : '';
  }

  /**
   * Tells the cockpit what the seat is doing: its heartbeat.
   *
   * A heartbeat the cockpit does not take stops nothing.
   *
   * @param string $state
   *   Either idle or working.
   * @param string $ticket
   *   The ticket being worked, when there is one.
   */
  private function heartbeat(string $state, string $ticket = ''): void {
    ($this->http)('POST', '/heartbeat', [
      'state' => $state,
      'note' => $ticket,
      'about' => ['host' => (string) gethostname(), 'runner' => Cockpit::VERSION],
    ]);
  }

  /**
   * Sends the change a ticket's command left in the checkout.
   *
   * What `git diff HEAD` says: the working tree against its last commit.
   * Where there is no checkout, or nothing changed, nothing is sent and
   * nothing is said.
   */
  private function sendDiff(string $id): void {
    if ($this->git === NULL) {
      return;
    }
    $diff = ($this->git)(['diff', '--no-color', 'HEAD']);
    if ($diff === NULL || trim($diff) === '') {
      return;
    }
    if (strlen($diff) > self::DIFF_BYTES) {
      // One byte more than the cockpit keeps: it cuts the diff to its
      // size itself, and so knows to say that it was cut.
      $diff = substr($diff, 0, self::DIFF_BYTES + 1);
    }
    $head = ($this->git)(['rev-parse', '--short', 'HEAD']);
    $sent = ($this->http)('PUT', '/items/' . rawurlencode($id) . '/diff', [
      'diff' => $diff,
      'base' => 'HEAD',
      'head' => trim((string) $head),
    ]);
    if ($sent['status'] !== 200) {
      ($this->log)(sprintf('%s: the cockpit did not keep the diff (it answered %d).', $id, $sent['status']));
    }
  }

  /**
   * Writes a line on a ticket.
   */
  private function comment(string $id, string $text): void {
    ($this->http)('POST', '/items/' . rawurlencode($id) . '/comments', ['text' => $text]);
  }

}
