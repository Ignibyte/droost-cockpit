<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Domain\Seat;
use Droost\Cockpit\Runner\Runner;

/**
 * The runner: an agent started for each ticket handed to a seat, once.
 */
final class RunnerTest extends CockpitTestCase {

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
   * A runner in a seat, over the kernel, whose command is a function.
   *
   * @param string $token
   *   The seat's token.
   * @param \Closure(string): int $agent
   *   What the "agent" does with a ticket id; answers the exit code.
   */
  private function runner(string $token, \Closure $agent): Runner {
    $http = function (string $method, string $path, ?array $body) use ($token): array {
      $response = $this->request($method, '/work-items/v1' . $path, $token, $body);
      return ['status' => $response->status, 'body' => self::body($response)];
    };
    $exec = function (string $command, array $env) use ($agent): int {
      $ticket = $env['COCKPIT_TICKET'] ?? NULL;
      self::assertIsString($ticket);
      $this->ran[] = ['command' => $command, 'ticket' => $ticket];
      return $agent($ticket);
    };
    return new Runner($http, $exec, function (string $line): void {
      $this->said[] = $line;
    });
  }

  /**
   * A ready ticket handed to the seat is started, and its run moves it.
   */
  public function testTicketHandedToSeatIsStarted(): void {
    $project = $this->project();
    $desk = $this->manager();
    $token = $this->token('agent', Seat::AGENT, $project);
    $agent = $this->cockpit->seats->byName('agent');
    self::assertNotNull($agent);
    foreach (['Mine', 'Not handed over', 'Still in backlog'] as $title) {
      $this->cockpit->tickets->create($project, $title, 'feature');
    }
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $this->cockpit->tickets->move($project, 'TICKET-2', 'ready', $desk);
    $this->cockpit->tickets->assign($project, 'TICKET-1', $agent, $desk);
    $this->cockpit->tickets->assign($project, 'TICKET-3', $agent, $desk);
    $runner = $this->runner($token, function (string $ticket) use ($project, $agent): int {
      $this->cockpit->runs->ingest($project, $agent, [self::event(1, 'run.started', [], 'run-1', $ticket)]);
      return 0;
    });

    $first = $runner->tick('agent --ticket={ticket}');
    $second = $runner->tick('agent --ticket={ticket}');

    self::assertSame('TICKET-1', $first);
    self::assertNull($second, 'TICKET-2 is nobody\'s and TICKET-3 is not ready');
    self::assertSame([['command' => "agent --ticket='TICKET-1'", 'ticket' => 'TICKET-1']], $this->ran);
    self::assertSame('in_progress', $this->cockpit->tickets->get($project, 'TICKET-1')['status']);
    self::assertStringContainsString('the ticket is in_progress', $this->said[1]);
    $history = array_column($this->cockpit->tickets->history($project, 'TICKET-1'), 'text', 'kind');
    self::assertSame('The runner started an agent for this ticket.', $history['comment']);
  }

  /**
   * A command that starts no run is not run again for the same ticket.
   */
  public function testFailedCommandIsNotRunAgain(): void {
    $project = $this->project();
    $desk = $this->manager();
    $token = $this->token('agent', Seat::AGENT, $project);
    $agent = $this->cockpit->seats->byName('agent');
    self::assertNotNull($agent);
    $this->cockpit->tickets->create($project, 'Mine', 'feature');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $this->cockpit->tickets->assign($project, 'TICKET-1', $agent, $desk);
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

}
