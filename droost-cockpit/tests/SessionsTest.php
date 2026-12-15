<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Sessions;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;

/**
 * Agent sessions: what a supervisor syncs, and what waits on a person.
 */
final class SessionsTest extends CockpitTestCase {

  /**
   * A project with a ready ticket its agent seat holds.
   *
   * @return array{project: int, token: string, agent: \Droost\Cockpit\Entity\Seat, desk: \Droost\Cockpit\Entity\Seat}
   *   The project's id, the agent seat's token, and the two seats.
   */
  private function scene(): array {
    $project = $this->project();
    $desk = $this->manager();
    $made = $this->cockpit->seats->create('agent', Seat::AGENT, $project, 'claude-code');
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $this->cockpit->tickets->assign($project, 'TICKET-1', $made['seat'], $desk);
    return ['project' => $project, 'token' => $made['token'], 'agent' => $made['seat'], 'desk' => $desk];
  }

  /**
   * One request to the supervisor's API, answered as an array.
   *
   * @param string $token
   *   The seat's token.
   * @param string $method
   *   The HTTP method.
   * @param string $path
   *   The path under /work-items/v1.
   * @param array<string, mixed> $body
   *   The body.
   *
   * @return array{0: int, 1: array<string, mixed>}
   *   The status and the decoded body.
   */
  private function api(string $token, string $method, string $path, array $body = []): array {
    $answer = $this->request($method, '/work-items/v1' . $path, $token, $body === [] ? NULL : $body);
    return [$answer->status, self::body($answer)];
  }

  /**
   * A person's answer reaches the supervisor once, word for word.
   */
  public function testPersonsAnswerReachesSupervisor(): void {
    $scene = $this->scene();
    $person = $this->member();
    $token = $scene['token'];

    [$status, $opened] = $this->api($token, 'POST', '/sessions', [
      'ticket' => 'TICKET-1',
      'cwd' => '/work/site',
      'host' => 'studio.local',
    ]);
    self::assertSame([201, 'starting', 'auto'], [
      $status,
      self::dig($opened, 'session', 'status'),
      self::dig($opened, 'session', 'permission_mode'),
    ]);
    $id = self::whole(self::dig($opened, 'session', 'id'));

    $asked = 'Should the footer stop being fixed on mobile only, or everywhere?';
    [$status, $raised] = $this->api($token, 'POST', '/sessions/' . $id . '/requests', [
      'kind' => 'question',
      'questions' => [
        [
          'question' => $asked,
          'header' => 'Footer',
          'options' => [['label' => 'Mobile only'], ['label' => 'Everywhere']],
        ],
      ],
    ]);
    $request = self::whole(self::dig($raised, 'request', 'id'));
    self::assertSame([201, 'waiting'], [$status, $this->cockpit->sessions->entity($id)->status]);
    self::assertSame($asked, $this->cockpit->sessions->waiting()[0]->questions[0]['question'] ?? NULL, 'the question is kept as the agent asked it');

    [, $nothing] = $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'waiting']);
    self::assertSame([], $nothing['answers'], 'nothing to take until a person answers');

    $this->cockpit->sessions->answer($request, ['answers' => ['Everywhere, and "pad" the content $(now)']], $person);
    [, $synced] = $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'waiting']);
    self::assertSame([[
      'request' => $request,
      'kind' => 'question',
      'answers' => ['Everywhere, and "pad" the content $(now)'],
      'by' => 'Chad',
      'by_person' => TRUE,
      'from_record' => FALSE,
    ],
    ], $synced['answers']);

    [, $again] = $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'running']);
    self::assertCount(1, (array) $again['answers'], 'it is sent again until the supervisor says it took it');
    [, $taken] = $this->api($token, 'POST', '/sessions/' . $id . '/sync', [
      'status' => 'running',
      'ack_answers' => [$request],
    ]);
    self::assertSame([], $taken['answers']);
    self::assertSame(1, $this->cockpit->sessions->entity($id)->interventions);
  }

  /**
   * Told to, the cockpit takes an answer from a person signed in alone.
   */
  public function testOnlyPersonAnswersWhenCockpitSaysSo(): void {
    $scene = $this->scene();
    $token = $scene['token'];
    [, $opened] = $this->api($token, 'POST', '/sessions', ['ticket' => 'TICKET-1']);
    $id = self::whole(self::dig($opened, 'session', 'id'));
    [, $raised] = $this->api($token, 'POST', '/sessions/' . $id . '/requests', [
      'kind' => 'approval',
      'tool' => 'Bash',
      'summary' => 'ddev drush updatedb -y',
    ]);
    $request = self::whole(self::dig($raised, 'request', 'id'));
    $strict = new Sessions($this->cockpit->unit, $this->cockpit->answers, TRUE, 20);

    foreach ([$scene['desk'], $scene['agent']] as $seat) {
      try {
        $strict->answer($request, ['decision' => 'allow'], $seat);
        self::fail('a seat does not answer for the human');
      }
      catch (CockpitError $refused) {
        self::assertSame(403, $refused->status);
      }
    }
    self::assertSame('open', $this->cockpit->sessions->requestEntity($request)->status);

    $answered = $strict->answer($request, [
      'decision' => 'deny',
      'message' => 'Not on the shared database.',
    ], $this->member());
    self::assertSame(['deny', 'Not on the shared database.', TRUE], [
      $answered['decision'],
      $answered['message'],
      $answered['by_person'],
    ]);
    [, $synced] = $this->api($token, 'POST', '/sessions/' . $id . '/sync');
    self::assertSame(['deny', 'Not on the shared database.'], [
      self::dig($synced, 'answers', 0, 'decision'),
      self::dig($synced, 'answers', 0, 'message'),
    ]);

    try {
      $this->cockpit->sessions->answer($request, ['decision' => 'allow'], $this->member('second', 'Second'));
      self::fail('a request is answered once');
    }
    catch (CockpitError $refused) {
      self::assertSame(409, $refused->status);
    }
  }

  /**
   * A person's desktop app gives their answer; an agent's seat never does.
   */
  public function testAgentsSeatNeverAnswers(): void {
    $scene = $this->scene();
    [, $opened] = $this->api($scene['token'], 'POST', '/sessions', ['ticket' => 'TICKET-1']);
    $id = self::whole(self::dig($opened, 'session', 'id'));
    [, $raised] = $this->api($scene['token'], 'POST', '/sessions/' . $id . '/requests', [
      'kind' => 'approval',
      'tool' => 'Bash',
    ]);
    $request = self::whole(self::dig($raised, 'request', 'id'));
    $open = $this->cockpit->sessions;

    try {
      $open->answer($request, ['decision' => 'allow'], $scene['agent']);
      self::fail('an agent\'s seat does not approve its own step');
    }
    catch (CockpitError $refused) {
      self::assertSame(403, $refused->status);
    }
    $answered = $open->answer($request, ['decision' => 'allow'], $scene['desk']);
    self::assertSame(['allow', 'desk', FALSE], [$answered['decision'], $answered['answered_by'], $answered['by_person']], 'and it is kept that a seat gave it');
  }

  /**
   * What a person asks of a session waits for its supervisor, in order.
   */
  public function testCommandsWaitForSupervisor(): void {
    $scene = $this->scene();
    $person = $this->member();
    $token = $scene['token'];
    [, $opened] = $this->api($token, 'POST', '/sessions', ['ticket' => 'TICKET-1']);
    $id = self::whole(self::dig($opened, 'session', 'id'));
    $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'running']);

    $this->cockpit->sessions->command($id, 'message', ['text' => 'Use the card component.'], $person);
    $this->cockpit->sessions->command($id, 'mode', ['mode' => 'default'], $person);
    foreach ([['mode', ['mode' => 'bypassPermissions']], ['message', ['text' => ' ']], ['resume', []]] as [
      $type,
      $payload,
    ]) {
      try {
        $this->cockpit->sessions->command($id, $type, $payload, $person);
        self::fail($type . ' is refused');
      }
      catch (CockpitError $refused) {
        self::assertContains($refused->status, [400, 409]);
      }
    }
    try {
      $this->cockpit->sessions->command($id, 'stop', [], $scene['agent']);
      self::fail('an agent\'s seat does not steer a session');
    }
    catch (CockpitError $refused) {
      self::assertSame(403, $refused->status);
    }

    [, $synced] = $this->api($token, 'POST', '/sessions/' . $id . '/sync');
    $commands = (array) $synced['commands'];
    self::assertSame(['message', 'mode'], array_column($commands, 'type'));
    self::assertSame(['Use the card component.', 'default'], [
      self::dig($commands, 0, 'text'),
      self::dig($commands, 1, 'mode'),
    ]);
    [, $acked] = $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['ack_commands' => array_column($commands, 'id')]);
    self::assertSame([], $acked['commands']);

    // Stopped by a person, the session is over whatever its supervisor says.
    $this->api($token, 'POST', '/sessions/' . $id . '/requests', ['kind' => 'approval', 'tool' => 'Bash']);
    $this->cockpit->sessions->command($id, 'stop', [], $person);
    self::assertSame([], $this->cockpit->sessions->waiting(), 'what it had open is withdrawn');
    [$status] = $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'running']);
    self::assertSame(409, $status);
    [$status] = $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'stopped']);
    self::assertSame(200, $status);
  }

  /**
   * The record keeps short lines, and never a tool call's input.
   */
  public function testRecordKeepsLinesNotInputs(): void {
    $scene = $this->scene();
    $token = $scene['token'];
    [, $opened] = $this->api($token, 'POST', '/sessions', ['ticket' => 'TICKET-1']);
    $id = self::whole(self::dig($opened, 'session', 'id'));

    $this->api($token, 'POST', '/sessions/' . $id . '/sync', [
      'status' => 'running',
      'session_id' => '0f3c-1',
      'cost_usd' => 1.5,
      'turns' => 12,
      'last_text' => 'Running the test gate.',
      'events' => [
        [
          'type' => 'tool',
          'at' => '2026-11-23T02:10:00Z',
          'summary' => 'Bash droost workflow:run',
          'input' => ['command' => 'export TOKEN=hunter2'],
        ],
        ['type' => 'tool', 'at' => 'x', 'summary' => str_repeat('a', 900)],
        ['type' => 'made-up', 'summary' => 'not a kind the cockpit has'],
        ['type' => 'person', 'summary' => 'a supervisor cannot write as a person'],
      ],
      'journal' => [['kind' => 'problem', 'at' => 'x', 'plain' => 'The test gate failed on the pager.']],
      'report' => ['headline' => 'Built and in review.', 'markdown' => '# Run report'],
    ]);

    $session = $this->cockpit->sessions->entity($id);
    self::assertSame(['running', '0f3c-1', 1.5, 12, 'Built and in review.'], [
      $session->status,
      $session->agentSessionId,
      $session->costUsd,
      $session->turns,
      $session->headline,
    ]);
    $events = $this->cockpit->sessions->entries($session, 'event');
    self::assertSame(['Bash droost workflow:run', 500], [$events[0]->body, mb_strlen($events[1]->body)]);
    self::assertCount(2, $events);
    self::assertEquals(0, $this->cockpit->unit->em->getConnection()->fetchOne("SELECT COUNT(*) FROM session_entries WHERE body LIKE '%hunter2%'"), 'nothing of a tool call\'s input is kept');
    self::assertSame('The test gate failed on the pager.', $this->cockpit->sessions->entries($session, 'journal')[0]->body);
  }

  /**
   * A session is a seat's own, for a ticket it holds, in a mode that asks.
   */
  public function testSessionIsSeatsOwn(): void {
    $scene = $this->scene();
    $other = $this->token('other', Seat::AGENT, $scene['project']);
    [, $opened] = $this->api($scene['token'], 'POST', '/sessions', ['ticket' => 'TICKET-1']);
    $id = self::whole(self::dig($opened, 'session', 'id'));

    self::assertSame(404, $this->api($other, 'POST', '/sessions/' . $id . '/sync')[0]);
    self::assertSame(403, $this->api($other, 'POST', '/sessions', ['ticket' => 'TICKET-1'])[0]);
    self::assertSame(400, $this->api($scene['token'], 'POST', '/sessions', ['permission_mode' => 'bypassPermissions'])[0]);
    self::assertSame(401, $this->api('', 'POST', '/sessions/' . $id . '/sync')[0]);
    [, $own] = $this->api($scene['token'], 'GET', '/sessions?status=open');
    self::assertSame([$id], array_column((array) $own['sessions'], 'id'));
    self::assertSame([], self::dig($this->api($other, 'GET', '/sessions?status=open'), 1, 'sessions'));
  }

  /**
   * An offered answer is shown beside its question and given by its button.
   */
  public function testOfferIsShownAndGivenOnPages(): void {
    $scene = $this->scene();
    $token = $scene['token'];
    $person = $this->member();
    $offered = $this->cockpit->answers->save($this->cockpit->projects->entity($scene['project']), 'Which theme do the new pages use?', 'Olivero', $person);
    [, $opened] = $this->api($token, 'POST', '/sessions', ['ticket' => 'TICKET-1', 'title' => 'TICKET-1 Fix the footer']);
    $id = self::whole(self::dig($opened, 'session', 'id'));
    $ask = function (array $questions) use ($token, $id): int {
      [, $raised] = $this->api($token, 'POST', '/sessions/' . $id . '/requests', [
        'kind' => 'question',
        'questions' => $questions,
      ]);
      return self::whole(self::dig($raised, 'request', 'id'));
    };
    $near = $ask([[
      'question' => 'Which theme should the new landing pages use?',
      'options' => [['label' => 'Olivero'], ['label' => 'Claro']],
    ],
    ]);
    $two = $ask([['question' => 'What theme do the new pages use?'], ['question' => 'Which menu goes on top?']]);
    $bare = $ask([['question' => 'Which menu goes on top?']]);
    $this->browser->loginUser($person);

    foreach (['/questions', '/sessions/' . $id] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful();
      self::assertSelectorTextContains('#request-' . $near . ' .offer__question', 'Which theme do the new pages use?');
      self::assertSelectorTextContains('#request-' . $near . ' .offer__answer', 'Olivero');
      self::assertSelectorTextContains('#request-' . $near . ' .offer', 'recorded by Chad');
      self::assertSelectorTextSame('#request-' . $near . ' .offer__word', 'landing');
      self::assertSelectorTextContains('#request-' . $near . ' .offer__words', 'Only in this question: landing');
      self::assertSelectorTextContains('#request-' . $near . ' button[name="give"]', 'Give the answer on record');
      self::assertSelectorNotExists('#request-' . $near . ' input[checked]', 'no option is chosen beforehand');
      self::assertSelectorTextContains('#request-' . $two . ' .offer__words', 'The two differ only in small words and punctuation.');
      self::assertSelectorCount(1, '#request-' . $two . ' .offer', 'one offer for one of its two questions');
      self::assertSelectorNotExists('#request-' . $two . ' button[name="give"]', 'and no button, since the other has none');
      self::assertSelectorNotExists('#request-' . $bare . ' .offer');
      self::assertSelectorNotExists('#request-' . $bare . ' button[name="give"]');
    }

    $this->browser->request('GET', '/questions');
    $this->browser->submitForm('Give the answer on record');
    self::assertResponseRedirects('/questions');
    [, $synced] = $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'waiting']);
    self::assertSame([$near, ['Olivero'], 'Chad', TRUE, FALSE], [
      self::dig($synced, 'answers', 0, 'request'),
      self::dig($synced, 'answers', 0, 'answers'),
      self::dig($synced, 'answers', 0, 'by'),
      self::dig($synced, 'answers', 0, 'by_person'),
      self::dig($synced, 'answers', 0, 'from_record'),
    ]);
    $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'waiting', 'ack_answers' => [$near]]);
    self::assertSame(1, $this->cockpit->sessions->entity($id)->interventions, 'a person stepped in');
    // A page's request leaves the entities it saw behind: read it afresh.
    $counts = function () use ($offered): array {
      $row = $this->cockpit->unit->em->getConnection()->fetchAssociative('SELECT offer_taken, offer_taken_wrong, retired_at FROM recorded_answers WHERE id = ?', [$offered->id]);
      return [
        self::whole(self::dig($row, 'offer_taken')),
        self::whole(self::dig($row, 'offer_taken_wrong')),
        self::dig($row, 'retired_at'),
      ];
    };
    self::assertSame([1, 0, NULL], $counts());
    self::assertSame(1, $this->rows('recorded_answers'));

    $this->browser->request('GET', '/sessions/' . $id);
    self::assertSelectorTextContains('aside', 'gave the answer on record');
    self::assertSelectorTextContains('.page-body', 'Chad answered: Olivero (the answer on record it was offered)');
    $this->browser->submitForm('Overrule', ['right' => 'Claro']);
    self::assertResponseRedirects('/sessions/' . $id);
    self::assertSame([1, 1, NULL], $counts(), 'counted as taken and wrong, and still on record');
    $this->browser->request('GET', '/sessions/' . $id);
    self::assertSelectorTextContains('aside', 'overruled');

    $this->browser->request('GET', '/questions/record');
    self::assertSelectorTextContains('#record', 'taken 1 · turned down 0 · wrong 1');
    self::assertSelectorTextContains('.page-body', 'the answer is offered to you beside it');
  }

  /**
   * A person answers, approves and steers a session on the cockpit's pages.
   */
  public function testPersonAnswersAndSteersOnPages(): void {
    $scene = $this->scene();
    $token = $scene['token'];
    [, $opened] = $this->api($token, 'POST', '/sessions', [
      'ticket' => 'TICKET-1',
      'title' => 'TICKET-1 Fix the footer',
      'host' => 'studio.local',
    ]);
    $id = self::whole(self::dig($opened, 'session', 'id'));
    $this->api($token, 'POST', '/sessions/' . $id . '/requests', [
      'kind' => 'question',
      'questions' => [[
        'question' => 'Approve this plan?',
        'options' => [['label' => 'Approve', 'description' => 'Build it as planned.'], ['label' => 'Not yet']],
      ],
      ],
    ]);
    $this->browser->loginUser($this->member());

    $this->browser->request('GET', '/questions');
    self::assertSelectorTextContains('.question', 'Approve this plan?');
    self::assertSelectorTextContains('.nav__count', '1');
    $this->browser->submitForm('Answer', ['answers[0]' => 'Approve']);
    self::assertResponseRedirects('/questions');
    [, $synced] = $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'waiting']);
    self::assertSame([['Approve'], 'Chad', TRUE], [
      self::dig($synced, 'answers', 0, 'answers'),
      self::dig($synced, 'answers', 0, 'by'),
      self::dig($synced, 'answers', 0, 'by_person'),
    ]);
    $this->api($token, 'POST', '/sessions/' . $id . '/sync', [
      'status' => 'running',
      'ack_answers' => [self::dig($synced, 'answers', 0, 'request')],
    ]);

    // An approval, denied with a word to the agent, from the session's page.
    $this->api($token, 'POST', '/sessions/' . $id . '/requests', [
      'kind' => 'approval',
      'tool' => 'Bash',
      'title' => 'Run a database update',
      'summary' => 'ddev drush updatedb -y',
    ]);
    $this->browser->request('GET', '/sessions/' . $id);
    self::assertSelectorTextContains('.question', 'ddev drush updatedb -y');
    $this->browser->submitForm('Deny', ['message' => 'Not today.']);
    self::assertResponseRedirects('/sessions/' . $id);
    [, $synced] = $this->api($token, 'POST', '/sessions/' . $id . '/sync');
    self::assertSame(['deny', 'Not today.'], [
      self::dig($synced, 'answers', 0, 'decision'),
      self::dig($synced, 'answers', 0, 'message'),
    ]);
    $this->api($token, 'POST', '/sessions/' . $id . '/sync', [
      'status' => 'running',
      'ack_answers' => [self::dig($synced, 'answers', 0, 'request')],
    ]);

    // Pause it, see how to work in it by hand, and hand it back.
    $this->browser->request('GET', '/sessions/' . $id);
    $this->browser->submitForm('Pause');
    [, $synced] = $this->api($token, 'POST', '/sessions/' . $id . '/sync');
    self::assertSame('pause', self::dig($synced, 'commands', 0, 'type'));
    $this->api($token, 'POST', '/sessions/' . $id . '/sync', [
      'status' => 'paused',
      'break_glass' => 'cd /work/site && claude --resume 0f3c-1',
      'ack_commands' => [self::dig($synced, 'commands', 0, 'id')],
    ]);
    $this->browser->request('GET', '/sessions/' . $id);
    self::assertSelectorTextContains('#break-glass', 'cd /work/site && claude --resume 0f3c-1');
    $this->browser->submitForm('Hand it back', ['text' => 'Fixed the migration by hand.']);
    [, $synced] = $this->api($token, 'POST', '/sessions/' . $id . '/sync');
    self::assertSame(['resume', 'Fixed the migration by hand.'], [
      self::dig($synced, 'commands', 0, 'type'),
      self::dig($synced, 'commands', 0, 'text'),
    ]);

    foreach (['/', '/agents', '/agents/agent', '/p/demo/tickets/TICKET-1', '/sessions/' . $id] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
    }
    self::assertSelectorTextContains('.page-body', 'A person stepped in');
    $this->browser->request('GET', '/sessions/999');
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * A sync that says where the session works changes where the cockpit says.
   */
  public function testSyncSaysWhereSessionWorks(): void {
    $scene = $this->scene();
    $token = $scene['token'];
    [, $opened] = $this->api($token, 'POST', '/sessions', [
      'ticket' => 'TICKET-1',
      'title' => 'TICKET-1 Fix the footer',
      'cwd' => '/work/site',
      'host' => 'studio.local',
    ]);
    $id = self::whole(self::dig($opened, 'session', 'id'));
    $worktree = '/work/site/.worktrees/TICKET-1';
    $this->browser->loginUser($this->member());
    $where = function () use ($token, $id, $scene): array {
      [, $listed] = $this->api($token, 'GET', '/sessions');
      $got = self::service(Server::class)->handle([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'session_get', 'arguments' => ['session' => $id]],
      ], $scene['desk']);
      $read = json_decode(self::words(self::dig($got, 'result', 'content', 0, 'text')), TRUE);
      $this->browser->request('GET', '/sessions/' . $id);
      self::assertResponseIsSuccessful();
      return [
        self::dig($listed, 'sessions', 0, 'cwd'),
        self::dig($read, 'cwd'),
        trim($this->browser->getCrawler()->filterXPath('//dt[.="Works in"]/following-sibling::dd[1]')->text()),
      ];
    };
    self::assertSame(['/work/site', '/work/site', '/work/site'], $where());

    [$status, $synced] = $this->api($token, 'POST', '/sessions/' . $id . '/sync', [
      'status' => 'running',
      'cwd' => $worktree,
    ]);
    self::assertSame(200, $status);
    self::assertSame($worktree, self::dig($synced, 'session', 'cwd'));
    self::assertSame([$worktree, $worktree, $worktree], $where());

    // A sync without one, or with nothing in it, leaves it as it was.
    $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'idle']);
    $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['status' => 'idle', 'cwd' => '  ']);
    self::assertSame([$worktree, $worktree, $worktree], $where());

    // As long as open() allows, and no longer.
    $this->api($token, 'POST', '/sessions/' . $id . '/sync', ['cwd' => '/' . str_repeat('a', 600)]);
    self::assertSame(500, mb_strlen(self::words(self::dig($where(), 0))));
  }

}
