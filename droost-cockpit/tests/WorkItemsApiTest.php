<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\Seat;

/**
 * The API at `/work-items/v1`.
 *
 * It is tested as droost/workflow's docs/cockpit-provider-api.md has it.
 */
final class WorkItemsApiTest extends CockpitTestCase {

  private const BASE = '/work-items/v1';

  /**
   * No token and an unknown token are 401; an unknown route is 404 first.
   */
  public function testAnUnknownTokenIsRefused(): void {
    $this->project();
    self::assertSame(401, $this->request('GET', self::BASE . '/items')->status);
    self::assertSame(401, $this->request('GET', self::BASE . '/items', str_repeat('a', 64))->status);
    self::assertSame(404, $this->request('GET', self::BASE . '/nothing')->status);
    self::assertSame(404, $this->request('DELETE', self::BASE . '/items/TICKET-1')->status);
    self::assertSame('Bearer', $this->request('GET', self::BASE . '/items')->headers['WWW-Authenticate'] ?? NULL);
  }

  /**
   * A revoked seat's token stops working.
   */
  public function testRevokedTokenIsRefused(): void {
    $token = $this->token('agent', Seat::AGENT, $this->project());
    self::assertSame(200, $this->request('GET', self::BASE . '/items', $token)->status);
    $this->cockpit->seats->revoke('agent', new Operator());
    self::assertSame(401, $this->request('GET', self::BASE . '/items', $token)->status);
  }

  /**
   * POST /items files a ticket in backlog, numbered one after the last.
   */
  public function testTicketIsFiledInBacklog(): void {
    $token = $this->token('agent', Seat::AGENT, $this->project());

    $first = $this->request('POST', self::BASE . '/items', $token, [
      'title' => 'A news listing',
      'type' => 'feature',
      'body' => 'Build it.',
    ]);
    $second = $this->request('POST', self::BASE . '/items', $token, ['title' => 'Fix the footer', 'type' => 'bug']);

    self::assertSame(201, $first->status);
    self::assertSame('application/json', $first->headers['Content-Type'] ?? NULL);
    $item = self::body($first)['item'];
    self::assertIsArray($item);
    self::assertSame('TICKET-1', $item['id']);
    self::assertSame(1, $item['number']);
    self::assertSame('backlog', $item['status']);
    self::assertSame('feature', $item['type']);
    self::assertSame('Build it.', $item['body']);
    self::assertStringContainsString('"extra":{}', $first->body, 'extra is an object even when empty');
    $next = self::body($second)['item'];
    self::assertIsArray($next);
    self::assertSame('TICKET-2', $next['id']);
    self::assertSame('', $next['body']);
  }

  /**
   * A ticket with no title or no type is 400, and nothing is filed.
   */
  public function testTicketNeedsTitleAndType(): void {
    $token = $this->token('agent', Seat::AGENT, $this->project());

    self::assertSame(400, $this->request('POST', self::BASE . '/items', $token, ['title' => 'No type'])->status);
    self::assertSame(400, $this->request('POST', self::BASE . '/items', $token, ['type' => 'bug'])->status);
    self::assertSame(400, $this->request('POST', self::BASE . '/items', $token, 'not json')->status);
    self::assertSame(['items' => []], self::body($this->request('GET', self::BASE . '/items', $token)));
  }

  /**
   * GET /items/{id} answers one ticket, and 404 for one there is not.
   */
  public function testOneTicketIsRead(): void {
    $project = $this->project();
    $token = $this->token('agent', Seat::AGENT, $project);
    $this->cockpit->tickets->create($project, 'A news listing', 'feature', 'Build it.');

    $found = $this->request('GET', self::BASE . '/items/TICKET-1', $token);
    self::assertSame(200, $found->status);
    $item = self::body($found)['item'];
    self::assertIsArray($item);
    self::assertSame(['TICKET-1', 'A news listing', 'backlog'], [$item['id'], $item['title'], $item['status']]);
    self::assertSame(200, $this->request('GET', self::BASE . '/items/TICKET%2D1', $token)->status, 'the id is URL-decoded');

    $missing = $this->request('GET', self::BASE . '/items/TICKET-9', $token);
    self::assertSame(404, $missing->status);
    self::assertSame(['error' => 'no ticket TICKET-9'], self::body($missing));
  }

  /**
   * GET /items lists the queue, or one state of it; an unknown state is 400.
   */
  public function testTheQueueIsListedByState(): void {
    $project = $this->project();
    $token = $this->token('agent', Seat::AGENT, $project);
    $desk = $this->manager();
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $this->cockpit->tickets->create($project, 'Two', 'feature');
    $this->cockpit->tickets->move($project, 'TICKET-2', 'ready', $desk);

    $all = self::body($this->request('GET', self::BASE . '/items', $token))['items'];
    $ready = self::body($this->request('GET', self::BASE . '/items?status=ready', $token))['items'];

    self::assertIsArray($all);
    self::assertIsArray($ready);
    self::assertSame(['TICKET-1', 'TICKET-2'], array_column($all, 'id'));
    self::assertSame(['TICKET-2'], array_column($ready, 'id'));
    self::assertSame(400, $this->request('GET', self::BASE . '/items?status=open', $token)->status);
  }

  /**
   * A seat reads its own project's tickets and no other's.
   */
  public function testSeatSeesOnlyItsProject(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $this->cockpit->tickets->create($one, 'In one', 'feature');
    $this->cockpit->tickets->create($two, 'In two', 'feature');
    $token = $this->token('agent-two', Seat::AGENT, $two);

    $item = self::body($this->request('GET', self::BASE . '/items/TICKET-1', $token))['item'];
    self::assertIsArray($item);
    self::assertSame('In two', $item['title']);
    self::assertCount(1, (array) self::body($this->request('GET', self::BASE . '/items', $token))['items']);
  }

  /**
   * A manager bound to no project is 403 until it names one.
   */
  public function testManagerOfEveryProjectNamesOne(): void {
    $project = $this->project('one');
    $this->cockpit->tickets->create($project, 'In one', 'feature');
    $token = $this->token('desk', Seat::MANAGER, NULL);

    self::assertSame(403, $this->request('GET', self::BASE . '/items', $token)->status);
    self::assertSame(200, $this->request('GET', self::BASE . '/items', $token, NULL, ['x-cockpit-project' => 'one'])->status);
    self::assertSame(404, $this->request('GET', self::BASE . '/items', $token, NULL, ['x-cockpit-project' => 'nine'])->status);
  }

  /**
   * What a seat reaches is its binding's, whoever is in the project.
   */
  public function testSeatsReachDoesNotDependOnWhoIsInProject(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $this->cockpit->tickets->create($one, 'In one', 'feature');
    $this->cockpit->tickets->create($two, 'In two', 'feature');
    $this->member('rae', 'Rae', 'one');
    self::assertSame(0, $this->rows('project_members', $two), 'nobody is in the second project');
    $agent = $this->token('agent-two', Seat::AGENT, $two);
    $bound = $this->token('bound', Seat::MANAGER, $two);
    $desk = $this->token('desk', Seat::MANAGER, NULL);
    $titles = function (string $token, string $named = ''): array {
      $answer = $this->request('GET', self::BASE . '/items', $token, NULL, $named === '' ? [] : ['x-cockpit-project' => $named]);
      self::assertSame(200, $answer->status, $answer->body);
      return array_column((array) self::body($answer)['items'], 'title');
    };

    // A seat bound to a project reaches that one, whatever it names.
    foreach ([$agent, $bound] as $token) {
      self::assertSame(['In two'], $titles($token));
      self::assertSame(['In two'], $titles($token, 'one'));
    }
    // A manager's seat bound to none reaches each project it names, the
    // one nobody is in included, and files a ticket there.
    self::assertSame(['In one'], $titles($desk, 'one'));
    self::assertSame(['In two'], $titles($desk, 'two'));
    $filed = ['title' => 'Filed by the desk', 'type' => 'bug'];
    self::assertSame(201, $this->request('POST', self::BASE . '/items', $desk, $filed, ['x-cockpit-project' => 'two'])->status);
    $filed = ['title' => 'Filed by the agent', 'type' => 'bug'];
    self::assertSame(201, $this->request('POST', self::BASE . '/items', $agent, $filed)->status);
    self::assertSame(['In two', 'Filed by the desk', 'Filed by the agent'], $titles($bound));

    // Whoever is in a project, it is the same.
    $this->cockpit->members->remove($this->cockpit->projects->bySlug('one'), $this->cockpit->people->entity('rae'), new Operator());
    self::assertSame(0, $this->rows('project_members'));
    self::assertSame(['In one'], $titles($desk, 'one'));
    self::assertSame(['In two', 'Filed by the desk', 'Filed by the agent'], $titles($agent));
  }

  /**
   * POST /events stores each event once and counts the rest as duplicates.
   */
  public function testEventsAreStoredOnceEach(): void {
    $project = $this->project();
    $token = $this->token('agent', Seat::AGENT, $project);
    $events = [
      self::event(1, 'run.started', ['preset' => 'standard']),
      self::event(2, 'phase.began', ['phase' => 'plan']),
    ];

    $first = $this->request('POST', self::BASE . '/events', $token, ['events' => $events]);
    $again = $this->request('POST', self::BASE . '/events', $token, ['events' => array_merge($events, [self::event(3, 'phase.ended', ['phase' => 'plan'])])]);

    self::assertSame(200, $first->status);
    self::assertSame(['accepted' => 2, 'duplicates' => 0], self::body($first));
    self::assertSame(['accepted' => 1, 'duplicates' => 2], self::body($again));
    self::assertSame(3, $this->rows('events', $project));
    self::assertSame(['accepted' => 0, 'duplicates' => 0], self::body($this->request('POST', self::BASE . '/events', $token, ['events' => []])));
  }

  /**
   * What is not a list of events is 400, and a bad batch stores none of it.
   */
  public function testBadBatchIsRefusedWhole(): void {
    $project = $this->project();
    $token = $this->token('agent', Seat::AGENT, $project);

    self::assertSame(400, $this->request('POST', self::BASE . '/events', $token, ['events' => 'no'])->status);
    self::assertSame(400, $this->request('POST', self::BASE . '/events', $token, ['event' => []])->status);
    $mixed = ['events' => [self::event(1, 'run.started'), ['seq' => 2, 'type' => 'phase.began']]];
    self::assertSame(400, $this->request('POST', self::BASE . '/events', $token, $mixed)->status);
    self::assertSame(0, $this->rows('events'));
    self::assertSame('backlog', $this->cockpit->tickets->create($project, 'One', 'feature')['status']);
  }

  /**
   * More than 100 events, or more than 256 KiB of them, is 413.
   */
  public function testBatchOverTheLimitsIsRefused(): void {
    $token = $this->token('agent', Seat::AGENT, $this->project());
    $many = [];
    for ($i = 1; $i <= 101; $i++) {
      $many[] = self::event($i, 'phase.began', ['phase' => 'plan']);
    }
    $heavy = [self::event(1, 'phase.attempted', ['blob' => str_repeat('x', 262144)])];

    self::assertSame(413, $this->request('POST', self::BASE . '/events', $token, ['events' => $many])->status);
    self::assertSame(413, $this->request('POST', self::BASE . '/events', $token, ['events' => $heavy])->status);
    self::assertSame(200, $this->request('POST', self::BASE . '/events', $token, ['events' => array_slice($many, 0, 100)])->status);
    $standIn = [self::event(200, 'phase.attempted', ['omitted_bytes' => 300000])];
    self::assertSame(['accepted' => 1, 'duplicates' => 0], self::body($this->request('POST', self::BASE . '/events', $token, ['events' => $standIn])));
  }

  /**
   * An answer a person gave waits at GET /answers until the project takes it.
   */
  public function testAnAnswerWaitsForTheProject(): void {
    $project = $this->project();
    $token = $this->token('agent', Seat::AGENT, $project);
    $desk = $this->manager();
    $this->request('POST', self::BASE . '/events', $token, [
      'events' => [
        self::event(1, 'question.asked', [
          'question_id' => 'q-1',
          'question' => ['question' => 'Which menu?', 'options' => ['Main', 'Footer']],
        ]),
      ],
    ]);
    $question = $this->cockpit->runs->questions($project)[0];

    self::assertSame(['answers' => []], self::body($this->request('GET', self::BASE . '/answers', $token)));
    $id = self::whole($question['id']);
    $this->cockpit->runs->answer($id, 'Main', $desk);
    $answers = self::body($this->request('GET', self::BASE . '/answers', $token));
    self::assertSame(['q-1', 'Main', 'desk'], [
      self::dig($answers, 'answers', 0, 'ref'),
      self::dig($answers, 'answers', 0, 'answer'),
      self::dig($answers, 'answers', 0, 'answered_by'),
    ]);

    self::assertSame(200, $this->request('POST', self::BASE . '/answers/' . $id . '/delivered', $token)->status);
    self::assertSame(['answers' => []], self::body($this->request('GET', self::BASE . '/answers', $token)));
    self::assertSame(404, $this->request('POST', self::BASE . '/answers/999/delivered', $token)->status);
  }

  /**
   * PUT /documents keeps what a project sends, and prunes what it dropped.
   */
  public function testProjectSendsItsDocuments(): void {
    $project = $this->project();
    $token = $this->token('agent', Seat::AGENT, $project);
    $send = fn (array $documents, bool $prune = FALSE) => self::body($this->request('PUT', self::BASE . '/documents', $token, [
      'documents' => $documents,
      'prune' => $prune,
    ]));

    self::assertSame(['documents' => 2, 'changed' => 2, 'removed' => 0], $send([
      ['path' => 'AGENTS.md', 'body' => 'Agents.'],
      ['path' => 'droost/wiki/site.md', 'body' => 'Site.'],
    ]));
    self::assertSame(['documents' => 1, 'changed' => 0, 'removed' => 1], $send([
      ['path' => 'AGENTS.md', 'body' => 'Agents.'],
    ], TRUE));
    self::assertSame(['AGENTS.md'], array_column($this->cockpit->knowledge->documents($project), 'path'));
    self::assertSame(400, $this->request('PUT', self::BASE . '/documents', $token, [
      'documents' => [['path' => '../etc/passwd', 'body' => 'x']],
    ])->status);
  }

}
