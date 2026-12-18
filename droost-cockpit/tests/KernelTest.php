<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Http\ApiListener;

/**
 * The cockpit's HTTP face: health, the MCP endpoint, and nothing else.
 */
final class KernelTest extends CockpitTestCase {

  /**
   * One JSON-RPC request, as a body.
   *
   * @param string $method
   *   The method.
   * @param array<string, mixed> $params
   *   Its parameters.
   *
   * @return array<string, mixed>
   *   The message.
   */
  private static function message(string $method, array $params = []): array {
    return ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params];
  }

  /**
   * Health needs no token and says the schema is current.
   */
  public function testHealthNeedsNoToken(): void {
    $health = $this->request('GET', '/health');

    self::assertSame(200, $health->status);
    self::assertSame(['ok' => TRUE, 'cockpit' => Cockpit::VERSION, 'pending_migrations' => []], self::body($health));
    self::assertSame(404, $this->request('GET', '/work-items/v1/admin')->status);
    self::assertSame(413, $this->request('POST', '/mcp', '', str_repeat('x', ApiListener::MAX_BODY + 1))->status);
  }

  /**
   * The MCP endpoint answers a POST from a known seat with JSON.
   */
  public function testMcpAnswersKnownSeat(): void {
    $project = $this->project();
    $token = $this->token('desk', Seat::MANAGER, NULL);
    $this->cockpit->tickets->create($project, 'One', 'feature');

    $listed = $this->request('POST', '/mcp', $token, self::message('tools/list'));
    $call = self::message('tools/call', ['name' => 'ticket_list', 'arguments' => []]);
    $called = $this->request('POST', '/mcp', $token, $call);
    $notified = $this->request('POST', '/mcp', $token, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);

    self::assertSame([200, 'application/json'], [$listed->status, $listed->headers['Content-Type'] ?? NULL]);
    // The cockpit's 59, and the one the stand-in extension adds.
    self::assertCount(60, (array) self::dig(self::body($listed), 'result', 'tools'));
    self::assertStringContainsString('TICKET-1', (string) json_encode(self::body($called)));
    self::assertSame([202, ''], [$notified->status, $notified->body], 'a notification is accepted and gets no body');
  }

  /**
   * No token, a wrong method, a foreign origin and junk are each refused.
   */
  public function testMcpRefusesTheRest(): void {
    $token = $this->token('desk', Seat::MANAGER, NULL);
    $ping = self::message('ping');

    self::assertSame(401, $this->request('POST', '/mcp', '', $ping)->status);
    // The 401 says where an app learns to sign in a person (TICKET-7).
    self::assertSame('Bearer resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp"', $this->request('POST', '/mcp', 'wrong', $ping)->headers['WWW-Authenticate'] ?? NULL);
    self::assertSame('Bearer', $this->request('GET', '/work-items/v1/seat', 'wrong')->headers['WWW-Authenticate'] ?? NULL);
    self::assertSame(405, $this->request('GET', '/mcp', $token)->status);
    self::assertSame(405, $this->request('DELETE', '/mcp', $token)->status);
    $own = ['host' => 'my-site.ddev.site:8787', 'origin' => 'https://my-site.ddev.site:8787'];
    $foreign = ['host' => 'my-site.ddev.site:8787', 'origin' => 'https://evil.example'];
    self::assertSame(200, $this->request('POST', '/mcp', $token, $ping, $own)->status);
    self::assertSame(403, $this->request('POST', '/mcp', $token, $ping, $foreign)->status);
    // A host whose apps are let in (COCKPIT_CONNECTOR_HOSTS) passes on to
    // the token check.
    $claude = ['host' => 'my-site.ddev.site:8787', 'origin' => 'https://claude.ai'];
    self::assertSame(200, $this->request('POST', '/mcp', $token, $ping, $claude)->status);
    self::assertSame(401, $this->request('POST', '/mcp', '', $ping, $claude)->status);
    $junk = $this->request('POST', '/mcp', $token, '{not json');
    self::assertSame([400, -32700], [$junk->status, self::dig(self::body($junk), 'error', 'code')]);
  }

  /**
   * A batch, which older clients send, is answered as a batch.
   */
  public function testBatchIsAnsweredAsBatch(): void {
    $token = $this->token('desk', Seat::MANAGER, NULL);
    $batch = [
      self::message('ping'),
      ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
      ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'prompts/list'],
    ];

    $answered = $this->request('POST', '/mcp', $token, $batch);
    $decoded = json_decode($answered->body, TRUE);

    self::assertSame(200, $answered->status);
    self::assertIsArray($decoded);
    self::assertSame([1, 2], array_column($decoded, 'id'));
  }

  /**
   * The cockpit's own routes: who a token is, a comment, letting go.
   */
  public function testRunnerRoutes(): void {
    $project = $this->project();
    $desk = $this->manager();
    $token = $this->token('agent', Seat::AGENT, $project);
    $other = $this->token('agent-two', Seat::AGENT, $project);
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $base = '/work-items/v1';

    $seat = self::body($this->request('GET', $base . '/seat', $token));
    self::assertSame([
      'seat' => [
        'name' => 'agent',
        'role' => 'agent',
        'project' => 'demo',
        'agent' => 'claude-code',
        'session_budget_usd' => NULL,
      ],
    ], $seat);
    self::assertSame(201, $this->request('POST', $base . '/items/TICKET-1/comments', $token, ['text' => 'Seen.'])->status);
    self::assertSame(400, $this->request('POST', $base . '/items/TICKET-1/comments', $token, ['text' => ' '])->status);
    self::assertSame(404, $this->request('POST', $base . '/items/TICKET-9/comments', $token, ['text' => 'Seen.'])->status);

    $agent = $this->cockpit->seats->byName('agent');
    self::assertNotNull($agent);
    $this->cockpit->tickets->claim($project, 'TICKET-1', $agent);
    self::assertSame(403, $this->request('POST', $base . '/items/TICKET-1/release', $other, ['reason' => 'mine now'])->status);
    $released = $this->request('POST', $base . '/items/TICKET-1/release', $token, ['reason' => 'blocked']);
    self::assertSame([200, NULL], [$released->status, self::dig(self::body($released), 'item', 'assignee')]);
    $history = $this->cockpit->tickets->history($project, 'TICKET-1');
    self::assertSame(['released', 'blocked'], [self::dig(end($history), 'kind'), self::dig(end($history), 'text')]);
  }

}
