<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Web\Actions;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * What one session may cost is a setting of the agent's seat (TICKET-75).
 *
 * Empty until a person sets it, and empty is no limit; set on the seat's
 * page or with `cockpit seat:limit`; the project's limit on one session's
 * cost is gone, and what a day may cost is as it was.
 */
final class SeatLimitTest extends CockpitTestCase {

  /**
   * A project with ready tickets, and an agent's seat in it.
   *
   * @return array{project: int, seat: \Droost\Cockpit\Entity\Seat, token: string, desk: \Droost\Cockpit\Entity\Seat}
   *   The project, the agent's seat and its token, and a manager's seat.
   */
  private function scene(string $agent = Seat::CLAUDE_CODE): array {
    $project = $this->project();
    $desk = $this->manager();
    $made = $this->cockpit->seats->create('site-agent', Seat::AGENT, $project, 'laptop', $agent);
    foreach (['Fix the footer', 'Fix the header'] as $n => $title) {
      $this->cockpit->tickets->create($project, $title, 'bug', 'It overlaps the content on phones.');
      $this->cockpit->tickets->move($project, 'TICKET-' . ($n + 1), 'ready', $desk);
    }
    return ['project' => $project, 'seat' => $made['seat'], 'token' => $made['token'], 'desk' => $desk];
  }

  /**
   * One call of an MCP tool, answered as its decoded result.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat that calls.
   * @param string $tool
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   *
   * @return array<string, mixed>
   *   The answer: its result's text decoded, or its error.
   */
  private function tool(Seat $seat, string $tool, array $arguments): array {
    $got = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => ['name' => $tool, 'arguments' => $arguments],
    ], $seat);
    self::assertIsArray($got);
    $result = self::dig($got, 'result');
    self::assertIsArray($result);
    $text = self::words(self::dig($result, 'content', 0, 'text'));
    $decoded = json_decode($text, TRUE);
    $answer = ['error' => ($result['isError'] ?? FALSE) === TRUE, 'text' => $text];
    foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
      $answer[(string) $key] = $value;
    }
    return $answer;
  }

  /**
   * Runs `cockpit <words>` and answers its exit code and its two streams.
   *
   * @param list<string> $argv
   *   The words after `cockpit`, arguments in the command's own order.
   *
   * @return array{exit: int, out: string, err: string}
   *   What it answered.
   */
  private function cockpit(array $argv): array {
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $application = new Application($kernel);
    $application->setAutoExit(FALSE);
    $name = 'cockpit:' . array_shift($argv);
    $names = array_keys($application->find($name)->getNativeDefinition()->getArguments());
    $input = ['command' => $name];
    foreach ($argv as $word) {
      $input[(string) array_shift($names)] = $word;
    }
    $tester = new ApplicationTester($application);
    $exit = $tester->run($input, ['capture_stderr_separately' => TRUE, 'interactive' => FALSE]);
    return ['exit' => $exit, 'out' => $tester->getDisplay(), 'err' => $tester->getErrorOutput()];
  }

  /**
   * The words a refusal says.
   */
  private static function refusal(callable $work): string {
    try {
      $work();
    }
    catch (CockpitError $refused) {
      return $refused->status . ' ' . $refused->getMessage();
    }
    self::fail('it was not refused');
  }

  /**
   * A seat as it now stands: a page asked for leaves the one held behind.
   */
  private function seat(string $name = 'site-agent'): Seat {
    $seat = $this->cockpit->seats->byName($name);
    self::assertNotNull($seat);
    return $seat;
  }

  /**
   * What `seat_list` says one session of a seat may cost.
   */
  private function listed(Seat $asks, string $name): mixed {
    $seats = self::dig($this->tool($asks, 'seat_list', []), 'seats');
    self::assertIsArray($seats);
    foreach ($seats as $seat) {
      if (self::dig($seat, 'name') === $name) {
        self::assertIsArray($seat);
        self::assertArrayHasKey('session_budget_usd', $seat);
        return $seat['session_budget_usd'];
      }
    }
    self::fail('seat_list does not name ' . $name);
  }

  /**
   * A seat nobody set a limit on has none, wherever it is read.
   */
  public function testSeatHasNoLimitUntilOneIsSet(): void {
    ['seat' => $seat, 'token' => $token, 'desk' => $desk] = $this->scene();

    self::assertNull($seat->sessionBudgetUsd);
    self::assertNull($this->listed($desk, 'site-agent'));
    $whose = self::body($this->request('GET', '/work-items/v1/seat', $token));
    self::assertSame(['site-agent', NULL], self::pick(self::dig($whose, 'seat'), 'name', 'session_budget_usd'));

    $this->browser->loginUser($this->person('admin', 'Ada', TRUE));
    $this->browser->request('GET', '/agents/site-agent');
    self::assertResponseIsSuccessful();
    self::assertSame('no limit', trim($this->browser->getCrawler()->filter('#seat-limit')->text()));
    self::assertSame('', $this->browser->getCrawler()->filter('#session_budget_usd')->attr('value'));

    $given = self::body($this->request('POST', '/work-items/v1/queue/next', $token, ['session' => ['cwd' => '/work/site']]));
    self::assertSame('TICKET-1', self::dig($given, 'ticket', 'id'));
    self::assertArrayHasKey('session_budget_usd', $given);
    self::assertNull($given['session_budget_usd']);
    self::assertArrayHasKey('budget_usd', (array) self::dig($given, 'session'));
    self::assertNull(self::dig($given, 'session', 'budget_usd'));
    // Whatever it costs, the cockpit holds it to nothing.
    $id = self::whole(self::dig($given, 'session', 'id'));
    $this->cockpit->sessions->sync($this->seat(), $id, ['status' => 'running', 'cost_usd' => 950.0]);
    $this->browser->request('GET', '/sessions/' . $id);
    self::assertSame('$950.00', trim($this->browser->getCrawler()->filter('#session-cost')->text()));
  }

  /**
   * An admin sets the limit on the seat's page, and takes it away there.
   */
  public function testAdminSetsAndClearsTheLimitOnTheSeatsPage(): void {
    ['token' => $token] = $this->scene();
    $admin = $this->person('admin', 'Ada', TRUE);
    $this->browser->loginUser($admin);

    $this->browser->request('GET', '/agents/site-agent');
    $this->browser->submitForm('Save limit', ['session_budget_usd' => '$5']);
    self::assertResponseRedirects('/agents/site-agent');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash', 'A session of the seat site-agent is paused when it has cost $5.00, from the next one it opens.');
    self::assertSame('$5.00', trim($this->browser->getCrawler()->filter('#seat-limit')->text()));
    self::assertSame('5', $this->browser->getCrawler()->filter('#session_budget_usd')->attr('value'));
    self::assertSame(5.0, $this->cockpit->seats->byName('site-agent')?->sessionBudgetUsd);
    self::assertEquals(5.0, $this->listed($this->seat('desk'), 'site-agent'));
    self::assertEquals(5.0, self::dig(self::body($this->request('GET', '/work-items/v1/seat', $token)), 'seat', 'session_budget_usd'));

    // The queue gives it with the ticket, and opens the session with it.
    $given = self::body($this->request('POST', '/work-items/v1/queue/next', $token, ['session' => ['cwd' => '/work/site']]));
    $first = self::whole(self::dig($given, 'session', 'id'));
    self::assertEquals([5.0, 5.0], [self::dig($given, 'session_budget_usd'), self::dig($given, 'session', 'budget_usd')]);
    self::assertSame(5.0, $this->cockpit->sessions->entity($first)->budgetUsd);
    $this->browser->request('GET', '/sessions/' . $first);
    self::assertSelectorTextContains('#session-cost', '$0.00 of $5.00');

    // Empty takes it away; a session that is open keeps what it had.
    $this->browser->request('GET', '/agents/site-agent');
    $this->browser->submitForm('Save limit', ['session_budget_usd' => '']);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash', 'A session of the seat site-agent is not paused for its cost: no limit is set.');
    self::assertSame('no limit', trim($this->browser->getCrawler()->filter('#seat-limit')->text()));
    self::assertNull($this->cockpit->seats->byName('site-agent')?->sessionBudgetUsd);
    self::assertNull($this->listed($this->seat('desk'), 'site-agent'));
    self::assertSame(5.0, $this->cockpit->sessions->entity($first)->budgetUsd);

    // The next session the seat opens has none.
    $this->cockpit->sessions->sync($this->seat(), $first, ['status' => 'stopped']);
    $again = self::body($this->request('POST', '/work-items/v1/queue/next', $token, ['session' => ['cwd' => '/work/site']]));
    self::assertNotNull(self::dig($again, 'ticket'), self::words(self::dig($again, 'why')));
    self::assertNotSame($first, self::whole(self::dig($again, 'session', 'id')));
    self::assertSame([NULL, NULL], [self::dig($again, 'session_budget_usd'), self::dig($again, 'session', 'budget_usd')]);

    // And 0 is no limit too.
    $this->cockpit->seats->setSessionBudget('site-agent', 8, new Operator());
    $this->browser->request('GET', '/agents/site-agent');
    $this->browser->submitForm('Save limit', ['session_budget_usd' => '0']);
    $this->browser->followRedirect();
    self::assertSame('no limit', trim($this->browser->getCrawler()->filter('#seat-limit')->text()));
    self::assertNull($this->cockpit->seats->byName('site-agent')?->sessionBudgetUsd);
  }

  /**
   * The operator sets the limit by a command, and the list of seats says it.
   */
  public function testCommandSetsAndClearsTheLimit(): void {
    $this->scene();

    $set = $this->cockpit(['seat:limit', 'site-agent', '7.5']);
    self::assertSame([0, ''], [$set['exit'], $set['err']]);
    self::assertSame("A session of the seat site-agent is paused when it has cost $7.50, from the next one it opens.\n", $set['out']);
    self::assertSame(7.5, $this->cockpit->seats->byName('site-agent')?->sessionBudgetUsd);
    $listed = $this->cockpit(['seat:list'])['out'];
    self::assertMatchesRegularExpression('/^site-agent .* a session may cost \$7\.50$/m', $listed);
    self::assertMatchesRegularExpression('/^desk +manager /m', $listed);
    self::assertDoesNotMatchRegularExpression('/^desk .*(session may cost|no limit)/m', $listed, 'a manager\'s seat hosts no session');

    $dollars = $this->cockpit(['seat:limit', 'site-agent', '$10']);
    self::assertSame([0, 10.0], [$dollars['exit'], $this->cockpit->seats->byName('site-agent')?->sessionBudgetUsd]);

    $none = $this->cockpit(['seat:limit', 'site-agent', 'none']);
    self::assertSame([0, ''], [$none['exit'], $none['err']]);
    self::assertSame("A session of the seat site-agent is not paused for its cost: no limit is set.\n", $none['out']);
    self::assertNull($this->cockpit->seats->byName('site-agent')?->sessionBudgetUsd);
    self::assertMatchesRegularExpression('/^site-agent .* no limit on a session\'s cost$/m', $this->cockpit(['seat:list'])['out']);
  }

  /**
   * What is not an amount of money is refused, and so is who may not set it.
   */
  public function testWhatIsNoAmountAndWhoMayNotAreRefused(): void {
    ['desk' => $desk] = $this->scene();
    $admin = $this->person('admin', 'Ada', TRUE);
    $member = $this->member('pat', 'Pat');
    $this->cockpit->seats->setSessionBudget('site-agent', 4, $admin);
    $limit = fn (): ?float => $this->cockpit->seats->byName('site-agent')?->sessionBudgetUsd;
    $words = 'what one session may cost is a number of US dollars from 0 to 100000; 0 or nothing is no limit.';
    self::assertStringContainsString($words, implode(' ', [Seats::NO_AMOUNT]));

    // By the rule.
    foreach (['five', '5', -1, 100001, TRUE, [], NAN, INF] as $wrong) {
      self::assertSame('400 ' . $words, self::refusal(fn () => $this->cockpit->seats->setSessionBudget('site-agent', $wrong, $admin)), var_export($wrong, TRUE));
    }
    self::assertSame('403 only an admin sets what one session of a seat may cost.', self::refusal(fn () => $this->cockpit->seats->setSessionBudget('site-agent', 9, $member)));
    self::assertSame('403 only an admin sets what one session of a seat may cost.', self::refusal(fn () => $this->cockpit->seats->setSessionBudget('site-agent', 9, $desk)));
    self::assertSame('404 no seat named nobody.', self::refusal(fn () => $this->cockpit->seats->setSessionBudget('nobody', 9, $admin)));
    self::assertSame('400 the seat desk is a manager\'s: it is a person\'s desktop app and hosts no session, so there is no cost to limit.', self::refusal(fn () => $this->cockpit->seats->setSessionBudget('desk', 9, $admin)));
    self::assertSame(4.0, $limit());

    // By the command.
    foreach (['five', '-1', '100001', '5 dollars', ''] as $typed) {
      $refused = $this->cockpit(['seat:limit', 'site-agent', $typed]);
      self::assertSame([1, $words . "\n", ''], [$refused['exit'], $refused['err'], $refused['out']], $typed);
    }
    $gone = $this->cockpit(['seat:limit', 'nobody', '5']);
    self::assertSame([1, "no seat named nobody.\n"], [$gone['exit'], $gone['err']]);
    $managers = $this->cockpit(['seat:limit', 'desk', '5']);
    self::assertSame(1, $managers['exit']);
    self::assertSame("the seat desk is a manager's: it is a person's desktop app and hosts no session, so there is no cost to limit.\n", $managers['err']);
    self::assertSame(4.0, $limit());

    // On the page: said to an admin, and refused to a person who is none.
    $this->browser->loginUser($admin);
    foreach (['five', '-1', '100001'] as $typed) {
      $this->browser->request('GET', '/agents/site-agent');
      $this->browser->submitForm('Save limit', ['session_budget_usd' => $typed]);
      $this->browser->followRedirect();
      self::assertSelectorTextContains('.flash', ucfirst($words));
      self::assertSame('$4.00', trim($this->browser->getCrawler()->filter('#seat-limit')->text()), $typed);
    }
    $this->browser->request('GET', '/agents/desk');
    self::assertSelectorNotExists('#seat-limit');
    self::assertSelectorNotExists('form[action="/agents/desk/limit"]');
    $this->browser->loginUser($member);
    $this->browser->request('GET', '/agents/site-agent');
    self::assertSame('$4.00', trim($this->browser->getCrawler()->filter('#seat-limit')->text()), 'anyone who sees the seat reads it');
    self::assertSelectorNotExists('form[action="/agents/site-agent/limit"]');
    $this->browser->request('POST', '/agents/site-agent/limit', ['session_budget_usd' => '9']);
    self::assertResponseStatusCodeSame(403);
    self::assertSame(4.0, $limit());

    // No MCP tool sets it.
    $listed = self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $this->seat('desk'));
    $tools = self::dig($listed, 'result', 'tools');
    self::assertIsArray($tools);
    foreach ($tools as $tool) {
      $properties = self::dig($tool, 'inputSchema', 'properties');
      self::assertArrayNotHasKey('session_budget_usd', is_array($properties) ? $properties : [], self::words(self::dig($tool, 'name')));
    }
  }

  /**
   * A project has no limit on one session's cost any more.
   */
  public function testProjectHasNoLimitOnOneSessionsCost(): void {
    ['project' => $project] = $this->scene();
    $column = fn (string $table, string $name): int => self::whole($this->cockpit->unit->em->getConnection()->fetchOne(
      'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
      [$table, $name],
    ));
    self::assertSame([0, 1], [$column('projects', 'run_budget_usd'), $column('seats', 'session_budget_usd')]);

    // The Settings page has no field for it, and keeps the day's.
    $this->browser->loginUser($this->member());
    $this->browser->request('GET', '/p/demo/settings');
    self::assertResponseIsSuccessful();
    self::assertSelectorNotExists('#run_budget_usd');
    self::assertSelectorNotExists('input[name="run_budget_usd"]');
    self::assertSelectorExists('#day_budget_usd');
    self::assertStringNotContainsString('One session may cost', $this->browser->getCrawler()->filter('.page-body')->text());

    // Nothing that reads the queue names it.
    $in = $this->cockpit->projects->entity($project);
    $desk = $this->seat('desk');
    self::assertArrayNotHasKey('run_budget_usd', $this->cockpit->queue->limits($in));
    $read = $this->tool($desk, 'queue_get', ['project' => 'demo']);
    self::assertSame(['held', 'at_once', 'day_budget_usd', 'changed_by', 'changed_at', 'first_prompt'], array_keys((array) self::dig($read, 'limits')));

    // Setting it is refused, by the tool and by the rule, and sets nothing.
    $byTool = $this->tool($desk, 'queue_limits', ['project' => 'demo', 'run_budget_usd' => 3, 'day_budget_usd' => 40]);
    self::assertTrue($byTool['error']);
    self::assertStringContainsString(Queue::NO_RUN_BUDGET, self::words($byTool['text']));
    self::assertStringContainsString('it is a setting of the agent\'s seat', Queue::NO_RUN_BUDGET);
    self::assertStringContainsString('`cockpit seat:limit <seat> <dollars>`', Queue::NO_RUN_BUDGET);
    self::assertSame('400 ' . Queue::NO_RUN_BUDGET, self::refusal(fn () => $this->cockpit->queue->setLimits($in, ['run_budget_usd' => NULL], $desk)));
    self::assertNull($this->cockpit->queue->limits($in)['day_budget_usd'], 'what came with it was not set');
    $schema = self::dig(self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $desk), 'result', 'tools');
    self::assertIsArray($schema);
    $limits = array_values(array_filter($schema, static fn (mixed $tool): bool => self::dig($tool, 'name') === 'queue_limits'));
    self::assertSame(['project', 'held', 'at_once', 'day_budget_usd', 'first_prompt'], array_keys((array) self::dig($limits, 0, 'inputSchema', 'properties')));

    // And the queue's answer has the seat's, by its own name.
    $given = $this->cockpit->queue->next($this->seat(), []);
    self::assertArrayNotHasKey('run_budget_usd', $given);
    self::assertContains('session_budget_usd', array_keys($given));
  }

  /**
   * A limit on a seat that starts Codex is kept, and said not to hold.
   */
  public function testCodexSeatSaysItsLimitCannotHold(): void {
    $this->scene(Seat::CODEX);

    $set = $this->cockpit(['seat:limit', 'site-agent', '3']);
    self::assertSame([0, ''], [$set['exit'], $set['err']]);
    self::assertSame("A session of the seat site-agent is paused when it has cost $3.00, from the next one it opens. The seat starts Codex, which reports tokens, not dollars: the limit cannot hold while it does.\n", $set['out']);

    $this->browser->loginUser($this->person('admin', 'Ada', TRUE));
    $this->browser->request('GET', '/agents/site-agent');
    self::assertSame('$3.00 which cannot hold: Codex reports tokens, not dollars', trim(preg_replace('/\s+/', ' ', $this->browser->getCrawler()->filter('#seat-limit')->text()) ?? ''));
    $this->browser->submitForm('Save limit', ['session_budget_usd' => '4']);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash', 'The seat starts Codex, which reports tokens, not dollars: the limit cannot hold while it does.');

    // The supervisor is told the setting, to say so; the session has none.
    $given = $this->cockpit->queue->next($this->seat(), ['session' => ['cwd' => '/work/site']]);
    self::assertSame(4.0, $given['session_budget_usd']);
    self::assertSame(['codex', NULL], self::pick(self::dig($given, 'session'), 'agent', 'budget_usd'));

    // A seat that starts Claude Code says nothing of it.
    $this->cockpit->sessions->sync($this->seat(), self::whole(self::dig($given, 'session', 'id')), ['status' => 'stopped']);
    $this->cockpit->seats->setAgent('site-agent', Seat::CLAUDE_CODE, new Operator());
    $again = $this->cockpit(['seat:limit', 'site-agent', '4']);
    self::assertSame("A session of the seat site-agent is paused when it has cost $4.00, from the next one it opens.\n", $again['out']);
    $this->browser->request('GET', '/agents/site-agent');
    self::assertSame('$4.00', trim($this->browser->getCrawler()->filter('#seat-limit')->text()));
  }

  /**
   * What a day may cost is set and holds as it did.
   */
  public function testWhatDayMayCostIsAsItWas(): void {
    ['project' => $project, 'desk' => $desk] = $this->scene();
    $in = $this->cockpit->projects->entity($project);
    $this->agent($project, 'other-agent');

    $set = $this->tool($desk, 'queue_limits', ['project' => 'demo', 'day_budget_usd' => 1]);
    self::assertFalse($set['error'], self::words($set['text']));
    self::assertSame(1.0, $this->cockpit->queue->limits($in)['day_budget_usd']);
    $this->browser->loginUser($this->member());
    $this->browser->request('GET', '/p/demo/settings');
    $this->browser->submitForm('Save limits', ['at_once' => '0', 'day_budget_usd' => '$2']);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Limits saved.');
    self::assertSame(2.0, $this->cockpit->queue->limits($this->cockpit->projects->entity($project))['day_budget_usd']);

    $given = $this->cockpit->queue->next($this->seat(), ['session' => ['cwd' => '/work/site']]);
    $id = self::whole(self::dig($given, 'session', 'id'));
    $this->cockpit->sessions->sync($this->seat(), $id, ['status' => 'running', 'cost_usd' => 2.4]);
    $none = $this->cockpit->queue->next($this->seat('other-agent'), []);
    self::assertNull($none['ticket']);
    self::assertSame('today\'s sessions have cost $2.40 of the $2.00 a day may cost: the queue goes on tomorrow (UTC), or when the limit is raised.', $none['why']);
  }

  /**
   * The page's action says the command that does the same.
   */
  public function testPagesActionNamesItsCommand(): void {
    $actions = array_column(self::service(Actions::class)->look()['actions'], NULL, 'route');

    self::assertArrayHasKey('cockpit_agent_limit', $actions);
    self::assertSame([[], ['seat:limit'], '', ''], [
      $actions['cockpit_agent_limit']['tools'],
      $actions['cockpit_agent_limit']['commands'],
      $actions['cockpit_agent_limit']['except'],
      $actions['cockpit_agent_limit']['ticket'],
    ]);
    $printed = $this->cockpit(['actions']);
    self::assertSame([0, ''], [$printed['exit'], $printed['err']]);
    self::assertMatchesRegularExpression('#^POST +/agents/\{name\}/limit +cockpit seat:limit$#m', $printed['out']);
  }

  /**
   * The documents say the limit is the seat's, and what became of the rest.
   */
  public function testDocumentsSayTheLimitIsTheSeats(): void {
    $root = dirname(__DIR__, 2);
    // A document's lines break where they will: read as one run of words.
    $readme = (string) preg_replace('/[ \t]*\n(?!\n|\|)[ \t]*/', ' ', (string) file_get_contents($root . '/README.md'));
    $contract = (string) preg_replace('/\s+/', ' ', (string) file_get_contents($root . '/docs/supervisor-api.md'));

    foreach (['README.md' => $readme, 'docs/supervisor-api.md' => $contract] as $name => $document) {
      foreach (['`session_budget_usd`', 'seat:limit', '`--max-cost`'] as $named) {
        self::assertStringContainsString($named, $document, $name . ' names ' . $named);
      }
      self::assertStringNotContainsString('"run_budget_usd"', $document, $name);
      self::assertStringNotContainsString('--max-cost=', $document, $name . ' offers no flag');
    }
    // The README's section on limits: the seat's setting, and no limit
    // until one is set.
    $projects = strpos($readme, 'Limits, per project, on the project\'s Settings page');
    $seats = strpos($readme, 'A limit on one session\'s cost, per agent\'s seat');
    self::assertIsInt($projects);
    self::assertIsInt($seats);
    self::assertGreaterThan($projects, $seats);
    self::assertStringNotContainsString('One session may cost', substr($readme, $projects, $seats - $projects), 'it is not among the project\'s limits');
    self::assertMatchesRegularExpression('/^\| One session may cost \|/m', substr($readme, $seats));
    self::assertStringContainsString('A seat has none until someone sets one', $readme);
    // The contract: what the queue answers, and that the two are gone.
    self::assertStringContainsString('"session_budget_usd": 5.0', $contract);
    self::assertStringContainsString('"session_budget_usd": null', $contract);
    self::assertStringContainsString('`run_budget_usd`, the project\'s limit on one session\'s cost, is gone', $contract);
    self::assertStringContainsString('refuses to start when it is given `--max-cost`', $contract);
  }

}
