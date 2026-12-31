<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;

/**
 * The cockpit as an MCP server: the protocol, the tools, and who has which.
 */
final class McpTest extends CockpitTestCase {

  /**
   * Sends one request to the server.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who sends it.
   * @param string $method
   *   The method.
   * @param array<string, mixed> $params
   *   Its parameters.
   *
   * @return array<string, mixed>
   *   The answer.
   *
   * @phpstan-impure
   */
  private function rpc(Seat $seat, string $method, array $params = []): array {
    $answer = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 7,
      'method' => $method,
      'params' => $params,
    ], $seat);
    self::assertIsArray($answer);
    self::assertSame('2.0', $answer['jsonrpc']);
    self::assertSame(7, $answer['id']);
    return $answer;
  }

  /**
   * Calls a tool and answers what it said.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who calls.
   * @param string $tool
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   *
   * @return array{error: bool, text: string, data: array<array-key, mixed>}
   *   Whether it was refused, its text, and the text decoded when it is
   *   JSON.
   *
   * @phpstan-impure
   */
  private function tool(Seat $seat, string $tool, array $arguments = []): array {
    $result = $this->rpc($seat, 'tools/call', ['name' => $tool, 'arguments' => $arguments])['result'] ?? NULL;
    self::assertIsArray($result, 'tools/call answers a result');
    self::assertIsArray($result['content']);
    self::assertIsArray($result['content'][0]);
    self::assertSame('text', $result['content'][0]['type']);
    $text = $result['content'][0]['text'];
    self::assertIsString($text);
    $data = json_decode($text, TRUE);
    return ['error' => $result['isError'] === TRUE, 'text' => $text, 'data' => is_array($data) ? $data : []];
  }

  /**
   * Initialize answers the version asked for when it is one the server has.
   */
  public function testInitializeNegotiatesTheVersion(): void {
    $desk = $this->manager();

    $known = $this->rpc($desk, 'initialize', [
      'protocolVersion' => '2025-03-26',
      'capabilities' => [],
      'clientInfo' => ['name' => 't', 'version' => '1'],
    ])['result'];
    $unknown = $this->rpc($desk, 'initialize', ['protocolVersion' => '2099-01-01'])['result'];

    self::assertIsArray($known);
    self::assertIsArray($unknown);
    self::assertSame('2025-03-26', $known['protocolVersion']);
    self::assertSame(Server::PROTOCOLS[0], $unknown['protocolVersion']);
    self::assertIsArray($known['serverInfo']);
    self::assertSame('droost-cockpit', $known['serverInfo']['name']);
    self::assertIsArray($known['capabilities']);
    self::assertArrayHasKey('tools', $known['capabilities']);
    self::assertIsString($known['instructions']);
    self::assertStringContainsString('manager\'s seat', $known['instructions']);
    $forAgent = $this->rpc($this->agent($this->project()), 'initialize')['result'];
    self::assertIsArray($forAgent);
    self::assertIsString($forAgent['instructions']);
    self::assertStringContainsString('agent\'s seat', $forAgent['instructions']);
  }

  /**
   * A notification gets no answer; ping gets an empty one; junk an error.
   */
  public function testTheProtocolsSmallPrint(): void {
    $desk = $this->manager();
    $server = self::service(Server::class);

    self::assertNull($server->handle(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $desk));
    self::assertNull($server->handle(['jsonrpc' => '2.0', 'id' => 3, 'result' => []], $desk), 'an answer to the server gets none back');
    self::assertEquals(new \stdClass(), $this->rpc($desk, 'ping')['result']);
    $unknown = $this->rpc($desk, 'sampling/createMessage')['error'] ?? NULL;
    self::assertIsArray($unknown);
    self::assertSame(-32601, $unknown['code']);
    $junk = $server->handle(['id' => 1, 'method' => 'ping'], $desk);
    self::assertIsArray($junk);
    self::assertIsArray($junk['error']);
    self::assertSame(-32600, $junk['error']['code']);
    $noTool = $this->rpc($desk, 'tools/call', ['name' => 'drop_database', 'arguments' => []])['error'] ?? NULL;
    self::assertIsArray($noTool);
    self::assertSame(-32602, $noTool['code']);
  }

  /**
   * No tool removes anything, in a manager's seat or an agent's.
   *
   * Removing is a person's, on the cockpit's pages.
   */
  public function testNoToolRemovesAnything(): void {
    $project = $this->project();
    foreach ([$this->manager(), $this->agent($project)] as $seat) {
      $listed = $this->rpc($seat, 'tools/list')['result'] ?? NULL;
      self::assertIsArray($listed);
      self::assertIsArray($listed['tools']);
      $names = array_map(static fn (mixed $tool): string => is_array($tool) && is_string($tool['name'] ?? NULL) ? $tool['name'] : '', $listed['tools']);
      self::assertGreaterThan(10, count($names));
      foreach ($names as $name) {
        self::assertDoesNotMatchRegularExpression('/remove|delete|revoke/', $name, $seat->role . ' is offered a tool that removes');
      }
    }
  }

  /**
   * Every tool is described.
   *
   * The ones that write are a subset an app asks about, and an agent is not
   * shown a manager's.
   */
  public function testEachSeatHasItsTools(): void {
    $project = $this->project();
    $forManager = $this->rpc($this->manager(), 'tools/list')['result'] ?? NULL;
    $forAgent = $this->rpc($this->agent($project), 'tools/list')['result'] ?? NULL;
    self::assertIsArray($forManager);
    self::assertIsArray($forAgent);
    self::assertIsArray($forManager['tools']);
    self::assertIsArray($forAgent['tools']);
    $managerTools = array_column($forManager['tools'], NULL, 'name');
    $agentTools = array_column($forAgent['tools'], 'name');

    $managerOnly = array_values(array_filter(array_keys($managerTools), static fn (int|string $name): bool => !in_array($name, $agentTools, TRUE)));
    sort($managerOnly);
    self::assertSame([
      'cockpit_check',
      'project_create',
      'project_update',
      'question_answer',
      'queue_limits',
      'queue_place',
      'record_save',
      'request_answer',
      'request_overrule',
      'session_command',
      'spec_mark',
      'ticket_assign',
      'ticket_diff_read',
      'ticket_move',
      'todo_done',
      'todo_reopen',
    ], $managerOnly);
    self::assertContains('ticket_claim', $agentTools);
    foreach ($managerTools as $name => $tool) {
      self::assertIsArray($tool);
      self::assertMatchesRegularExpression('/^[a-z][a-z_]+$/', (string) $name);
      self::assertIsString($tool['description']);
      self::assertGreaterThan(40, strlen($tool['description']), $name . ' says what it does');
      self::assertIsArray($tool['inputSchema']);
      self::assertSame('object', $tool['inputSchema']['type']);
      self::assertIsArray($tool['annotations']);
      self::assertIsBool($tool['annotations']['readOnlyHint']);
      self::assertFalse($tool['annotations']['destructiveHint'], 'nothing in the cockpit is deleted through a tool');
    }
    // The stand-in extension's tool (tests/Extension) is left aside: this is
    // about the cockpit's own.
    unset($managerTools['release_calendar']);
    $reads = array_keys(array_filter($managerTools, static fn (mixed $tool): bool => self::dig($tool, 'annotations', 'readOnlyHint') === TRUE));
    sort($reads);
    self::assertSame([
      'cockpit_check',
      'cockpit_overview',
      'document_read',
      'knowledge_get',
      'knowledge_search',
      'page_components',
      'page_get',
      'page_list',
      'project_get',
      'question_list',
      'queue_get',
      'record_list',
      'request_list',
      'run_get',
      'run_list',
      'seat_list',
      'session_get',
      'session_list',
      'spec_get',
      'spec_list',
      'ticket_diff',
      'ticket_get',
      'ticket_list',
      'ticket_mine',
      'todo_list',
    ], $reads);
    self::assertStringContainsString('"properties":{}', (string) json_encode($managerTools['cockpit_overview']), 'no arguments is an object, not a list');
  }

  /**
   * A manager runs the queue through the tools, start to finish.
   */
  public function testManagerWorksTheQueue(): void {
    $project = $this->project();
    $desk = $this->manager();
    $agent = $this->agent($project);

    $filed = $this->tool($desk, 'ticket_create', [
      'title' => 'A news listing',
      'type' => 'feature',
      'body' => 'Build it.',
      'priority' => 3,
    ]);
    self::assertFalse($filed['error'], $filed['text']);
    self::assertSame(['TICKET-1', 'backlog', 3], [
      $filed['data']['id'],
      $filed['data']['status'],
      $filed['data']['priority'],
    ]);
    self::assertSame('ready', $this->tool($desk, 'ticket_move', [
      'ticket' => 'TICKET-1',
      'to' => 'ready',
      'reason' => 'the client asked',
    ])['data']['status']);
    self::assertSame('agent', $this->tool($desk, 'ticket_assign', ['ticket' => 'TICKET-1', 'seat' => 'agent'])['data']['assignee']);

    $mine = $this->tool($agent, 'ticket_mine')['data']['tickets'];
    self::assertIsArray($mine);
    self::assertSame(['TICKET-1'], array_column($mine, 'id'));
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started'),
      self::event(2, 'run.completed', ['outcome' => []]),
    ]);
    $this->tool($agent, 'ticket_comment', ['ticket' => 'TICKET-1', 'text' => 'Look at /news on a phone.']);

    $whole = $this->tool($desk, 'ticket_get', ['ticket' => 'TICKET-1'])['data'];
    self::assertSame('review', $whole['status']);
    self::assertIsArray($whole['history']);
    self::assertIsArray($whole['runs']);
    self::assertSame('Look at /news on a phone.', self::dig(end($whole['history']), 'text'));
    self::assertSame('completed', self::dig($whole['runs'], 0, 'status'));
    self::assertSame('done', $this->tool($desk, 'ticket_move', ['ticket' => 'TICKET-1', 'to' => 'done'])['data']['status']);
    $overview = $this->tool($desk, 'cockpit_overview')['data'];
    self::assertIsArray($overview['projects']);
    self::assertSame(1, self::dig($overview['projects'], 0, 'tickets', 'done'));
  }

  /**
   * What the cockpit refuses comes back as the tool's answer, in words.
   */
  public function testRefusalIsTheToolsAnswer(): void {
    $project = $this->project();
    $desk = $this->manager();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'One', 'feature');

    $offTable = $this->tool($desk, 'ticket_move', ['ticket' => 'TICKET-1', 'to' => 'done']);
    $notMine = $this->tool($agent, 'ticket_move', ['ticket' => 'TICKET-1', 'to' => 'ready']);
    $missing = $this->tool($desk, 'ticket_get', ['ticket' => 'TICKET-9']);
    $noArgument = $this->tool($desk, 'ticket_get');
    $stray = $this->tool($desk, 'ticket_get', ['ticket' => 'TICKET-1', 'id' => 'TICKET-1']);

    self::assertTrue($offTable['error']);
    self::assertStringContainsString('goes to ready or in_progress, not done', $offTable['text']);
    self::assertTrue($notMine['error']);
    // The words every manager's tool has that gives none of its own.
    self::assertSame('ticket_move is a manager\'s tool, and yours is an agent\'s seat. A ticket moves on its run\'s events (droost run --ticket=<id>), and a person does the rest from their own seat: say what you need in a comment on the ticket.', $notMine['text']);
    self::assertSame('backlog', $this->cockpit->tickets->get($project, 'TICKET-1')['status']);
    self::assertSame([TRUE, 'no ticket TICKET-9.'], [$missing['error'], $missing['text']]);
    self::assertSame([TRUE, 'this needs "ticket".'], [$noArgument['error'], $noArgument['text']]);
    self::assertTrue($stray['error']);
    self::assertStringContainsString('takes project, ticket, not "id"', $stray['text']);
  }

  /**
   * A manager of every project names the project when there are two.
   */
  public function testProjectIsNamedWhenThereAreTwo(): void {
    $one = $this->project('one');
    $desk = $this->manager();
    $this->cockpit->tickets->create($one, 'In one', 'feature');

    self::assertFalse($this->tool($desk, 'ticket_list', ['status' => 'backlog'])['error'], 'with one project it need not be named');
    $this->project('two');
    $ambiguous = $this->tool($desk, 'ticket_list');
    self::assertTrue($ambiguous['error']);
    self::assertSame('name the project: one, two.', $ambiguous['text']);
    $named = $this->tool($desk, 'ticket_list', ['project' => 'one'])['data']['tickets'];
    self::assertIsArray($named);
    self::assertCount(1, $named);

    $outsider = $this->agent($this->cockpit->projects->id('two'), 'agent-two');
    $refused = $this->tool($outsider, 'ticket_list', ['project' => 'one']);
    self::assertTrue($refused['error']);
    self::assertStringContainsString('is not in the project one', $refused['text']);
  }

  /**
   * What a seat reaches is its binding's, whoever is in the project.
   */
  public function testSeatsReachDoesNotDependOnWhoIsInProject(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $this->cockpit->tickets->create($one, 'In one', 'feature');
    $this->cockpit->tickets->create($two, 'In two', 'feature');
    $rae = $this->member('rae', 'Rae', 'one');
    self::assertSame(0, $this->rows('project_members', $two), 'nobody is in the second project');
    $desk = $this->manager();
    $bound = $this->manager('bound', $two);
    $agent = $this->agent($two, 'agent-two');

    $reach = function () use ($desk, $bound, $agent): void {
      // A manager's seat bound to no project reaches every project, the
      // one nobody is in included.
      self::assertSame(['In one'], $this->titles($desk, ['project' => 'one']));
      self::assertSame(['In two'], $this->titles($desk, ['project' => 'two']));
      $overview = $this->tool($desk, 'cockpit_overview')['data']['projects'];
      self::assertIsArray($overview);
      self::assertSame(['one', 'two'], array_column($overview, 'slug'));
      // A seat bound to a project reaches that one and no other.
      foreach ([$bound, $agent] as $seat) {
        self::assertSame(['In two'], $this->titles($seat));
        $refused = $this->tool($seat, 'ticket_list', ['project' => 'one']);
        self::assertTrue($refused['error']);
        self::assertStringContainsString('is not in the project one', $refused['text']);
      }
    };
    $reach();
    // And they write there, with nobody in it.
    $commented = $this->tool($agent, 'ticket_comment', ['ticket' => 'TICKET-1', 'text' => 'Seen.']);
    self::assertFalse($commented['error'], $commented['text']);
    $moved = $this->tool($desk, 'ticket_move', ['project' => 'two', 'ticket' => 'TICKET-1', 'to' => 'ready']);
    self::assertSame('ready', $moved['data']['status']);
    self::assertSame('ready', $this->tool($bound, 'ticket_get', ['ticket' => 'TICKET-1'])['data']['status']);

    // Whoever is let in or taken out, it is the same.
    $this->cockpit->members->add($this->cockpit->projects->entity($two), $rae, new Operator());
    $reach();
    $this->cockpit->members->remove($this->cockpit->projects->entity($one), $rae, new Operator());
    $this->cockpit->members->remove($this->cockpit->projects->entity($two), $rae, new Operator());
    self::assertSame(0, $this->rows('project_members'));
    $reach();

    // No tool lets a person in or takes one out, or says who is in.
    foreach ([$desk, $bound, $agent] as $seat) {
      $listed = $this->rpc($seat, 'tools/list')['result'] ?? NULL;
      self::assertIsArray($listed);
      self::assertIsArray($listed['tools']);
      $names = array_column($listed['tools'], 'name');
      self::assertContains('ticket_list', $names);
      self::assertSame([], array_values(array_filter($names, static fn (mixed $name): bool => preg_match('/member|let_?in|take[n_]*out|people|person|user/', self::words($name)) === 1)));
    }
    $unknown = $this->rpc($desk, 'tools/call', [
      'name' => 'member_add',
      'arguments' => ['project' => 'two', 'person' => 'rae'],
    ]);
    self::assertArrayHasKey('error', $unknown, 'a tool by such a name is not there');
    self::assertArrayNotHasKey('result', $unknown);
    self::assertSame(0, $this->rows('project_members'));
  }

  /**
   * The titles of the tickets a seat is listed.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who asks.
   * @param array<string, mixed> $arguments
   *   What ticket_list is given.
   *
   * @return list<mixed>
   *   Each ticket's title.
   */
  private function titles(Seat $seat, array $arguments = []): array {
    $listed = $this->tool($seat, 'ticket_list', $arguments);
    self::assertFalse($listed['error'], $listed['text']);
    $tickets = $listed['data']['tickets'];
    self::assertIsArray($tickets);
    return array_column($tickets, 'title');
  }

  /**
   * A question reaches the person through the tools.
   *
   * The answer is theirs to record.
   */
  public function testQuestionIsAnsweredThroughTheTools(): void {
    $project = $this->project();
    $desk = $this->manager();
    $agent = $this->agent($project);
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'question.asked', [
        'question_id' => 'q-1',
        'question' => ['question' => 'Which menu?', 'options' => ['Main', 'Footer']],
      ]),
    ]);

    $open = $this->tool($desk, 'question_list')['data']['questions'];
    self::assertIsArray($open);
    self::assertSame('Which menu?', self::dig($open, 0, 'question'));
    $id = self::whole(self::dig($open, 0, 'id'));
    self::assertTrue($this->tool($agent, 'question_answer', ['question' => $id, 'answer' => 'Main'])['error']);
    $answered = $this->tool($desk, 'question_answer', ['question' => (string) $id, 'answer' => 'Main']);
    self::assertFalse($answered['error'], 'a number sent as a string is read as the number');
    self::assertSame('answered', $answered['data']['status']);
    self::assertSame([], $this->tool($desk, 'question_list')['data']['questions']);
  }

  /**
   * A manager's seat reads an offer and gives it; an agent's seat does not.
   */
  public function testOfferIsReadAndGivenThroughTheTools(): void {
    $project = $this->project();
    $desk = $this->manager();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'Add the news page', 'feature', 'A page that lists the news, newest first.');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $session = self::whole(self::dig($this->cockpit->queue->next($agent, ['session' => ['cwd' => '/work/site']]), 'session', 'id'));
    $this->cockpit->answers->save($this->cockpit->projects->entity($project), 'Which theme do the new pages use?', 'Olivero', $desk);
    $asked = $this->cockpit->sessions->request($agent, $session, [
      'kind' => 'question',
      'questions' => [
        [
          'question' => 'Which theme do the new pages use now?',
          'options' => [['label' => 'Olivero'], ['label' => 'Claro']],
        ],
      ],
    ]);
    $request = self::whole($asked['id']);

    $listed = $this->tool($desk, 'request_list')['data'];
    self::assertSame([
      'answer' => 'Olivero',
      'question' => 'Which theme do the new pages use?',
      'recorded_by' => 'desk',
      'only_asked' => ['now'],
      'only_on_record' => [],
    ], array_diff_key((array) self::dig($listed, 'requests', 0, 'offers', 0), ['record' => TRUE]));
    $line = self::words(self::dig($this->tool($desk, 'cockpit_check')['data'], 'needs_you', 0, 'line'));
    self::assertStringContainsString('Which theme do the new pages use now? (Olivero / Claro)', $line);
    self::assertStringContainsString('"Olivero"', $line, 'the look names the offered answer');

    $refused = $this->tool($agent, 'request_answer', ['request' => $request, 'answers' => ['Olivero']]);
    self::assertTrue($refused['error'], 'an agent\'s seat gives no answer');
    self::assertStringContainsString('manager\'s tool', $refused['text']);
    self::assertSame('open', $this->cockpit->sessions->requestEntity($request)->status);
    self::assertSame(0, self::dig($this->tool($desk, 'record_list')['data'], 'answers', 0, 'offer_taken'));

    $given = $this->tool($desk, 'request_answer', ['request' => $request, 'answers' => ['Olivero']]);
    self::assertFalse($given['error']);
    self::assertSame(['answered', 'desk', FALSE, FALSE, TRUE], self::pick($given['data'], 'status', 'answered_by', 'by_person', 'from_record', 'offer_taken'), 'kept as a seat\'s answer');
    self::assertSame([1, 0, 0], self::pick(self::dig($this->tool($desk, 'record_list')['data'], 'answers', 0), 'offer_taken', 'offer_turned_down', 'offer_taken_wrong'));
  }

  /**
   * The manager's seat reads and sets what an agent is first told.
   */
  public function testManagerSetsFirstWordsThroughTool(): void {
    $project = $this->project();
    $desk = $this->manager();
    $agent = $this->agent($project);

    $read = $this->tool($desk, 'queue_get', ['project' => 'demo'])['data'];
    self::assertTrue(self::dig($read, 'limits', 'first_prompt', 'default'));
    self::assertStringStartsWith('Work on ticket {ticket}: {title}', self::words(self::dig($read, 'limits', 'first_prompt', 'text')));

    $set = $this->tool($desk, 'queue_limits', [
      'project' => 'demo',
      'first_prompt' => 'Build {ticket}. {body}',
      'at_once' => 2,
    ]);
    self::assertFalse($set['error'], $set['text']);
    self::assertSame(['Build {ticket}. {body}', FALSE, 2], [
      self::dig($set['data'], 'first_prompt', 'text'),
      self::dig($set['data'], 'first_prompt', 'default'),
      self::dig($set['data'], 'at_once'),
    ]);

    $refused = $this->tool($desk, 'queue_limits', ['project' => 'demo', 'first_prompt' => 'No ticket named.']);
    self::assertTrue($refused['error']);
    self::assertStringContainsString('put {ticket} where its id goes', $refused['text']);

    $back = $this->tool($desk, 'queue_limits', ['project' => 'demo', 'first_prompt' => NULL]);
    self::assertTrue(self::dig($back['data'], 'first_prompt', 'default'));
    self::assertNotContains('queue_limits', array_column((array) self::dig($this->rpc($agent, 'tools/list'), 'result', 'tools'), 'name'), 'an agent\'s seat does not have the tool');
  }

  /**
   * The tool queue_limits takes and refuses what it did (TICKET-85).
   */
  public function testQueueLimitsToolIsAsItWas(): void {
    $project = $this->project();
    $desk = $this->manager();
    $agent = $this->agent($project);
    $in = fn () => $this->cockpit->projects->entity($project);

    // It holds and releases the queue.
    $held = $this->tool($desk, 'queue_limits', ['project' => 'demo', 'held' => TRUE]);
    self::assertFalse($held['error'], $held['text']);
    self::assertTrue($this->cockpit->queue->limits($in())['held']);
    $verdict = $this->tool($desk, 'queue_get', ['project' => 'demo'])['data']['verdict'];
    self::assertSame('The queue is held by desk (a seat): nothing starts until it is released.', $verdict);
    $released = $this->tool($desk, 'queue_limits', ['project' => 'demo', 'held' => FALSE]);
    self::assertFalse($released['error'], $released['text']);
    self::assertFalse($this->cockpit->queue->limits($in())['held']);

    // It sets the two limits and the first words.
    $set = $this->tool($desk, 'queue_limits', [
      'project' => 'demo',
      'at_once' => 4,
      'day_budget_usd' => 12.5,
      'first_prompt' => 'Build {ticket}.',
    ]);
    self::assertFalse($set['error'], $set['text']);
    self::assertEquals([4, 12.5, 'Build {ticket}.'], [
      self::dig($set['data'], 'at_once'),
      self::dig($set['data'], 'day_budget_usd'),
      self::dig($set['data'], 'first_prompt', 'text'),
    ]);
    $limits = $this->cockpit->queue->limits($in());
    $now = self::pick($limits, 'held', 'at_once', 'day_budget_usd', 'changed_by');
    self::assertSame([FALSE, 4, 12.5, 'desk (a seat)'], $now);

    // It refuses a value outside the bounds in the rule's sentence, and
    // the limit on one session's cost with the sentence that names the
    // seat's; nothing changes.
    $over = $this->tool($desk, 'queue_limits', ['project' => 'demo', 'at_once' => 51]);
    self::assertTrue($over['error']);
    self::assertSame('how many at once is a whole number from 0 to 50; 0 is one each seat and no other limit.', $over['text']);
    $run = $this->tool($desk, 'queue_limits', ['project' => 'demo', 'run_budget_usd' => 3, 'day_budget_usd' => 40]);
    self::assertSame([TRUE, Queue::NO_RUN_BUDGET], [$run['error'], $run['text']]);
    self::assertStringContainsString('seat', Queue::NO_RUN_BUDGET);
    self::assertSame($limits, $this->cockpit->queue->limits($in()));

    // An agent's seat has no such tool, and the rule refuses it.
    self::assertNotContains('queue_limits', array_column((array) self::dig($this->rpc($agent, 'tools/list'), 'result', 'tools'), 'name'));
    $nine = ['project' => 'demo', 'at_once' => 9];
    $asked = $this->rpc($agent, 'tools/call', ['name' => 'queue_limits', 'arguments' => $nine]);
    self::assertTrue(isset($asked['error']) || self::dig($asked, 'result', 'isError') === TRUE, 'an agent\'s seat is refused the tool');
    try {
      $this->cockpit->queue->setLimits($in(), ['at_once' => 9], $agent);
      self::fail('an agent\'s seat set a project\'s limits');
    }
    catch (CockpitError $refused) {
      self::assertSame('the queue\'s limits are a manager\'s: an agent\'s seat does not set them.', $refused->getMessage());
    }
    self::assertSame($limits, $this->cockpit->queue->limits($in()));

    // What cockpit_check says of the limits over all projects: where an
    // admin sets them now.
    $tools = array_column((array) self::dig($this->rpc($desk, 'tools/list'), 'result', 'tools'), 'description', 'name');
    self::assertStringContainsString('Only an admin sets those limits, on the Projects page.', self::words($tools['cockpit_check']));
    self::assertStringNotContainsString('Dashboard', self::words($tools['cockpit_check']));
  }

  /**
   * The prompts are a manager's four and an agent's one.
   */
  public function testEachSeatHasItsPrompts(): void {
    $desk = $this->manager();
    $agent = $this->agent($this->project());

    $forManager = $this->rpc($desk, 'prompts/list')['result'] ?? NULL;
    $forAgent = $this->rpc($agent, 'prompts/list')['result'] ?? NULL;
    self::assertIsArray($forManager);
    self::assertIsArray($forAgent);
    self::assertIsArray($forManager['prompts']);
    self::assertIsArray($forAgent['prompts']);
    self::assertSame(['standup', 'watch', 'triage', 'review', 'work_next'], array_column($forManager['prompts'], 'name'));
    self::assertSame(['work_next'], array_column($forAgent['prompts'], 'name'));

    $prompt = $this->rpc($desk, 'prompts/get', ['name' => 'triage', 'arguments' => ['project' => 'demo']])['result'] ?? NULL;
    self::assertIsArray($prompt);
    self::assertIsArray($prompt['messages']);
    $text = self::dig($prompt['messages'], 0, 'content', 'text');
    self::assertIsString($text);
    self::assertStringContainsString('wait for their word', $text);
    self::assertStringEndsWith('The project is demo.', $text);
    self::assertArrayHasKey('error', $this->rpc($agent, 'prompts/get', ['name' => 'triage']));
  }

  /**
   * A project's documents are resources a seat of that project can read.
   */
  public function testDocumentsAreResources(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $this->cockpit->knowledge->putDocument($one, 'AGENTS.md', '# One');
    $this->cockpit->knowledge->putDocument($two, 'AGENTS.md', '# Two');
    $agent = $this->agent($one);

    $list = $this->rpc($agent, 'resources/list')['result'] ?? NULL;
    self::assertIsArray($list);
    self::assertIsArray($list['resources']);
    self::assertSame(['cockpit://one/AGENTS.md'], array_column($list['resources'], 'uri'));
    $read = $this->rpc($agent, 'resources/read', ['uri' => 'cockpit://one/AGENTS.md'])['result'] ?? NULL;
    self::assertIsArray($read);
    self::assertIsArray($read['contents']);
    self::assertSame(['cockpit://one/AGENTS.md', 'text/markdown', '# One'], array_values((array) $read['contents'][0]));
    $other = $this->rpc($agent, 'resources/read', ['uri' => 'cockpit://two/AGENTS.md'])['error'] ?? NULL;
    self::assertIsArray($other);
    self::assertSame(-32002, $other['code']);
    self::assertCount(2, (array) self::dig($this->rpc($this->manager(), 'resources/list'), 'result', 'resources'));
  }

  /**
   * A limit over all projects that is reached is the verdict queue_get gives.
   */
  public function testReachedLimitOverAllProjectsIsTheQueuesVerdict(): void {
    $demo = $this->project();
    $other = $this->project('other');
    $held = $this->project('held');
    $desk = $this->manager();
    foreach ([$demo, $other, $held] as $id) {
      $this->cockpit->tickets->create($id, 'Footer credit', 'feature', 'Say in the footer who built the site, on every page.');
      $this->cockpit->tickets->move($id, 'TICKET-1', 'ready', $desk);
      $this->agent($id, 'agent-' . $id);
    }
    $this->cockpit->queue->setLimits($this->cockpit->projects->entity($held), ['held' => TRUE], $desk);
    $one = $this->agent($demo, 'one');
    $this->cockpit->queue->next($one, ['session' => ['cwd' => '/work/site']]);
    $admin = $this->person('ada', 'Ada', TRUE);

    $before = $this->tool($desk, 'queue_get', ['project' => 'other'])['data'];
    $next = 'Next is TICKET-1. It starts when agent-' . $other . ' asks for work.';
    self::assertSame([$next, 'TICKET-1'], [$before['verdict'], $before['next']]);

    $this->cockpit->queue->setOverAll(['at_once' => 1], $admin);
    $after = $this->tool($desk, 'queue_get', ['project' => 'other'])['data'];
    $reached = '1 ticket is being worked over all projects, and the cockpit allows 1 at once.';
    self::assertSame([$reached, NULL], [$after['verdict'], $after['next']]);
    self::assertSame('The queue is held by desk (a seat): nothing starts until it is released.', $this->tool($desk, 'queue_get', ['project' => 'held'])['data']['verdict']);
    $queues = $this->tool($desk, 'cockpit_check')['data']['queues'];
    self::assertIsArray($queues);
    self::assertSame([
      ['demo', '1 ticket is being worked over all projects, and the cockpit allows 1 at once.', NULL],
      ['held', 'The queue is held by desk (a seat): nothing starts until it is released.', NULL],
      ['other', '1 ticket is being worked over all projects, and the cockpit allows 1 at once.', NULL],
    ], array_map(static fn (mixed $queue): array => self::pick($queue, 'project', 'verdict', 'next'), $queues));
    self::assertSame($reached, self::dig($this->tool($desk, 'cockpit_check')['data'], 'over_all', 'stopped'));

    // No tool sets them: the manager's seat is refused by the cockpit's rule.
    self::assertTrue($this->tool($desk, 'queue_limits', ['project' => 'other', 'at_once' => 3])['error'] === FALSE, 'it still sets a project\'s own');
    try {
      $this->cockpit->queue->setOverAll(['at_once' => 9], $desk);
      self::fail('a manager\'s seat set the limits over all projects');
    }
    catch (CockpitError $refused) {
      self::assertSame(403, $refused->status);
    }
    self::assertSame(1, $this->cockpit->queue->overAllLimits()['at_once']);
  }

  /**
   * A wiki page is read whole, found as a document that is a wiki page.
   */
  public function testWikiPageIsReadWholeAndFoundAsWiki(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $whole = "---\ntitle: News listing\ntimestamp: 2026-12-01T09:30:00Z\nsources:\n  - hash: 3f2a9c51\n---\n# harbour_news\n\nNewest first by its lighthouse date.\n";
    $this->cockpit->knowledge->putDocument($one, 'docs/wiki/modules/news.md', $whole);
    $this->cockpit->knowledge->putDocument($one, 'AGENTS.md', "# Rules\n\nThe lighthouse is on every page.\n");
    $this->cockpit->knowledge->putDocument($one, 'droost/wiki/map.yml', "landmark: lighthouse\n");
    $this->cockpit->knowledge->add($one, 'fact', 'The lighthouse', 'The lighthouse is the logo.', '', 'agent');
    $this->cockpit->specs->save($one, 'lighthouse-page', 'Lighthouse page', 'A page about the lighthouse.', $this->manager());
    $agent = $this->agent($one);

    $read = $this->tool($agent, 'document_read', ['path' => 'docs/wiki/modules/news.md']);
    self::assertFalse($read['error'], $read['text']);
    self::assertSame($whole, $read['data']['body'], 'the block at its head included');

    $found = $this->tool($agent, 'knowledge_search', ['query' => 'lighthouse'])['data']['found'];
    self::assertIsArray($found);
    self::assertCount(5, $found);
    $hits = array_column(array_filter($found, static fn (mixed $hit): bool => is_array($hit) && ($hit['kind'] ?? NULL) === 'document'), NULL, 'path');
    self::assertSame(['document', 'docs/wiki/modules/news.md', 'News listing', TRUE], self::pick($hits['docs/wiki/modules/news.md'], 'kind', 'path', 'title', 'wiki'));
    self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', self::words(self::dig($hits, 'docs/wiki/modules/news.md', 'synced_at')));
    self::assertFalse(self::dig($hits, 'AGENTS.md', 'wiki'));
    self::assertFalse(self::dig($hits, 'droost/wiki/map.yml', 'wiki'));

    $wiki = $this->tool($agent, 'knowledge_search', ['query' => 'lighthouse', 'kind' => 'wiki'])['data']['found'];
    self::assertIsArray($wiki);
    self::assertSame(['docs/wiki/modules/news.md'], array_column($wiki, 'path'), 'wiki pages only: no entry, no spec, no other document');
    self::assertSame(['document'], array_column($wiki, 'kind'));
    $kinds = self::dig($this->rpc($agent, 'tools/list'), 'result', 'tools');
    self::assertIsArray($kinds);
    $search = array_column($kinds, NULL, 'name')['knowledge_search'];
    self::assertContains('wiki', (array) self::dig($search, 'inputSchema', 'properties', 'kind', 'enum'));

    // A seat bound to another project is refused when it names this one,
    // and searching its own finds none of this one's.
    foreach ([$this->agent($two, 'agent-two'), $this->manager('bound', $two)] as $outsider) {
      $asks = [
        ['knowledge_search', ['project' => 'one', 'query' => 'lighthouse', 'kind' => 'wiki']],
        ['document_read', ['project' => 'one', 'path' => 'docs/wiki/modules/news.md']],
      ];
      foreach ($asks as [$tool, $arguments]) {
        $refused = $this->tool($outsider, $tool, $arguments);
        self::assertTrue($refused['error'], $tool);
        self::assertSame(sprintf('the seat %s is not in the project one.', $outsider->name), $refused['text']);
      }
      self::assertSame([], $this->tool($outsider, 'knowledge_search', ['query' => 'lighthouse'])['data']['found']);
      self::assertTrue($this->tool($outsider, 'document_read', ['path' => 'docs/wiki/modules/news.md'])['error']);
    }

    // A page the project no longer has.
    $this->cockpit->knowledge->pruneDocuments($one, ['AGENTS.md']);
    $gone = $this->tool($agent, 'document_read', ['path' => 'docs/wiki/modules/news.md']);
    self::assertTrue($gone['error']);
    self::assertSame('the project has sent no document docs/wiki/modules/news.md.', $gone['text']);
    self::assertSame([], $this->tool($agent, 'knowledge_search', ['query' => 'lighthouse', 'kind' => 'wiki'])['data']['found']);
  }

}
