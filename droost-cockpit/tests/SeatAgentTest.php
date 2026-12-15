<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;

/**
 * Which agent a seat's supervisor starts, and a Codex session's page.
 */
final class SeatAgentTest extends CockpitTestCase {

  /**
   * A project with a ready ticket, and an agent's seat in it.
   *
   * @return array{project: int, seat: \Droost\Cockpit\Entity\Seat, token: string, desk: \Droost\Cockpit\Entity\Seat}
   *   The project, the agent's seat and its token, and a manager's seat.
   */
  private function scene(string $agent = Seat::CODEX): array {
    $project = $this->project();
    $desk = $this->manager();
    $made = $this->cockpit->seats->create('site-agent', Seat::AGENT, $project, 'laptop', $agent);
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug', 'The footer overlaps the content on phones.');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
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
   * A seat says which agent its supervisor starts: Claude Code, unless set.
   *
   * An admin chooses Codex as a seat is made or on its page, and the pages
   * and the supervisor's API say which.
   */
  public function testSeatSaysWhichAgentItsSupervisorStarts(): void {
    $project = $this->project();
    $plain = $this->agent($project, 'plain-agent');
    self::assertSame(Seat::CLAUDE_CODE, $plain->agent, 'a seat made without saying');
    self::assertSame(Seat::CLAUDE_CODE, $this->manager()->agent);
    // Every seat and session there was: the columns' default.
    foreach (['seats', 'agent_sessions'] as $table) {
      $default = $this->cockpit->unit->em->getConnection()->fetchOne(
        'SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, 'agent'],
      );
      self::assertContains($default, ['claude-code', "'claude-code'"], $table);
    }

    $codex = $this->cockpit->seats->create('codex-agent', Seat::AGENT, $project, '', Seat::CODEX);
    self::assertSame(Seat::CODEX, $codex['seat']->agent);
    $seat = self::body($this->request('GET', '/work-items/v1/seat', $codex['token']));
    self::assertSame(['codex-agent', 'agent', 'codex'], self::pick(self::dig($seat, 'seat'), 'name', 'role', 'agent'));
    $plainToken = $this->cockpit->seats->rotate('plain-agent');
    self::assertSame('claude-code', self::dig(self::body($this->request('GET', '/work-items/v1/seat', $plainToken)), 'seat', 'agent'));

    // The queue says it with no ticket, and with one.
    $none = self::body($this->request('POST', '/work-items/v1/queue/next', $codex['token'], []));
    self::assertSame([NULL, 'codex'], self::pick($none, 'ticket', 'agent'));
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug', 'The footer overlaps the content on phones.');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', new Operator());
    $given = self::body($this->request('POST', '/work-items/v1/queue/next', $codex['token'], ['session' => ['cwd' => '/work/site']]));
    self::assertSame('TICKET-1', self::dig($given, 'ticket', 'id'));
    self::assertSame(['codex', 'codex'], [self::dig($given, 'agent'), self::dig($given, 'session', 'agent')]);
    $listed = array_column($this->cockpit->seats->list(), 'agent', 'name');
    self::assertSame(['codex-agent' => 'codex', 'desk' => NULL, 'plain-agent' => 'claude-code'], $listed);

    // The pages show it, and an admin chooses it as a seat is made.
    $this->browser->loginUser($this->person('admin', 'Ada', TRUE));
    $this->browser->request('GET', '/agents');
    $row = fn (string $name): string => trim(preg_replace('/\s+/', ' ', $this->browser->getCrawler()->filterXPath(sprintf('//tr[td/a[.="%s"]]', $name))->text()) ?? '');
    self::assertStringContainsString('agent Codex demo', $row('codex-agent'));
    self::assertStringContainsString('agent Claude Code demo', $row('plain-agent'));
    self::assertStringContainsString('manager — every project', $row('desk'));
    $this->browser->request('GET', '/agents/codex-agent');
    self::assertSelectorTextContains('#seat-agent', 'Codex');
    self::assertSelectorTextContains('.page-subtitle', 'its supervisor starts Codex');
    $this->browser->request('GET', '/agents/new');
    $this->browser->submitForm('Make the seat', [
      'name' => 'form-agent',
      'role' => 'agent',
      'project' => 'demo',
      'agent' => 'codex',
    ]);
    self::assertResponseIsSuccessful();
    self::assertSame(Seat::CODEX, $this->cockpit->seats->byName('form-agent')?->agent);

    // And changes it on the seat's page.
    $this->browser->request('GET', '/agents/plain-agent');
    $this->browser->submitForm('Change', ['agent' => 'codex']);
    self::assertResponseRedirects('/agents/plain-agent');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash', 'The seat plain-agent\'s supervisor starts Codex from its next ticket.');
    self::assertSelectorTextContains('#seat-agent', 'Codex');
    self::assertSame(Seat::CODEX, $this->cockpit->seats->byName('plain-agent')?->agent);
  }

  /**
   * Changing a seat's agent is refused, with why, but to an admin at rest.
   *
   * It is an admin's, for an agent's seat that is not at work, and no tool
   * does it.
   */
  public function testChangingAgentIsRefusedWithWhy(): void {
    ['project' => $project, 'seat' => $seat, 'desk' => $desk] = $this->scene(Seat::CLAUDE_CODE);
    $member = $this->member('pat', 'Pat');
    $admin = $this->person('admin', 'Ada', TRUE);

    self::assertSame('403 only an admin chooses which agent a seat\'s supervisor starts.', self::refusal(fn () => $this->cockpit->seats->setAgent('site-agent', 'codex', $member)));
    self::assertSame('403 only an admin chooses which agent a seat\'s supervisor starts.', self::refusal(fn () => $this->cockpit->seats->setAgent('site-agent', 'codex', $desk)));
    self::assertSame('400 the seat desk is a manager\'s: it is a person\'s desktop app and hosts no agent.', self::refusal(fn () => $this->cockpit->seats->setAgent('desk', 'codex', $admin)));
    self::assertSame('400 a seat\'s agent is claude-code or codex, not "aider".', self::refusal(fn () => $this->cockpit->seats->setAgent('site-agent', 'aider', $admin)));
    self::assertStringStartsWith('400 a manager\'s seat is a person\'s desktop app and hosts no agent', self::refusal(fn () => $this->cockpit->seats->create('desk-2', Seat::MANAGER, NULL, '', Seat::CODEX)));
    self::assertSame('400 a seat\'s agent is claude-code or codex, not "aider".', self::refusal(fn () => $this->cockpit->seats->create('other', Seat::AGENT, $project, '', 'aider')));

    // While its session is open, and while it holds a ticket in progress.
    $given = $this->cockpit->queue->next($seat, ['session' => ['cwd' => '/work/site']]);
    $id = self::whole(self::dig($given, 'session', 'id'));
    self::assertSame(sprintf('409 the seat site-agent hosts session %d, which is open: stop it on its page first.', $id), self::refusal(fn () => $this->cockpit->seats->setAgent('site-agent', 'codex', $admin)));
    $this->cockpit->sessions->command($id, 'stop', [], $admin);
    $this->cockpit->tickets->move($project, 'TICKET-1', 'in_progress', $desk);
    self::assertSame('409 the seat site-agent holds TICKET-1 in progress: move it on, or back to the queue, first.', self::refusal(fn () => $this->cockpit->seats->setAgent('site-agent', 'codex', $admin)));
    self::assertSame(Seat::CLAUDE_CODE, $this->cockpit->seats->byName('site-agent')?->agent, 'nothing refused changed it');

    // On the page: refused to a person who is not an admin, and said to one.
    $this->browser->loginUser($member);
    $this->browser->request('GET', '/agents/site-agent');
    self::assertSelectorNotExists('form[action="/agents/site-agent/agent"]');
    $this->browser->request('POST', '/agents/site-agent/agent', ['agent' => 'codex']);
    self::assertResponseStatusCodeSame(403);
    $this->browser->loginUser($admin);
    $this->browser->request('GET', '/agents/site-agent');
    $this->browser->submitForm('Change', ['agent' => 'codex']);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash', 'The seat site-agent holds TICKET-1 in progress: move it on, or back to the queue, first.');

    // Back in the queue, the seat is at rest and the change holds.
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', new Operator());
    self::assertSame(Seat::CODEX, $this->cockpit->seats->setAgent('site-agent', 'codex', new Operator())->agent);

    // No MCP tool takes an agent.
    foreach (['desk', 'site-agent'] as $name) {
      $caller = $this->cockpit->seats->byName($name);
      self::assertNotNull($caller);
      $listed = self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $caller);
      self::assertIsArray($listed);
      $tools = self::dig($listed, 'result', 'tools');
      self::assertIsArray($tools);
      foreach ($tools as $tool) {
        self::assertIsArray($tool);
        $properties = self::dig($tool, 'inputSchema', 'properties');
        self::assertArrayNotHasKey('agent', is_array($properties) ? $properties : [], self::words($tool['name']));
      }
    }
  }

  /**
   * A Codex session's page says its agent, cost, modes and what does not hold.
   */
  public function testCodexSessionsPageSaysWhatHoldsForIt(): void {
    ['project' => $project, 'seat' => $seat, 'desk' => $desk] = $this->scene();
    $this->cockpit->queue->setLimits($this->cockpit->projects->entity($project), ['run_budget_usd' => 3.0], new Operator());
    $given = $this->cockpit->queue->next($seat, ['session' => ['cwd' => '/work/site', 'permission_mode' => 'auto']]);
    $id = self::whole(self::dig($given, 'session', 'id'));
    self::assertSame(['codex', NULL], self::pick(self::dig($given, 'session'), 'agent', 'budget_usd'), 'no limit in dollars holds for it');
    self::assertSame(3.0, self::dig($given, 'run_budget_usd'));
    self::assertSame('codex', self::dig($this->tool($desk, 'session_get', ['session' => $id]), 'agent'));

    // What it costs is not known, and nothing the supervisor says counts it.
    $this->cockpit->sessions->sync($seat, $id, [
      'status' => 'running',
      'cost_usd' => 4.5,
      'narrator_cost_usd' => 0.002,
      'permission_mode' => 'acceptEdits',
    ]);
    $session = $this->cockpit->sessions->entity($id);
    self::assertSame([0.0, 0.002, 'auto'], [$session->costUsd, $session->narratorCostUsd, $session->permissionMode]);
    self::assertSame(0.0, $this->cockpit->queue->spentToday($this->cockpit->projects->entity($project)), 'it adds nothing to a day\'s cost');

    // acceptEdits is refused: by the rule, the tool and the page.
    $person = $this->member();
    $words = '400 a Codex session runs in auto or default: acceptEdits has no match in Codex, whose sandbox already lets it change files in its folder without asking.';
    self::assertSame($words, self::refusal(fn () => $this->cockpit->sessions->command($id, 'mode', ['mode' => 'acceptEdits'], $person)));
    $byTool = $this->tool($desk, 'session_command', ['session' => $id, 'type' => 'mode', 'mode' => 'acceptEdits']);
    self::assertTrue($byTool['error']);
    self::assertStringContainsString('acceptEdits has no match in Codex', self::words($byTool['text'] ?? NULL));
    $this->cockpit->sessions->command($id, 'mode', ['mode' => 'default'], $person);

    $this->browser->loginUser($person);
    $this->browser->request('GET', '/sessions/' . $id);
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('#session-agent', 'Codex');
    self::assertSelectorTextContains('#session-cost', 'Not known: Codex reports tokens, not dollars');
    $modes = $this->browser->getCrawler()->filter('#mode option')->each(static fn ($option): string => (string) $option->attr('value'));
    self::assertSame(['auto', 'default'], $modes);
    $lines = $this->browser->getCrawler()->filter('#not-for-codex li')->each(static fn ($li): string => trim($li->text()));
    self::assertSame([
      'The supervisor\'s refusal of a gate run with nothing changed: it sees a Codex command only once it has run, unless Codex asks first.',
      'A droost human-led hold released by a click: droost takes that answer from Claude Code\'s dialog or a person\'s terminal, not from Codex.',
    ], $lines);
    // A page sent from elsewhere, with a mode the page does not offer.
    $this->browser->request('POST', '/sessions/' . $id . '/command', [
      '_token' => $this->browser->getCrawler()->filter('input[name="_token"]')->first()->attr('value'),
      'type' => 'mode',
      'mode' => 'acceptEdits',
    ]);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash', 'A Codex session runs in auto or default');
    $asked = array_map(static fn (array $command): mixed => $command['mode'] ?? NULL, $this->cockpit->sessions->sync($seat, $id, [])['commands']);
    self::assertSame(['default'], $asked, 'only the mode it may run in reaches the supervisor');

    // The Queue page says a Codex session's cost is not counted.
    $this->browser->request('GET', '/p/demo/queue');
    self::assertSelectorTextContains('.page-body', 'A supervised Codex session\'s cost is not counted, since Codex reports tokens, not dollars');

    // A Codex seat cannot open a session in acceptEdits.
    self::assertSame($words, self::refusal(fn () => $this->cockpit->sessions->open($seat, ['permission_mode' => 'acceptEdits'])));
  }

  /**
   * A Claude Code session's page is as it was.
   */
  public function testClaudeCodeSessionsPageSaysNoneOfIt(): void {
    ['project' => $project, 'seat' => $seat] = $this->scene(Seat::CLAUDE_CODE);
    $this->cockpit->queue->setLimits($this->cockpit->projects->entity($project), ['run_budget_usd' => 3.0], new Operator());
    $given = $this->cockpit->queue->next($seat, ['session' => ['cwd' => '/work/site']]);
    $id = self::whole(self::dig($given, 'session', 'id'));
    self::assertSame(['claude-code', 3.0], self::pick(self::dig($given, 'session'), 'agent', 'budget_usd'));
    $this->cockpit->sessions->sync($seat, $id, ['status' => 'running', 'cost_usd' => 1.25]);
    self::assertSame(1.25, $this->cockpit->queue->spentToday($this->cockpit->projects->entity($project)));

    $this->browser->loginUser($this->member());
    $this->browser->request('GET', '/sessions/' . $id);
    self::assertSelectorTextContains('#session-agent', 'Claude Code');
    self::assertSelectorTextContains('#session-cost', '$1.25 of $3.00');
    self::assertSelectorNotExists('#not-for-codex');
    self::assertSame(['auto', 'default', 'acceptEdits'], $this->browser->getCrawler()->filter('#mode option')->each(static fn ($option): string => (string) $option->attr('value')));
    self::assertStringNotContainsString('gate run with nothing changed', $this->browser->getCrawler()->filter('.page-body')->text());
  }

  /**
   * A Codex session's question meets the record as a Claude Code session's.
   *
   * The same question is answered from the record; a near one is offered
   * the answer.
   */
  public function testCodexSessionsQuestionMeetsTheRecord(): void {
    ['project' => $project, 'seat' => $seat] = $this->scene();
    $person = $this->member();
    $given = $this->cockpit->queue->next($seat, ['session' => ['cwd' => '/work/site']]);
    $id = self::whole(self::dig($given, 'session', 'id'));
    $this->cockpit->answers->save($this->cockpit->projects->entity($project), 'Which theme do the new pages use?', 'Olivero', $person);
    $ask = fn (string $question): array => $this->cockpit->sessions->request($seat, $id, [
      'kind' => 'question',
      'questions' => [['question' => $question, 'options' => [['label' => 'Olivero'], ['label' => 'Claro']]]],
    ]);

    $same = $ask('Which theme do the new pages use?');
    self::assertSame(['answered', ['Olivero'], TRUE], self::pick($same, 'status', 'answers', 'from_record'));
    $near = $ask('Which theme should the new pages use?');
    self::assertSame('open', $near['status']);
    self::assertSame('Olivero', self::dig($near, 'offers', 0, 'answer'));
  }

}
