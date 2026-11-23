<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cli\Application;
use Droost\Cockpit\Cockpit;

/**
 * The `cockpit` command.
 */
final class CliTest extends CockpitTestCase {

  /**
   * Runs the command and answers what it printed.
   *
   * @param list<string> $argv
   *   The arguments.
   * @param string $input
   *   What it reads on stdin.
   *
   * @return array{exit: int, out: string, err: string}
   *   Its exit code and its two streams.
   */
  private function cockpit(array $argv, string $input = ''): array {
    $out = fopen('php://memory', 'w+');
    $err = fopen('php://memory', 'w+');
    $in = fopen('php://memory', 'w+');
    self::assertIsResource($out);
    self::assertIsResource($err);
    self::assertIsResource($in);
    fwrite($in, $input);
    rewind($in);
    $exit = (new Application(fn (): Cockpit => $this->cockpit, $out, $err, $in))->run($argv);
    rewind($out);
    rewind($err);
    return ['exit' => $exit, 'out' => (string) stream_get_contents($out), 'err' => (string) stream_get_contents($err)];
  }

  /**
   * A seat's token is printed once, and is the one that works.
   */
  public function testSeatIsAddedAndItsTokenWorks(): void {
    self::assertSame(0, $this->cockpit(['project:add', 'demo', '--name=Demo site'])['exit']);

    $added = $this->cockpit(['seat:add', 'demo-agent', '--role=agent', '--project=demo', '--host=codex']);
    $again = $this->cockpit(['seat:add', 'demo-agent', '--role=agent', '--project=demo']);
    $noProject = $this->cockpit(['seat:add', 'stray', '--role=agent']);

    self::assertSame(0, $added['exit']);
    self::assertMatchesRegularExpression('/\n([0-9a-f]{64})\n$/', $added['out']);
    $token = trim((string) strrchr(rtrim($added['out']), "\n"));
    self::assertSame('demo-agent', $this->cockpit->seats->authenticate($token)?->name);
    self::assertSame([1, 'there is already a seat named demo-agent.' . "\n"], [$again['exit'], $again['err']]);
    self::assertSame(1, $noProject['exit']);
    self::assertStringContainsString('demo-agent', $this->cockpit(['seat:list'])['out']);

    $rotated = $this->cockpit(['seat:token', 'demo-agent']);
    self::assertNull($this->cockpit->seats->authenticate($token), 'the old token stops working');
    self::assertNotNull($this->cockpit->seats->authenticate(trim((string) strrchr(rtrim($rotated['out']), "\n"))));
    self::assertSame(0, $this->cockpit(['seat:revoke', 'demo-agent'])['exit']);
    self::assertSame(1, $this->cockpit(['seat:revoke', 'demo-agent'])['exit']);
  }

  /**
   * Setup makes one project ready, and running it again changes nothing.
   */
  public function testSetupCanBeRunAgain(): void {
    $env = (string) tempnam(sys_get_temp_dir(), 'seat');
    unlink($env);
    $fixtures = __DIR__ . '/fixtures/project';

    $first = $this->cockpit(['setup', 'my-site', '--dir=' . $fixtures, '--env-file=' . $env]);
    $token = trim(substr((string) file_get_contents($env), strlen('DROOST_COCKPIT_TOKEN=')));
    $second = $this->cockpit(['setup', 'my-site', '--dir=' . $fixtures, '--env-file=' . $env]);

    self::assertSame(0, $first['exit'], $first['err']);
    self::assertStringContainsString('Project my-site added.', $first['out']);
    self::assertStringContainsString('my-site: 3 document(s), 3 changed, 0 removed.', $first['out']);
    self::assertSame('my-site-agent', $this->cockpit->seats->authenticate($token)?->name);
    self::assertSame('0600', substr(sprintf('%o', fileperms($env)), -4));
    self::assertSame("my-site: 3 document(s), 0 changed, 0 removed.\n", $second['out']);
    self::assertSame('DROOST_COCKPIT_TOKEN=' . $token . "\n", file_get_contents($env), 'the token is not rotated');
    self::assertNotNull($this->cockpit->seats->byName('desk'));

    // The env file is lost: the seat gets a new token, and the file holds it.
    unlink($env);
    $third = $this->cockpit(['setup', 'my-site', '--env-file=' . $env]);
    self::assertStringContainsString('has a new token', $third['out']);
    self::assertNull($this->cockpit->seats->authenticate($token));
    unlink($env);
  }

  /**
   * A project's droost brief becomes its facts.
   */
  public function testDroostBriefBecomesFacts(): void {
    $this->project();
    $fixtures = __DIR__ . '/fixtures';

    $synced = $this->cockpit(['project:sync', 'demo', $fixtures . '/project', '--droost=' . $fixtures . '/droost-brief']);
    $missing = $this->cockpit(['project:sync', 'demo', $fixtures . '/project', '--droost=/bin/false']);

    self::assertSame(0, $synced['exit'], $synced['err']);
    self::assertStringContainsString('demo: facts from droost brief (Drupal 11.4.13, PHP 8.4.18).', $synced['out']);
    $facts = $this->cockpit->projects->get('demo')['facts'];
    self::assertSame('11.4.13', self::dig($facts, 'drupal'));
    self::assertSame(['HR1: New markup lives in an SDC component'], self::dig($facts, 'house_rules'));
    self::assertSame(158, self::dig($facts, 'contrib_count'));
    self::assertIsArray($facts);
    self::assertArrayNotHasKey('something_new', $facts, 'only the facts the cockpit knows are kept');
    self::assertSame([0, "/bin/false brief answered no facts.\n"], [$missing['exit'], $missing['err']]);
  }

  /**
   * Markdown tickets come in with their numbers, states and text.
   */
  public function testMarkdownTicketsAreImported(): void {
    $project = $this->project();

    $first = $this->cockpit(['ticket:import', 'demo', __DIR__ . '/fixtures/tickets']);
    $again = $this->cockpit(['ticket:import', 'demo', __DIR__ . '/fixtures/tickets']);

    self::assertSame("demo: 3 ticket(s) imported, 1 left alone.\n", $first['out']);
    self::assertStringContainsString('skipped NOTES.md', $first['err']);
    self::assertSame("demo: 0 ticket(s) imported, 4 left alone.\n", $again['out']);
    $tickets = array_column($this->cockpit->tickets->list($project), NULL, 'id');
    self::assertSame(['TICKET-1', 'TICKET-3', 'TICKET-7'], array_keys($tickets));
    self::assertSame(['done', 'ready', 'ready'], array_column($tickets, 'status'), 'closed is done and open is ready');
    self::assertSame(['feature', 'feature', 'bug'], array_column($tickets, 'type'));
    self::assertSame('Fix the footer', self::dig($tickets, 'TICKET-7', 'title'));
    self::assertSame("The footer overlaps the content.\n", self::dig($tickets, 'TICKET-7', 'body'));
    self::assertSame(['created' => '2026-09-28', 'topic' => 'news'], self::dig($tickets, 'TICKET-3', 'extra'));
    self::assertSame('TICKET-8', $this->cockpit->tickets->create($project, 'The next one', 'feature')['id']);
    self::assertStringContainsString('TICKET-7', $this->cockpit(['ticket:list', 'demo', '--status=ready'])['out']);
  }

  /**
   * The MCP server over stdio answers a line with a line.
   *
   * A notification gets none, and a line that is not JSON gets an error.
   */
  public function testMcpIsServedOverStdio(): void {
    $this->project();
    $this->manager();
    $lines = implode("\n", [
      '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18"}}',
      '{"jsonrpc":"2.0","method":"notifications/initialized"}',
      '',
      'not json',
      '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"cockpit_overview","arguments":{}}}',
    ]) . "\n";

    $served = $this->cockpit(['mcp', '--seat=desk'], $lines);
    $answers = array_map(static fn (string $line): mixed => json_decode($line, TRUE), explode("\n", trim($served['out'])));

    self::assertSame([0, ''], [$served['exit'], $served['err']]);
    self::assertCount(3, $answers, 'two requests and one line that is not JSON are answered');
    self::assertSame('2025-06-18', self::dig($answers, 0, 'result', 'protocolVersion'));
    self::assertSame(-32700, self::dig($answers, 1, 'error', 'code'));
    self::assertSame(2, self::dig($answers, 2, 'id'));
    self::assertFalse(self::dig($answers, 2, 'result', 'isError'));

    $nobody = $this->cockpit(['mcp', '--seat=nobody']);
    self::assertSame([1, ''], [$nobody['exit'], $nobody['out']]);
    self::assertStringContainsString('no seat named nobody', $nobody['err']);
    self::assertSame(1, $this->cockpit(['mcp'])['exit']);
  }

  /**
   * Connect prints what each host takes, and no token unless one is given.
   */
  public function testConnectPrintsEachHostsLines(): void {
    $this->manager();

    $local = $this->cockpit(['connect', 'desk', '--container=ddev-my-site-web', '--url=https://my-site.ddev.site:8787'])['out'];
    $bare = $this->cockpit(['connect', 'desk'])['out'];

    self::assertStringContainsString('"command": "docker"', $local);
    self::assertStringContainsString('[mcp_servers.droost-cockpit]', $local);
    self::assertStringContainsString('claude mcp add droost-cockpit -- docker exec -i ddev-my-site-web php', $local);
    self::assertStringContainsString('url = "https://my-site.ddev.site:8787/mcp"', $local);
    self::assertStringContainsString('<the seat\'s token>', $local);
    self::assertStringContainsString('"command": "php"', $bare);
    self::assertStringNotContainsString('Over HTTP', $bare);
    self::assertSame(1, $this->cockpit(['connect', 'nobody'])['exit']);
  }

  /**
   * An unknown command is 2, with the list of commands.
   */
  public function testUnknownCommandIsUsage(): void {
    $unknown = $this->cockpit(['tickets']);

    self::assertSame(2, $unknown['exit']);
    self::assertStringContainsString('cockpit has no command "tickets"', $unknown['err']);
    self::assertStringContainsString('seat:add', $this->cockpit(['help'])['out']);
    self::assertStringContainsString('schema: current', $this->cockpit(['status'])['out']);
    self::assertSame("The schema is current.\n", $this->cockpit(['migrate'])['out']);
  }

}
