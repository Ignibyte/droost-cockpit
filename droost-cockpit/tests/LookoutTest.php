<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Prompts;
use Droost\Cockpit\Mcp\Server;

/**
 * The look the person's own agent takes: what waits on them, and what is new.
 */
final class LookoutTest extends CockpitTestCase {

  private const TEXT = 'Say in the footer who built the site, on every page.';

  /**
   * A project with two agents, one at work on a ticket.
   *
   * @return array{id: int, desk: \Droost\Cockpit\Entity\Seat, one: \Droost\Cockpit\Entity\Seat, two: \Droost\Cockpit\Entity\Seat, session: int}
   *   The project, a manager's seat, two agents' seats and the session.
   */
  private function scene(): array {
    $id = $this->project();
    $desk = $this->manager();
    $one = $this->agent($id, 'one');
    $this->cockpit->tickets->create($id, 'Footer credit', 'feature', self::TEXT);
    $this->cockpit->tickets->move($id, 'TICKET-1', 'ready', $desk);
    $given = $this->cockpit->queue->next($one, ['session' => ['cwd' => '/work/site']]);
    return [
      'id' => $id,
      'desk' => $desk,
      'one' => $one,
      'two' => $this->agent($id, 'two'),
      'session' => self::whole(self::dig($given, 'session', 'id')),
    ];
  }

  /**
   * What waits on the person in a look, as "kind: line" each.
   *
   * @param array<string, mixed> $look
   *   A look.
   * @param bool $newOnly
   *   Only what the look marks new.
   *
   * @return list<string>
   *   The lines.
   */
  private static function waits(array $look, bool $newOnly = FALSE): array {
    $lines = [];
    self::assertIsArray($look['needs_you']);
    foreach ($look['needs_you'] as $item) {
      self::assertIsArray($item);
      if (!$newOnly || $item['new'] === TRUE) {
        $lines[] = self::words($item['kind']) . ': ' . self::words($item['line']);
      }
    }
    return $lines;
  }

  /**
   * A look says what waits on the person, with what to do about each.
   */
  public function testLookSaysWhatWaitsOnPerson(): void {
    $scene = $this->scene();
    $id = $scene['id'];

    $calm = $this->cockpit->lookout->look($scene['desk']);
    self::assertSame([], $calm['needs_you']);
    self::assertSame('Nothing waits on the person; 1 agent is at work.', $calm['say']);
    self::assertSame(['one', 'TICKET-1', $scene['session']], [
      self::dig($calm, 'under_way', 0, 'seat'),
      self::dig($calm, 'under_way', 0, 'ticket'),
      self::dig($calm, 'under_way', 0, 'session'),
    ]);
    self::assertSame('The one ready ticket is begun by an agent already, and nothing else is ready.', self::dig($calm, 'queues', 0, 'verdict'), 'a ticket an agent has begun is not what starts next');
    self::assertFalse($calm['nothing_new'], 'a first look has nothing to compare with');

    // A question, an approval, a ticket that may not start, one in review,
    // a session going round and an agent whose checkout is not fit.
    $this->cockpit->sessions->request($scene['one'], $scene['session'], [
      'kind' => 'question',
      'questions' => [
        [
          'question' => 'Which theme carries the credit?',
          'options' => [['label' => 'Olivero'], ['label' => 'The site\'s own']],
        ],
      ],
    ]);
    $this->cockpit->sessions->request($scene['one'], $scene['session'], [
      'kind' => 'approval',
      'tool' => 'Bash',
      'title' => 'Run composer update',
      'reason' => 'outside the checkout',
    ]);
    $this->cockpit->tickets->create($id, 'Thin', 'feature', '');
    $this->cockpit->tickets->move($id, 'TICKET-2', 'ready', $scene['desk']);
    $this->cockpit->tickets->create($id, 'Done by a run', 'feature', self::TEXT);
    foreach (['ready', 'in_progress', 'review'] as $to) {
      $this->cockpit->tickets->move($id, 'TICKET-3', $to, $scene['desk']);
    }
    $this->cockpit->seats->report($scene['two'], 'blocked', 'The checkout has 2 files with changes that are not committed.');
    $steps = array_fill(0, 5, ['type' => 'tool', 'at' => '2026-11-23T10:00:00Z', 'summary' => 'Bash ddev drush cr']);
    $this->cockpit->sessions->sync($scene['one'], $scene['session'], ['status' => 'running', 'events' => $steps]);

    $look = $this->cockpit->lookout->look($scene['desk']);
    $waits = self::waits($look);
    sort($waits);
    self::assertCount(6, $waits);
    self::assertSame('approval: TICKET-1 wants approval: Run composer update (outside the checkout)', $waits[0]);
    self::assertSame('blocked: two is blocked: The checkout has 2 files with changes that are not committed.', $waits[1]);
    self::assertStringStartsWith('held_back: TICKET-2 is ready and may not start: It has a title and no text', $waits[2]);
    self::assertSame('question: TICKET-1 asks: Which theme carries the credit? (Olivero / The site\'s own)', $waits[3]);
    self::assertSame('review: TICKET-3 "Done by a run" is in review: its run passed, and a person should look before it is done.', $waits[4]);
    self::assertStringStartsWith(sprintf('stuck: Session %d on TICKET-1 (one) is repeating. It ran one command 5 times in a row', $scene['session']), $waits[5]);
    self::assertSame('6 things wait on the person; 1 agent is at work.', $look['say']);
    foreach ((array) $look['needs_you'] as $item) {
      self::assertGreaterThan(30, strlen(self::words(self::dig($item, 'do'))), 'each says what to do about it');
      self::assertSame('demo', self::dig($item, 'project'));
    }
    $questions = array_filter((array) $look['needs_you'], static fn (mixed $item): bool => self::dig($item, 'kind') === 'question');
    $question = reset($questions);
    self::assertIsInt(self::dig($question, 'request'), 'with the id request_answer takes');
    self::assertStringContainsString('Do not answer for them', self::words(self::dig($question, 'do')));
    self::assertSame('repeating', self::dig($look, 'under_way', 0, 'stuck'));
  }

  /**
   * A second look marks what is new, and says when nothing is.
   */
  public function testSecondLookSaysOnlyWhatIsNew(): void {
    $scene = $this->scene();
    $id = $scene['id'];
    $this->cockpit->tickets->create($id, 'Thin', 'feature', '');
    $this->cockpit->tickets->move($id, 'TICKET-2', 'ready', $scene['desk']);

    // A ticket that waits on work under way starts by itself: it is not
    // brought to the person. One that waits on the backlog is.
    $this->cockpit->tickets->create($id, 'After the footer', 'feature', self::TEXT, NULL, 0, ['waits_on' => []]);
    $this->cockpit->tickets->move($id, 'TICKET-3', 'ready', $scene['desk']);
    $this->cockpit->tickets->update($id, 'TICKET-3', ['waits_on' => ['TICKET-1']], $scene['desk']);
    $waits = self::waits($this->cockpit->lookout->look($scene['desk']));
    self::assertCount(1, $waits, 'TICKET-3 waits on TICKET-1, which an agent has begun');
    self::assertStringStartsWith('held_back: TICKET-2 is ready and may not start: It has a title and no text', $waits[0]);
    $this->cockpit->tickets->create($id, 'Not asked for yet', 'feature', self::TEXT);
    $this->cockpit->tickets->update($id, 'TICKET-3', ['waits_on' => ['TICKET-4']], $scene['desk']);
    $stalled = self::waits($this->cockpit->lookout->look($scene['desk']));
    self::assertContains('held_back: TICKET-3 is ready and may not start: It waits on TICKET-4 (backlog).', $stalled);
    $this->cockpit->tickets->move($id, 'TICKET-3', 'backlog', $scene['desk']);

    $first = $this->cockpit->lookout->look($scene['desk']);
    self::assertCount(1, self::waits($first));
    $asOf = self::words($first['as_of']);

    // Nothing happened: the same thing still waits, and none of it is new.
    $again = $this->cockpit->lookout->look($scene['desk'], $asOf);
    self::assertSame([[], TRUE, $asOf], [self::waits($again, TRUE), $again['nothing_new'], $again['since']]);
    self::assertCount(1, self::waits($again), 'what waited still waits');
    self::assertSame('1 thing waits on the person (0 new since the last look); 1 agent is at work; no ticket moved since.', $again['say']);

    // A question is asked and a ticket moves: both are told, the old is not.
    sleep(1);
    $this->cockpit->sessions->request($scene['one'], $scene['session'], [
      'kind' => 'question',
      'questions' => [['question' => 'Light or dark?']],
    ]);
    $this->cockpit->tickets->create($id, 'Another', 'feature', self::TEXT);
    $this->cockpit->tickets->move($id, 'TICKET-5', 'ready', $scene['desk']);
    $later = $this->cockpit->lookout->look($scene['desk'], $asOf);
    self::assertSame(['question: TICKET-1 asks: Light or dark?'], self::waits($later, TRUE));
    self::assertFalse($later['nothing_new']);
    self::assertSame([['TICKET-5', 'filed in backlog', 'cockpit'], ['TICKET-5', 'moved from backlog to ready', 'desk']], array_map(
      static fn (mixed $entry): array => [
        self::dig($entry, 'ticket'),
        self::dig($entry, 'what'),
        self::dig($entry, 'by'),
      ],
      (array) $later['happened'],
    ));
    self::assertSame('2 things wait on the person (1 new since the last look); 1 agent is at work; 2 ticket changes since.', $later['say']);

    // A time that is no time is a first look, not an error.
    self::assertNull($this->cockpit->lookout->look($scene['desk'], 'yesterday-ish')['since']);
  }

  /**
   * A workflow's question that its session also asks is told once.
   */
  public function testWorkflowsQuestionIsToldOnce(): void {
    $scene = $this->scene();
    $hold = 'The gate failed three times. Waive it and go on?';
    $this->cockpit->runs->ingest($scene['id'], $scene['one'], [
      self::event(1, 'run.started'),
      self::event(2, 'question.asked', [
        'question_id' => 'q-hold-1',
        'question' => ['headline' => 'phpunit keeps failing', 'question' => $hold, 'options' => ['Waive', 'Stop']],
      ]),
    ]);

    // A run with no supervised session: the run's question is what waits.
    $alone = $this->cockpit->lookout->look($scene['desk']);
    self::assertSame(['run_question: TICKET-1 asks: phpunit keeps failing ' . $hold . ' (Waive / Stop)'], self::waits($alone));
    self::assertStringContainsString('question_answer', self::words(self::dig($alone, 'needs_you', 0, 'do')));

    // Its session asks the same through its own request: that one is the
    // one to answer, and the person is not told the same thing twice.
    $this->cockpit->sessions->request($scene['one'], $scene['session'], [
      'kind' => 'question',
      'questions' => [['question' => $hold, 'options' => [['label' => 'Waive'], ['label' => 'Stop']]]],
    ]);
    $both = $this->cockpit->lookout->look($scene['desk']);
    self::assertSame(['question: TICKET-1 asks: ' . $hold . ' (Waive / Stop)'], self::waits($both));
    self::assertStringContainsString('request_answer', self::words(self::dig($both, 'needs_you', 0, 'do')));
  }

  /**
   * A look shows a seat only its own project, and changes nothing.
   */
  public function testLookIsOfWhatSeatMayUseAndOnlyReads(): void {
    $scene = $this->scene();
    $other = $this->project('other');
    $this->cockpit->tickets->create($other, 'Elsewhere', 'feature', '');
    $this->cockpit->tickets->move($other, 'TICKET-1', 'ready', $scene['desk']);
    $bound = $this->manager('bound', $other);

    $all = $this->cockpit->lookout->look($scene['desk']);
    self::assertSame(['demo', 'other'], array_column((array) $all['queues'], 'project'));
    $own = $this->cockpit->lookout->look($bound);
    self::assertSame(['other'], array_column((array) $own['queues'], 'project'));
    self::assertSame([], $own['under_way'], 'another project\'s agents are not shown');
    self::assertSame(['demo'], array_column((array) $this->cockpit->lookout->look($scene['desk'], NULL, 'demo')['queues'], 'project'));

    $before = [
      $this->rows('tickets'),
      $this->rows('ticket_log'),
      $this->rows('session_commands'),
      $this->rows('session_entries'),
    ];
    $this->cockpit->lookout->look($scene['desk']);
    self::assertSame($before, [
      $this->rows('tickets'),
      $this->rows('ticket_log'),
      $this->rows('session_commands'),
      $this->rows('session_entries'),
    ]);
  }

  /**
   * A look for a person leaves out the projects they are not in.
   */
  public function testLookForPersonLeavesOutProjectsTheyAreNotIn(): void {
    $scene = $this->scene();
    $other = $this->project('other');
    // In the other project a ticket may not start, and an agent asks.
    $this->cockpit->tickets->create($other, 'Elsewhere', 'feature', '');
    $this->cockpit->tickets->move($other, 'TICKET-1', 'ready', $scene['desk']);
    $elsewhere = $this->agent($other, 'elsewhere');
    $opened = $this->cockpit->sessions->open($elsewhere, ['title' => 'Elsewhere', 'cwd' => '/work/other']);
    $this->cockpit->sessions->request($elsewhere, self::whole($opened['id']), [
      'kind' => 'question',
      'questions' => [['question' => 'Which way round?']],
    ]);
    $rae = $this->member('rae', 'Rae');
    $ann = $this->person('ann', 'Ann', TRUE);
    $kit = $this->person('kit', 'Kit');
    $long = '2000-01-01T00:00:00Z';
    $of = static fn (array $look): array => [
      array_column((array) $look['queues'], 'project'),
      array_values(array_unique(array_map(self::words(...), array_column((array) $look['needs_you'], 'project')))),
      array_column((array) $look['under_way'], 'seat'),
      array_values(array_unique(array_map(self::words(...), array_column((array) $look['happened'], 'project')))),
    ];

    // An admin, like a manager's seat of every project, is shown both.
    self::assertSame([['demo', 'other'], ['other'], ['one', 'elsewhere'], ['demo', 'other']], $of($this->cockpit->lookout->look($ann, $long)));
    self::assertSame($of($this->cockpit->lookout->look($scene['desk'], $long)), $of($this->cockpit->lookout->look($ann, $long)));

    // A person is shown the project they are in: nothing that waits in the
    // other, none of its agents, its queue or what happened to its tickets.
    $own = $this->cockpit->lookout->look($rae, $long);
    self::assertSame([['demo'], [], ['one'], ['demo']], $of($own));
    self::assertStringNotContainsString('Elsewhere', (string) json_encode($own));
    self::assertStringNotContainsString('Which way round?', (string) json_encode($own));
    // Named, the other project is as one that is not there: an empty look.
    self::assertSame([[], [], [], []], $of($this->cockpit->lookout->look($rae, $long, 'other')));
    self::assertSame($of($this->cockpit->lookout->look($rae, $long, 'nowhere')), $of($this->cockpit->lookout->look($rae, $long, 'other')));
    // In no project, a person's look is empty.
    $none = $this->cockpit->lookout->look($kit, $long);
    self::assertSame([[], [], [], []], $of($none));
    self::assertSame([], $none['needs_you']);

    // Let in, it is in their look from then on.
    $this->cockpit->members->add($this->cockpit->projects->entity($other), $rae, new Operator());
    self::assertSame([['demo', 'other'], ['other'], ['one', 'elsewhere'], ['demo', 'other']], $of($this->cockpit->lookout->look($rae, $long)));
  }

  /**
   * The manager's seat has the look as a tool; an agent's seat does not.
   */
  public function testLookIsManagersTool(): void {
    $scene = $this->scene();
    $server = self::service(Server::class);
    $call = static fn (Seat $seat, array $arguments): mixed => $server->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => ['name' => 'cockpit_check', 'arguments' => $arguments],
    ], $seat);

    $text = self::dig($call($scene['desk'], []), 'result', 'content', 0, 'text');
    $look = json_decode(self::words($text), TRUE);
    self::assertIsArray($look);
    self::assertSame('Nothing waits on the person; 1 agent is at work.', $look['say']);
    $again = json_decode(self::words(self::dig($call($scene['desk'], ['since' => $look['as_of']]), 'result', 'content', 0, 'text')), TRUE);
    self::assertIsArray($again);
    self::assertTrue($again['nothing_new']);

    $refused = $call($scene['one'], []);
    self::assertTrue(self::dig($refused, 'result', 'isError') === TRUE || is_array(self::dig($refused, 'error')), 'an agent\'s seat does not look for the person');
  }

  /**
   * The manager is told to keep watch, and the skills are the prompts.
   */
  public function testManagerIsToldToKeepWatch(): void {
    $told = Prompts::instructions($this->manager());
    self::assertStringContainsString('Begin with cockpit_check', $told);
    self::assertStringContainsString('When the person asks for an update', $told);
    self::assertStringContainsString('Keep watch without being asked', $told);
    self::assertStringContainsString('A look only reads', $told);
    self::assertStringNotContainsString('cockpit_check', Prompts::instructions($this->agent($this->project())));

    $skills = Prompts::skills();
    self::assertSame([
      'droost-cockpit-standup',
      'droost-cockpit-watch',
      'droost-cockpit-triage',
      'droost-cockpit-review',
    ], array_keys($skills));
    $root = dirname(__DIR__) . '/skills';
    foreach ($skills as $folder => $text) {
      self::assertMatchesRegularExpression('/\A---\nname: ' . $folder . '\ndescription: "[^\n]{60,}"\n---\n\n# /', $text);
      self::assertStringContainsString('Use when', explode("\n", $text)[2] . ' Use when', 'the description says when');
      self::assertSame($text, @file_get_contents($root . '/' . $folder . '/SKILL.md'), $folder . ' is as `cockpit skills --write=skills` writes it');
    }
    $onDisk = array_map('basename', glob($root . '/*', GLOB_ONLYDIR) ?: []);
    sort($onDisk);
    $named = array_keys($skills);
    sort($named);
    self::assertSame($named, $onDisk, 'no skill is left behind that the cockpit no longer has');
    self::assertStringContainsString('Do not answer, approve, hand back, pause, stop, move or assign on a look', $skills['droost-cockpit-watch']);
    self::assertStringContainsString('every 15 minutes', $skills['droost-cockpit-watch']);
  }

  /**
   * A look says the plan over all projects, the same for every manager's seat.
   */
  public function testLookSaysThePlanOverAllProjects(): void {
    $scene = $this->scene();
    $this->cockpit->sessions->sync($scene['one'], $scene['session'], ['status' => 'running', 'cost_usd' => 1.25]);
    $other = $this->project('other');
    $this->cockpit->tickets->create($other, 'Elsewhere', 'feature', self::TEXT);
    $this->cockpit->tickets->move($other, 'TICKET-1', 'ready', $scene['desk']);
    $this->agent($other, 'elsewhere');
    $bound = $this->manager('bound', $other);
    $server = self::service(Server::class);
    $check = static function (Seat $seat) use ($server): array {
      $look = json_decode(self::words(self::dig($server->handle([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'cockpit_check', 'arguments' => []],
      ], $seat), 'result', 'content', 0, 'text')), TRUE);
      self::assertIsArray($look);
      return $look;
    };

    $none = ['at_once' => 0, 'day_budget_usd' => NULL, 'working' => 1, 'spent_today_usd' => 1.25, 'stopped' => NULL];
    self::assertSame($none, $check($scene['desk'])['over_all']);
    self::assertSame($none, $check($bound)['over_all'], 'a seat bound to one project is told the same');
    self::assertSame($none, $this->cockpit->lookout->look($scene['desk'])['over_all']);

    $admin = $this->person('ada', 'Ada', TRUE);
    $this->cockpit->queue->setOverAll(['at_once' => 1, 'day_budget_usd' => 20.5], $admin);
    $stopped = '1 ticket is being worked over all projects, and the cockpit allows 1 at once.';
    $reached = [
      'at_once' => 1,
      'day_budget_usd' => 20.5,
      'working' => 1,
      'spent_today_usd' => 1.25,
      'stopped' => $stopped,
    ];
    $look = $check($bound);
    self::assertSame($reached, $look['over_all']);
    self::assertSame($reached, $check($scene['desk'])['over_all']);
    $lines = static fn (array $look): array => array_map(static fn (mixed $queue): array => self::pick($queue, 'project', 'verdict', 'next'), (array) $look['queues']);
    self::assertSame([['other', $stopped, NULL]], $lines($look), 'the bound seat\'s one queue says it, and names nothing next');
    self::assertSame([], array_filter((array) $look['needs_you'], static fn (mixed $item): bool => str_contains(self::words(self::dig($item, 'line')), 'over all projects')), 'a reached limit is not something that waits on the person');

    $this->cockpit->queue->setOverAll(['at_once' => 0, 'day_budget_usd' => 1], $admin);
    $day = 'today\'s sessions over all projects have cost $1.25 of the $1.00 a day may cost over all projects: nothing new starts until tomorrow (UTC), or until an admin raises the limit.';
    $look = $check($scene['desk']);
    self::assertSame($day, self::dig($look, 'over_all', 'stopped'));
    self::assertSame([['demo', ucfirst($day), NULL], ['other', ucfirst($day), NULL]], $lines($look));
  }

}
