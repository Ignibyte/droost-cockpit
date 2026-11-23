<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\TicketDiff;
use Droost\Cockpit\Runner\Runner;
use Symfony\Component\Process\Process;

/**
 * The runner: an agent started for each ticket handed to a seat, once.
 */
final class RunnerTest extends CockpitTestCase {

  use Checkout;

  /**
   * The commands the runner ran, with the ticket each was for.
   *
   * @var list<array{command: string, ticket: string}>
   */
  private array $ran = [];

  /**
   * What the runner said.
   *
   * @var list<string>
   */
  private array $said = [];

  /**
   * What the runner said had gone wrong.
   *
   * @var list<string>
   */
  private array $warned = [];

  /**
   * What each command the runner ran had in its environment.
   *
   * @var list<array<string, string>>
   */
  private array $envs = [];

  /**
   * A runner in a seat, over the kernel, whose command is a function.
   *
   * @param string $token
   *   The seat's token.
   * @param \Closure(string, string, array<string, string>): int $agent
   *   What a command does: it is given the ticket's id, the command line
   *   and the environment, and answers the exit code.
   * @param array<string, string|null>|null $git
   *   What git answers, by its arguments joined with spaces; NULL for a
   *   runner with no git.
   */
  private function runner(string $token, \Closure $agent, ?array $git = NULL): Runner {
    $http = function (string $method, string $path, ?array $body) use ($token): array {
      $response = $this->request($method, '/work-items/v1' . $path, $token, $body);
      return ['status' => $response->status, 'body' => self::body($response)];
    };
    $exec = function (string $command, array $env) use ($agent): int {
      $ticket = $env['COCKPIT_TICKET'] ?? NULL;
      self::assertIsString($ticket);
      $this->ran[] = ['command' => $command, 'ticket' => $ticket];
      $strings = [];
      foreach ($env as $name => $value) {
        self::assertIsString($value);
        $strings[(string) $name] = $value;
      }
      $this->envs[] = $strings;
      return $agent($ticket, $command, $strings);
    };
    $log = function (string $line): void {
      $this->said[] = $line;
    };
    $warn = function (string $line): void {
      $this->warned[] = $line;
    };
    $answers = $git === NULL ? NULL : static function (array $arguments) use ($git): ?string {
      return $git[implode(' ', array_filter($arguments, is_string(...)))] ?? NULL;
    };
    return new Runner($http, $exec, $log, $answers, $warn);
  }

  /**
   * The command lines the runner has run so far, in order.
   *
   * @return list<string>
   *   The lines.
   *
   * @phpstan-impure
   */
  private function commands(): array {
    return array_column($this->ran, 'command');
  }

  /**
   * A project whose run asked a question that has been answered.
   *
   * The run is TICKET-1's, and the agent seat's.
   *
   * @param string $answer
   *   The answer.
   * @param bool $byPerson
   *   Whether a person signed in gave it; otherwise the seat `desk` did.
   *
   * @return array{project: int, token: string}
   *   The project and the agent seat's token.
   */
  private function answered(string $answer, bool $byPerson = TRUE): array {
    $project = $this->project();
    $desk = $this->manager();
    $token = $this->token('agent', Seat::AGENT, $project);
    $this->cockpit->tickets->create($project, 'Mine', 'feature', 'Say in the footer who built the site.');
    $this->cockpit->runs->ingest($project, $this->seat('agent'), [
      self::event(1, 'run.started'),
      self::event(2, 'question.asked', ['question_id' => 'q-1', 'question' => ['question' => 'Carry on or stop?']]),
    ]);
    $question = self::whole($this->cockpit->runs->questions($project)[0]['id']);
    $this->cockpit->runs->answer($question, $answer, $byPerson ? $this->person() : $desk);
    return ['project' => $project, 'token' => $token];
  }

  /**
   * A project with one ready ticket handed to its agent seat.
   *
   * @return array{project: int, token: string}
   *   The project and the agent seat's token.
   */
  private function handedOver(): array {
    $project = $this->project();
    $desk = $this->manager();
    $token = $this->token('agent', Seat::AGENT, $project);
    $this->cockpit->tickets->create($project, 'Mine', 'feature', 'Say in the footer who built the site.');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $this->cockpit->tickets->assign($project, 'TICKET-1', $this->seat('agent'), $desk);
    return ['project' => $project, 'token' => $token];
  }

  /**
   * A seat as the database has it now.
   *
   * The kernel lets go of every entity between two requests, so a seat
   * read before the runner spoke is not the one to look at after.
   */
  private function seat(string $name): Seat {
    $seat = $this->cockpit->seats->byName($name);
    self::assertNotNull($seat);
    return $seat;
  }

  /**
   * The diff the cockpit has for a ticket, or NULL.
   */
  private function diff(int $project, string $ticket): ?TicketDiff {
    return $this->cockpit->tickets->diff($this->cockpit->tickets->entity($project, $ticket));
  }

  /**
   * A ready ticket handed to the seat is started, and its run moves it.
   */
  public function testTicketHandedToSeatIsStarted(): void {
    ['project' => $project, 'token' => $token] = $this->handedOver();
    foreach (['Not handed over', 'Still in backlog'] as $title) {
      $this->cockpit->tickets->create($project, $title, 'feature');
    }
    $this->cockpit->tickets->move($project, 'TICKET-2', 'ready', $this->seat('desk'));
    $this->cockpit->tickets->assign($project, 'TICKET-3', $this->seat('agent'), $this->seat('desk'));
    $runner = $this->runner($token, function (string $ticket) use ($project): int {
      $this->cockpit->runs->ingest($project, $this->seat('agent'), [self::event(1, 'run.started', [], 'run-1', $ticket)]);
      return 0;
    });

    $first = $runner->tick('agent --ticket={ticket}');
    $second = $runner->tick('agent --ticket={ticket}');

    self::assertSame('TICKET-1', $first);
    self::assertNull($second, 'the seat is at work on TICKET-1, TICKET-2 says nothing of what is wanted and TICKET-3 is not ready');
    self::assertSame([['command' => "agent --ticket='TICKET-1'", 'ticket' => 'TICKET-1']], $this->ran);
    self::assertSame('in_progress', $this->cockpit->tickets->get($project, 'TICKET-1')['status']);
    self::assertStringContainsString('the ticket is in_progress', $this->said[1]);
    $history = array_column($this->cockpit->tickets->history($project, 'TICKET-1'), 'text', 'kind');
    self::assertSame('The runner started an agent for this ticket.', $history['comment']);
    self::assertNull($this->diff($project, 'TICKET-1'), 'a runner with no git sends no diff');
  }

  /**
   * A command that starts no run is not run again for the same ticket.
   */
  public function testFailedCommandIsNotRunAgain(): void {
    ['project' => $project, 'token' => $token] = $this->handedOver();
    $runner = $this->runner($token, static fn (string $ticket): int => 3);

    self::assertSame('TICKET-1', $runner->tick('agent {ticket}'));
    self::assertNull($runner->tick('agent {ticket}'));
    $another = $this->runner($token, static fn (string $ticket): int => 3);
    self::assertNull($another->tick('agent {ticket}'), 'a runner started later does not start it either');

    self::assertCount(1, $this->ran);
    $ticket = $this->cockpit->tickets->get($project, 'TICKET-1');
    self::assertSame(['ready', NULL], [$ticket['status'], $ticket['assignee']]);
    $history = $this->cockpit->tickets->history($project, 'TICKET-1');
    self::assertSame('released', self::dig(end($history), 'kind'));
    self::assertSame('the agent\'s command ended with 3 and no run started', self::dig(end($history), 'text'));
  }

  /**
   * A token that is no seat's stops the runner with the cockpit's status.
   */
  public function testUnknownTokenStopsRunner(): void {
    $this->project();
    $runner = $this->runner(str_repeat('0', 64), static fn (string $ticket): int => 0);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('answered 401');
    $runner->tick('agent {ticket}');
  }

  /**
   * Each look says what the seat is doing: working on a ticket, or idle.
   */
  public function testEachLookIsHeartbeat(): void {
    $project = $this->project();
    $this->manager();
    $token = $this->token('agent', Seat::AGENT, $project);
    $during = [];
    $runner = $this->runner($token, function (string $ticket) use (&$during): int {
      $during = [$this->seat('agent')->state, $this->seat('agent')->stateNote];
      return 0;
    });

    self::assertNull($runner->tick('agent {ticket}'));
    $waiting = $this->seat('agent');
    self::assertSame(['idle', ''], [$waiting->state, $waiting->stateNote], 'a look that finds nothing says the seat is idle');
    self::assertSame(['host' => gethostname(), 'runner' => Cockpit::VERSION], $waiting->about);

    $this->cockpit->tickets->create($project, 'Mine', 'feature', 'Say in the footer who built the site.');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $this->seat('desk'));
    $this->cockpit->tickets->assign($project, 'TICKET-1', $waiting, $this->seat('desk'));
    self::assertSame('TICKET-1', $runner->tick('agent {ticket}'));

    self::assertSame(['working', 'TICKET-1'], $during, 'while the command runs the seat is working on the ticket');
    self::assertSame(['idle', ''], [$this->seat('agent')->state, $this->seat('agent')->stateNote], 'and idle once it has ended');
  }

  /**
   * When a ticket's command has ended, the checkout's change is sent.
   */
  public function testChangeIsSentWhenCommandEnds(): void {
    ['project' => $project, 'token' => $token] = $this->handedOver();
    $change = "diff --git a/notes.txt b/notes.txt\n--- a/notes.txt\n+++ b/notes.txt\n@@ -1,2 +1,2 @@\n one\n-two\n+2\n";
    $runner = $this->runner($token, static fn (string $ticket): int => 0, [
      'diff --no-color HEAD' => $change,
      'rev-parse --short HEAD' => "abc1234\n",
    ]);

    $runner->tick('agent {ticket}');

    $diff = $this->diff($project, 'TICKET-1');
    self::assertNotNull($diff);
    self::assertSame([$change, 'HEAD', 'abc1234', 'agent'], [$diff->body, $diff->base, $diff->head, $diff->sentBy]);
    self::assertSame([1, 1, 1, FALSE], [$diff->files, $diff->additions, $diff->deletions, $diff->truncated]);
    self::assertCount(2, $this->said, 'a diff that was kept is not remarked on');
  }

  /**
   * Where git has nothing to say, no diff is sent and nothing is said.
   */
  public function testNoChangeSendsNoDiff(): void {
    ['project' => $project, 'token' => $token] = $this->handedOver();
    $noCheckout = $this->runner($token, static fn (string $ticket): int => 0, []);
    $noCheckout->tick('agent {ticket}');
    self::assertNull($this->diff($project, 'TICKET-1'), 'git failed: the directory is no checkout');

    $this->cockpit->tickets->assign($project, 'TICKET-1', $this->seat('agent'), $this->seat('desk'));
    $clean = $this->runner($token, static fn (string $ticket): int => 0, [
      'diff --no-color HEAD' => "\n",
      'rev-parse --short HEAD' => 'abc1234',
    ]);
    $clean->tick('agent {ticket}');

    self::assertCount(2, $this->ran);
    self::assertNull($this->diff($project, 'TICKET-1'), 'the tree is as its last commit left it');
    self::assertSame([], array_values(array_filter($this->said, static fn (string $line): bool => str_contains($line, 'diff'))));
  }

  /**
   * A very long diff is cut, and the cockpit knows it was.
   */
  public function testLongDiffIsCut(): void {
    ['project' => $project, 'token' => $token] = $this->handedOver();
    $head = "diff --git a/big.txt b/big.txt\n--- a/big.txt\n+++ b/big.txt\n@@ -0,0 +1,300000 @@\n";
    $runner = $this->runner($token, static fn (string $ticket): int => 0, [
      'diff --no-color HEAD' => $head . str_repeat("+line\n", 300000),
      'rev-parse --short HEAD' => 'abc1234',
    ]);

    $runner->tick('agent {ticket}');

    $diff = $this->diff($project, 'TICKET-1');
    self::assertNotNull($diff, implode("\n", $this->said));
    self::assertSame(Runner::DIFF_BYTES, strlen($diff->body));
    self::assertTrue($diff->truncated);
  }

  /**
   * A person's answer goes to the project, once, and the agent goes on.
   */
  public function testPersonsAnswerIsHandedOn(): void {
    ['project' => $project, 'token' => $token] = $this->answered('Carry on');
    $runner = $this->runner($token, static fn (string $ticket): int => 0);

    $first = $runner->answers('answer {answer} --run={run} --ticket={ticket}', 'agent {ticket}');
    $second = $runner->answers('answer {answer} --run={run} --ticket={ticket}', 'agent {ticket}');

    self::assertSame([1, 0], [$first, $second]);
    self::assertSame([
      ['command' => "answer 'Carry on' --run='run-8c2d4e6f1a3b' --ticket='TICKET-1'", 'ticket' => 'TICKET-1'],
      ['command' => "agent 'TICKET-1'", 'ticket' => 'TICKET-1'],
    ], $this->ran, 'the answer command, then the ticket\'s own, and neither a second time');
    self::assertSame([
      'COCKPIT_ANSWER' => 'Carry on',
      'COCKPIT_TICKET' => 'TICKET-1',
      'COCKPIT_RUN' => 'run-8c2d4e6f1a3b',
      'COCKPIT_QUESTION' => 'Carry on or stop?',
    ], $this->envs[0]);
    self::assertSame([], $this->cockpit->runs->pendingAnswers($project), 'the cockpit knows the project has it');
    self::assertTrue($this->cockpit->runs->questions($project, 'answered')[0]['delivered']);
    $comments = array_column($this->cockpit->tickets->history($project, 'TICKET-1'), 'text');
    self::assertContains('The runner handed on an answer and started the agent again.', $comments);
    self::assertSame([], $this->warned);
    self::assertSame('idle', $this->seat('agent')->state);
  }

  /**
   * An answer a seat gave is not taken unless the runner is told to.
   */
  public function testSeatsAnswerIsLeftAlone(): void {
    ['project' => $project, 'token' => $token] = $this->answered('Carry on', FALSE);
    $runner = $this->runner($token, static fn (string $ticket): int => 0);

    self::assertSame(0, $runner->answers('answer {answer}', 'agent {ticket}'));
    self::assertSame([], $this->commands());
    self::assertCount(1, $this->cockpit->runs->pendingAnswers($project), 'it waits for whoever does take it');

    self::assertSame(1, $runner->answers('answer {answer}', 'agent {ticket}', TRUE));
    self::assertSame(["answer 'Carry on'", "agent 'TICKET-1'"], $this->commands());
    self::assertSame([], $this->cockpit->runs->pendingAnswers($project));
  }

  /**
   * An answer whose command fails stays waiting, and is complained of once.
   */
  public function testFailingAnswerCommandLeavesAnswerWaiting(): void {
    ['project' => $project, 'token' => $token] = $this->answered('Carry on');
    $exit = 2;
    $runner = $this->runner($token, static function (string $ticket, string $command) use (&$exit): int {
      return str_starts_with($command, 'answer ') ? $exit : 0;
    });

    self::assertSame(0, $runner->answers('answer {answer}', 'agent {ticket}'));
    self::assertSame(0, $runner->answers('answer {answer}', 'agent {ticket}'));

    self::assertSame(["answer 'Carry on'", "answer 'Carry on'"], $this->commands(), 'the agent is not started');
    self::assertCount(1, $this->cockpit->runs->pendingAnswers($project), 'the answer is still the project\'s to take');
    self::assertCount(1, $this->warned, 'two looks, one complaint');
    self::assertStringContainsString('the answer command ended with 2', $this->warned[0]);

    $exit = 0;
    self::assertSame(1, $runner->answers('answer {answer}', 'agent {ticket}'), 'it is tried again at the next look');
    self::assertSame([], $this->cockpit->runs->pendingAnswers($project));
    self::assertSame("agent 'TICKET-1'", $this->commands()[3] ?? NULL);
  }

  /**
   * Whatever a person wrote reaches the command as one argument, unchanged.
   *
   * The command is run by a real shell here, as the runner's script runs
   * it.
   */
  public function testAnswerIsOneArgumentWhateverItHolds(): void {
    $words = "It's \"fine\"; $(touch broke-out) `touch broke-out` && touch broke-out #\n"
      . "{ticket} {run} \\ caf\u{e9} | tee broke-out > broke-out\n'; touch broke-out; '\nthe last line";
    ['token' => $token] = $this->answered($words);
    $dir = $this->folder();
    $runner = $this->runner($token, static function (string $ticket, string $command, array $env) use ($dir): int {
      $nowhere = ['file', '/dev/null', 'w'];
      $process = proc_open($command, [1 => $nowhere, 2 => $nowhere], $pipes, $dir, $env + getenv());
      return is_resource($process) ? proc_close($process) : 127;
    });
    $show = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/fixtures/arguments.php') . ' seen.json';

    $handed = $runner->answers($show . ' {answer} {ticket} {run}', 'true {ticket}');

    self::assertSame(1, $handed, implode("\n", $this->warned));
    $seen = json_decode((string) file_get_contents($dir . '/seen.json'), TRUE);
    self::assertSame([$words, 'TICKET-1', 'run-8c2d4e6f1a3b'], self::dig($seen, 'arguments'), 'three arguments, the first the answer');
    self::assertSame($words, self::dig($seen, 'answer'), 'and the same words in COCKPIT_ANSWER');
    self::assertSame(['seen.json'], array_values(array_diff((array) scandir($dir), ['.', '..'])), 'nothing in the answer was run');
  }

  /**
   * The runner's script runs where there is PHP and no Composer.
   *
   * It is started beside a cockpit that answers as one with a ticket
   * waiting, in a checkout the ticket's command changes.
   */
  public function testScriptRunsWithPhpAlone(): void {
    $install = $this->folder();
    mkdir($install . '/bin');
    copy(dirname(__DIR__) . '/bin/cockpit-runner', $install . '/bin/cockpit-runner');
    symlink(dirname(__DIR__) . '/src', $install . '/src');
    $checkout = $this->checkout();
    $log = $this->folder() . '/requests.log';
    $port = self::freePort();
    $token = str_repeat('a', 64);
    $cockpit = new Process([PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/fixtures/fake-cockpit.php'], NULL, ['COCKPIT_FAKE_LOG' => $log]);
    $cockpit->start();

    try {
      self::assertTrue(self::listening($port), 'the stand-in cockpit is up: ' . $cockpit->getErrorOutput());
      $runner = new Process([
        PHP_BINARY,
        $install . '/bin/cockpit-runner',
        '--once',
        '--command=echo {ticket} >> notes.txt',
        '--answer-command=printf "%s" {answer} > ../answer.txt',
        '--dir=' . $checkout,
        '--url=http://127.0.0.1:' . $port,
      ], $install, ['DROOST_COCKPIT_TOKEN' => $token, 'DROOST_COCKPIT_URL' => FALSE]);
      $runner->run();
    }
    finally {
      $cockpit->stop(0);
    }

    self::assertSame(0, $runner->getExitCode(), $runner->getErrorOutput() . $runner->getOutput());
    self::assertStringContainsString('In the seat agent at http://127.0.0.1:' . $port, $runner->getOutput());
    self::assertSame("one\ntwo\nTICKET-1\n", file_get_contents($checkout . '/notes.txt'), 'the command ran in the checkout');
    $answer = "The main one; $(touch broke-out) `touch broke-out`\nit's \"fine\"";
    self::assertSame($answer, file_get_contents(dirname($checkout) . '/answer.txt'), 'the person\'s answer, as written');
    self::assertFileDoesNotExist($checkout . '/broke-out');
    $requests = [];
    foreach (explode("\n", trim((string) file_get_contents($log))) as $line) {
      $request = json_decode($line, TRUE);
      self::assertIsArray($request);
      self::assertSame('Bearer ' . $token, $request['authorization'], 'every request carries the seat\'s token');
      $requests[] = $request;
    }
    $told = array_values(array_filter(array_column($requests, 'uri'), static fn (mixed $uri): bool => is_string($uri) && str_contains($uri, '/delivered')));
    self::assertSame(['/work-items/v1/answers/5/delivered'], $told, 'only the answer a person gave is taken');
    $beats = array_values(array_filter($requests, static fn (array $r): bool => $r['uri'] === '/work-items/v1/heartbeat'));
    self::assertSame(['working', 'idle'], [self::dig($beats, 0, 'body', 'state'), self::dig($beats, 1, 'body', 'state')]);
    self::assertSame('TICKET-1', self::dig($beats, 0, 'body', 'note'));
    self::assertSame(Cockpit::VERSION, self::dig($beats, 0, 'body', 'about', 'runner'));
    $sent = array_values(array_filter($requests, static fn (array $r): bool => $r['method'] === 'PUT'));
    self::assertSame('/work-items/v1/items/TICKET-1/diff', self::dig($sent, 0, 'uri'));
    $diff = self::dig($sent, 0, 'body', 'diff');
    self::assertIsString($diff);
    self::assertStringContainsString("+TICKET-1\n", $diff);
    self::assertSame('HEAD', self::dig($sent, 0, 'body', 'base'));
    self::assertSame(self::git($checkout, 'rev-parse', '--short', 'HEAD'), self::dig($sent, 0, 'body', 'head'));
  }

  /**
   * A port nothing is listening on.
   */
  private static function freePort(): int {
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    self::assertIsResource($socket);
    $name = (string) stream_socket_get_name($socket, FALSE);
    fclose($socket);
    return (int) substr($name, (int) strrpos($name, ':') + 1);
  }

  /**
   * Waits until something answers on a port; FALSE when nothing does.
   */
  private static function listening(int $port): bool {
    $until = microtime(TRUE) + 10;
    while (microtime(TRUE) < $until) {
      $socket = @fsockopen('127.0.0.1', $port, $code, $message, 1);
      if (is_resource($socket)) {
        fclose($socket);
        return TRUE;
      }
      usleep(50000);
    }
    return FALSE;
  }

}
