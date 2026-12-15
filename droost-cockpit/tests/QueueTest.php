<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\ReadinessFinding;

/**
 * The queue: its order, its limits, and what keeps a ticket from starting.
 */
final class QueueTest extends CockpitTestCase {

  private const TEXT = 'Say in the footer who built the site, on every page.';

  /**
   * A project with ready tickets that say what is wanted, and two agents.
   *
   * @param int $tickets
   *   How many ready tickets.
   *
   * @return array{id: int, project: \Droost\Cockpit\Entity\Project, desk: \Droost\Cockpit\Entity\Seat, one: \Droost\Cockpit\Entity\Seat, two: \Droost\Cockpit\Entity\Seat}
   *   The project, a manager's seat and two agents' seats.
   */
  private function scene(int $tickets = 3): array {
    $id = $this->project();
    $desk = $this->manager();
    for ($n = 1; $n <= $tickets; $n++) {
      $this->cockpit->tickets->create($id, 'Ticket ' . $n, 'feature', self::TEXT);
      $this->cockpit->tickets->move($id, 'TICKET-' . $n, 'ready', $desk);
    }
    return [
      'id' => $id,
      'project' => $this->cockpit->projects->entity($id),
      'desk' => $desk,
      'one' => $this->agent($id, 'one'),
      'two' => $this->agent($id, 'two'),
    ];
  }

  /**
   * The id of the ticket the queue gives a seat, or NULL with why.
   *
   * @return array{0: string|null, 1: string}
   *   The ticket's id and the reason there is none.
   */
  private function next(Seat $seat): array {
    $answer = $this->cockpit->queue->next($seat, []);
    $id = $answer['ticket']['id'] ?? NULL;
    return [is_string($id) ? $id : NULL, $answer['why']];
  }

  /**
   * The queue gives the first ready ticket, held by the seat from then on.
   */
  public function testQueueGivesFirstReadyTicket(): void {
    $scene = $this->scene();
    $this->cockpit->queue->setLimits($scene['project'], ['run_budget_usd' => 2.5], $scene['desk']);

    $given = $this->cockpit->queue->next($scene['one'], ['session' => ['cwd' => '/work/site', 'host' => 'studio.local']]);

    self::assertSame(['TICKET-1', 'one', ''], [
      self::dig($given, 'ticket', 'id'),
      self::dig($given, 'ticket', 'assignee'),
      $given['why'],
    ]);
    self::assertSame(2.5, $given['run_budget_usd']);
    $session = $this->cockpit->sessions->entity(self::whole(self::dig($given, 'session', 'id')));
    self::assertSame(['TICKET-1', 'TICKET-1 Ticket 1', '/work/site', 2.5], [
      $session->ticketKey,
      $session->title,
      $session->cwd,
      $session->budgetUsd,
    ], 'the session is opened with the ticket, in one step');

    [$again, $why] = $this->next($scene['one']);
    self::assertNull($again);
    self::assertStringContainsString('hosts session', $why, 'a seat works one ticket at a time');
    [$other] = $this->next($scene['two']);
    self::assertSame('TICKET-2', $other, 'the next agent gets the next ticket');
  }

  /**
   * The order is the person's: a placed ticket comes before the others.
   */
  public function testOrderIsThePersons(): void {
    $scene = $this->scene(4);
    $id = $scene['id'];
    $this->cockpit->tickets->update($id, 'TICKET-4', ['priority' => 5], $scene['desk']);
    $order = fn (): array => array_column($this->cockpit->tickets->list($id, 'ready'), 'id');
    self::assertSame(['TICKET-4', 'TICKET-1', 'TICKET-2', 'TICKET-3'], $order(), 'unplaced: by priority, then number');

    self::assertSame(['TICKET-3', 'TICKET-4', 'TICKET-1', 'TICKET-2'], $this->cockpit->tickets->place($id, 'TICKET-3', 'top', $scene['desk']));
    $this->cockpit->tickets->place($id, 'TICKET-4', 'down', $scene['desk']);
    $this->cockpit->tickets->place($id, 'TICKET-2', 'TICKET-3', $scene['desk']);
    self::assertSame(['TICKET-2', 'TICKET-3', 'TICKET-1', 'TICKET-4'], $order());
    self::assertSame('TICKET-2', $this->next($scene['one'])[0], 'and agents start them in that order');

    $refused = [];
    foreach ([
      fn () => $this->cockpit->tickets->place($id, 'TICKET-3', 'top', $scene['two']),
      fn () => $this->cockpit->tickets->place($id, 'TICKET-3', 'sideways', $scene['desk']),
    ] as $attempt) {
      try {
        $attempt();
      }
      catch (CockpitError $error) {
        $refused[] = $error->status;
      }
    }
    self::assertSame([403, 400], $refused, 'an agent does not arrange the queue, and a place is one the queue has');
    $this->cockpit->tickets->move($id, 'TICKET-3', 'backlog', $scene['desk']);
    try {
      $this->cockpit->tickets->place($id, 'TICKET-3', 'top', $scene['desk']);
      self::fail('only a ready ticket is placed');
    }
    catch (CockpitError $error) {
      self::assertSame(409, $error->status);
    }
    self::assertSame(0, $this->cockpit->tickets->entity($id, 'TICKET-3')->queueRank, 'a ticket that leaves the queue leaves its place');
  }

  /**
   * A ticket that is missing something is passed over, and says what.
   */
  public function testTicketMissingSomethingIsPassedOver(): void {
    $scene = $this->scene(2);
    $id = $scene['id'];
    $desk = $scene['desk'];
    // 1: no text. 2: waits on 3. 3: builds a draft spec. 4: fit to start.
    $this->cockpit->tickets->update($id, 'TICKET-1', ['body' => 'Fix it.'], $desk);
    $this->cockpit->tickets->create($id, 'Builds a draft', 'feature', '');
    $this->cockpit->tickets->create($id, 'Fit', 'feature', self::TEXT);
    $this->cockpit->specs->save($id, 'footer', 'Footer', 'The footer says who built the site.', $desk);
    $this->cockpit->tickets->linkSpec($id, 'TICKET-3', $this->cockpit->specs->entity($id, 'footer'), $desk);
    $this->cockpit->tickets->update($id, 'TICKET-2', ['waits_on' => ['TICKET-3']], $desk);
    foreach (['TICKET-3', 'TICKET-4'] as $key) {
      $this->cockpit->tickets->move($id, $key, 'ready', $desk);
    }

    $look = $this->cockpit->queue->look($scene['project']);
    $said = [];
    foreach ($look['queue'] as $row) {
      $missing = array_filter($row['findings'], static fn (ReadinessFinding $f): bool => !$f->passes);
      $said[$row['ticket']->key] = ($row['passes'] ? 'may start' : 'not yet') . ': ' . implode(' ', array_map(static fn (ReadinessFinding $f): string => $f->text, $missing));
    }
    self::assertStringStartsWith('not yet: Its text is a few words', $said['TICKET-1']);
    self::assertSame('not yet: It waits on TICKET-3 (ready).', $said['TICKET-2']);
    self::assertSame('not yet: Its spec footer is a draft.', $said['TICKET-3']);
    self::assertSame('may start: ', $said['TICKET-4']);
    self::assertSame('TICKET-4', $look['next']);
    self::assertSame('TICKET-4', $this->cockpit->queue->shape($scene['project'])['next']);
    self::assertSame('TICKET-4', $this->next($scene['one'])[0], 'the one that may start is not held up by the ones before it');

    [$none, $why] = $this->next($scene['two']);
    self::assertNull($none);
    self::assertStringContainsString('3 ready tickets may not start yet', $why);

    $this->cockpit->specs->mark($id, 'footer', 'approved', $this->member());
    self::assertSame('TICKET-3', $this->next($scene['two'])[0], 'approved, its spec lets it start');
    self::assertFalse($this->cockpit->queue->passes($this->cockpit->tickets->entity($id, 'TICKET-2')), 'what it waits on is in progress, not done');
  }

  /**
   * What a ticket waits on is a manager's to say, and makes sense.
   */
  public function testWaitsOnMakesSense(): void {
    $scene = $this->scene(2);
    $id = $scene['id'];
    $this->cockpit->tickets->update($id, 'TICKET-2', ['waits_on' => ['TICKET-1', ' TICKET-1 ']], $scene['desk']);
    self::assertSame(['TICKET-1'], $this->cockpit->tickets->get($id, 'TICKET-2')['waits_on']);

    $refused = [];
    foreach ([
      [['TICKET-2'], $scene['desk'], 'TICKET-2'],
      [['TICKET-9'], $scene['desk'], 'TICKET-2'],
      [['TICKET-2'], $scene['desk'], 'TICKET-1'],
      [[], $scene['one'], 'TICKET-2'],
    ] as [$waits, $by, $key]) {
      try {
        $this->cockpit->tickets->update($id, $key, ['title' => 'Changed', 'waits_on' => $waits], $by);
      }
      catch (CockpitError $error) {
        $refused[] = $error->status;
      }
    }
    self::assertSame([400, 400, 400, 403], $refused, 'not itself, not a ticket that is not there, not each other, and not an agent\'s to set');
    // Whatever is written next writes everything that changed: a refused
    // edit must have changed nothing.
    $this->cockpit->unit->atomic(static fn () => NULL);
    self::assertSame(['Ticket 1', 'Ticket 2'], $this->cockpit->unit->em->getConnection()->fetchFirstColumn('SELECT title FROM tickets ORDER BY number'), 'a refused edit changed nothing');

    $this->cockpit->tickets->move($id, 'TICKET-1', 'in_progress', $scene['desk']);
    $this->cockpit->tickets->move($id, 'TICKET-1', 'review', $scene['desk']);
    self::assertFalse($this->cockpit->queue->passes($this->cockpit->tickets->entity($id, 'TICKET-2')));
    $this->cockpit->tickets->move($id, 'TICKET-1', 'done', $this->member());
    self::assertTrue($this->cockpit->queue->passes($this->cockpit->tickets->entity($id, 'TICKET-2')), 'done, it holds nothing up');
  }

  /**
   * The project's limits hold: a held queue, how many at once, a day's cost.
   */
  public function testLimitsHold(): void {
    $scene = $this->scene();
    $project = $scene['project'];
    $desk = $scene['desk'];

    $this->cockpit->queue->setLimits($project, ['held' => TRUE], $desk);
    [$none, $why] = $this->next($scene['one']);
    self::assertNull($none);
    self::assertStringContainsString('the queue is held by desk (a seat)', $why);
    self::assertStringStartsWith('The queue is held', $this->cockpit->queue->look($project)['verdict']);

    $this->cockpit->queue->setLimits($project, ['held' => FALSE, 'at_once' => 1], $desk);
    $given = $this->cockpit->queue->next($scene['one'], ['session' => ['cwd' => '/work/site']]);
    $session = self::whole(self::dig($given, 'session', 'id'));
    [$none, $why] = $this->next($scene['two']);
    self::assertNull($none);
    self::assertStringContainsString('1 ticket is being worked, and the project allows 1 at once', $why);

    $this->cockpit->queue->setLimits($project, ['at_once' => 0, 'day_budget_usd' => 4], $desk);
    $this->cockpit->sessions->sync($scene['one'], $session, [
      'status' => 'running',
      'cost_usd' => 3.5,
      'narrator_cost_usd' => 0.6,
    ]);
    self::assertSame(4.1, $this->cockpit->queue->spentToday($project));
    [$none, $why] = $this->next($scene['two']);
    self::assertNull($none);
    self::assertStringContainsString('$4.10 of the $4.00 a day may cost', $why);
    $this->cockpit->queue->setLimits($project, ['day_budget_usd' => NULL], $desk);
    self::assertSame('TICKET-2', $this->next($scene['two'])[0], 'with the limit lifted the queue goes on');

    $refused = [];
    foreach ([
      [['held' => TRUE], $scene['one']],
      [['at_once' => -1], $desk],
      [['day_budget_usd' => 'lots'], $desk],
      [[], $desk],
    ] as [$changes, $by]) {
      try {
        $this->cockpit->queue->setLimits($project, $changes, $by);
      }
      catch (CockpitError $error) {
        $refused[] = $error->status;
      }
    }
    self::assertSame([403, 400, 400, 400], $refused);
    self::assertFalse($this->cockpit->unit->em->find(Project::class, $scene['id'])?->queueHeld, 'an agent did not hold the queue');
  }

  /**
   * A ticket an agent took and let go of waits for a person to look.
   */
  public function testTicketLetGoOfWaitsForPerson(): void {
    $scene = $this->scene(1);
    $id = $scene['id'];
    self::assertSame('TICKET-1', $this->next($scene['one'])[0]);
    $this->cockpit->tickets->release($id, 'TICKET-1', $scene['one'], 'the agent\'s session ended error and no run started');

    foreach ([$scene['one'], $scene['two']] as $seat) {
      [$none, $why] = $this->next($seat);
      self::assertNull($none, 'it is not started over and over');
      self::assertStringContainsString('1 ready ticket may not start yet', $why);
    }
    $findings = $this->cockpit->queue->look($scene['project'])['queue'][0]['findings'];
    self::assertSame('one took it and let go of it: the agent\'s session ended error and no run started.', $findings[0]->text);

    $this->cockpit->tickets->place($id, 'TICKET-1', 'top', $scene['desk']);
    self::assertSame('TICKET-1', $this->next($scene['two'])[0], 'a manager placed it again, so it starts');
  }

  /**
   * The one line knows a ticket an agent has begun, and whose a ticket is.
   */
  public function testVerdictSaysWhoStartsWhat(): void {
    $scene = $this->scene(3);
    $id = $scene['id'];
    $verdict = fn (): string => $this->cockpit->queue->look($scene['project'])['verdict'];
    self::assertSame('Next is TICKET-1. It starts when one or two asks for work.', $verdict());

    // One begins TICKET-1: it is still ready until its run starts, and it
    // is not what starts next.
    $this->cockpit->queue->next($scene['one'], ['session' => ['cwd' => '/work/site']]);
    self::assertSame('Next is TICKET-2. It starts when two asks for work.', $verdict());
    self::assertSame('TICKET-2', $this->cockpit->queue->look($scene['project'])['next']);

    // Handed to the seat that is at work, TICKET-2 waits for it; TICKET-3
    // is what a free agent starts now.
    $this->cockpit->tickets->assign($id, 'TICKET-2', $scene['one'], $scene['desk']);
    self::assertSame('Next is TICKET-3. It starts when two asks for work.', $verdict());
    self::assertSame('TICKET-3', $this->next($scene['two'])[0], 'and the queue gives what the line said');

    // Handed to a seat that is free, a ticket is that seat's to start.
    $this->cockpit->tickets->assign($id, 'TICKET-3', $scene['two'], $scene['desk']);
    self::assertSame('Next is TICKET-3. It starts when two asks for work.', $verdict());
    $this->cockpit->queue->next($scene['two'], ['session' => ['cwd' => '/work/other']]);
    self::assertSame('Next is TICKET-2, when one is free: it is handed to that seat, which is at work.', $verdict());

    // Only begun tickets left.
    $this->cockpit->tickets->move($id, 'TICKET-2', 'backlog', $scene['desk']);
    self::assertSame('Each of the 2 ready tickets is begun by an agent already, and nothing else is ready.', $verdict());
  }

  /**
   * An agent is first told the project's words, and never nothing.
   */
  public function testAgentIsToldProjectsFirstWords(): void {
    $scene = $this->scene(2);
    $project = $scene['project'];

    // A project that set none has the cockpit's own, which name no command.
    $first = $this->cockpit->queue->firstPrompt($project);
    self::assertSame([Queue::FIRST_PROMPT, TRUE, NULL], [$first['text'], $first['default'], $first['set_by']]);
    self::assertStringNotContainsString('workflow:run', Queue::FIRST_PROMPT);
    $given = $this->cockpit->queue->next($scene['one'], []);
    self::assertIsString($given['first_prompt']);
    self::assertStringStartsWith("Work on ticket TICKET-1: Ticket 1\n\n" . self::TEXT . "\n\nBefore you change anything", $given['first_prompt']);
    self::assertStringContainsString('the run is tied to TICKET-1', $given['first_prompt']);
    self::assertStringNotContainsString('{', $given['first_prompt'], 'every place is filled in');

    // The project's own, from the next ticket on.
    $own = "Build {ticket} ({title}).\r\n\r\nRun `ddev exec tools/droost/vendor/bin/droost workflow:run --ticket={ticket}`.\n\n{body}";
    $limits = $this->cockpit->queue->setLimits($project, ['first_prompt' => "  " . $own . "\n"], $scene['desk']);
    self::assertSame([FALSE, 'desk (a seat)'], [
      self::dig($limits, 'first_prompt', 'default'),
      self::dig($limits, 'first_prompt', 'set_by'),
    ]);
    self::assertNull($limits['changed_by'], 'the words are not one of the queue\'s limits: who holds the queue is not said anew');
    $given = $this->cockpit->queue->next($scene['two'], []);
    self::assertSame("Build TICKET-2 (Ticket 2).\n\nRun `ddev exec tools/droost/vendor/bin/droost workflow:run --ticket=TICKET-2`.\n\n" . self::TEXT, $given['first_prompt']);
    $this->cockpit->queue->setLimits($project, ['held' => TRUE], $scene['desk']);
    self::assertNull($this->cockpit->queue->next($scene['two'], [])['first_prompt'], 'no ticket, no words');
    $this->cockpit->queue->setLimits($project, ['held' => FALSE], $scene['desk']);

    // Words that could not work are refused, and the project's stay.
    foreach ([
      'Do the next thing.' => 'put {ticket} where its id goes',
      '{ticket} ' . str_repeat('x', Queue::FIRST_PROMPT_MOST) => 'at most 4000 characters',
    ] as $words => $why) {
      try {
        $this->cockpit->queue->setLimits($project, ['first_prompt' => $words, 'at_once' => 2], $scene['desk']);
        self::fail('refused: ' . $why);
      }
      catch (CockpitError $refused) {
        self::assertStringContainsString($why, $refused->getMessage());
      }
    }
    self::assertSame([str_replace("\r\n", "\n", $own), 0], [
      $this->cockpit->queue->firstPrompt($project)['text'],
      $project->atOnce,
    ], 'nothing was set beside the refusal either');
    try {
      $this->cockpit->queue->setLimits($project, ['first_prompt' => 'Break {ticket}.'], $scene['one']);
      self::fail('an agent\'s seat does not say what agents are told');
    }
    catch (CockpitError $refused) {
      self::assertSame(403, $refused->status);
    }

    // Nothing, or the cockpit's words as they are, is the default again.
    foreach (['', NULL, Queue::FIRST_PROMPT] as $none) {
      $this->cockpit->queue->setLimits($project, ['first_prompt' => 'Only {ticket}.'], $scene['desk']);
      $again = $this->cockpit->queue->setLimits($project, ['first_prompt' => $none], $scene['desk']);
      self::assertSame([Queue::FIRST_PROMPT, TRUE], [
        self::dig($again, 'first_prompt', 'text'),
        self::dig($again, 'first_prompt', 'default'),
      ]);
    }

    // A ticket with a spec and no text of its own still says where to look.
    $bare = $this->cockpit->tickets->entity($scene['id'], 'TICKET-1');
    $bare->body = '';
    self::assertStringContainsString("Work on ticket TICKET-1: Ticket 1\n\nThe ticket has no text of its own: what is to be built is in its spec.\n\nBefore", $this->cockpit->queue->firstPromptFor($bare));
  }

  /**
   * What starts is what the person approved: ready is not an agent's to edit.
   */
  public function testAgentEditsOnlyBacklogTicket(): void {
    $scene = $this->scene(1);
    $id = $scene['id'];
    $this->cockpit->tickets->create($id, 'Not yet', 'feature', self::TEXT);

    $edited = $this->cockpit->tickets->update($id, 'TICKET-2', ['body' => 'An agent found more to say.'], $scene['one']);
    self::assertSame('An agent found more to say.', $edited['body'], 'in the backlog an agent may');

    try {
      $this->cockpit->tickets->update($id, 'TICKET-1', ['body' => 'Also delete the database.'], $scene['one']);
      self::fail('a ready ticket is not an agent\'s to edit');
    }
    catch (CockpitError $refused) {
      self::assertSame(403, $refused->status);
      self::assertStringContainsString('only while it is in the backlog', $refused->getMessage());
    }
    self::assertSame(self::TEXT, $this->cockpit->tickets->get($id, 'TICKET-1')['body']);
    self::assertStringContainsString(self::TEXT, (string) $this->cockpit->queue->next($scene['two'], [])['first_prompt'], 'the agent is given the text as the person left it');

    $this->cockpit->tickets->create($id, 'A manager may', 'feature', self::TEXT);
    $this->cockpit->tickets->move($id, 'TICKET-3', 'ready', $scene['desk']);
    self::assertSame('Sharper words.', $this->cockpit->tickets->update($id, 'TICKET-3', ['body' => 'Sharper words.'], $scene['desk'])['body']);
  }

  /**
   * A seat that left a ticket in progress is given no other.
   */
  public function testSeatWithWorkLeftGetsNoOther(): void {
    $scene = $this->scene(2);
    $id = $scene['id'];
    self::assertSame('TICKET-1', $this->next($scene['one'])[0]);
    $this->cockpit->runs->ingest($id, $scene['one'], [self::event(1, 'run.started')]);
    self::assertSame('in_progress', $this->cockpit->tickets->get($id, 'TICKET-1')['status']);

    [$none, $why] = $this->next($scene['one']);
    self::assertNull($none);
    self::assertStringContainsString('still holds TICKET-1 in progress', $why);
    $working = $this->cockpit->queue->look($scene['project'])['working'];
    self::assertSame([['one', 'TICKET-1', NULL]], array_map(static fn (array $w): array => [
      $w['seat']->name,
      $w['ticket'],
      $w['session'],
    ], $working));

    $this->cockpit->tickets->move($id, 'TICKET-1', 'ready', $scene['desk'], 'given up');
    self::assertSame('TICKET-1', $this->next($scene['one'])[0], 'put back in the queue by a person, it starts again');
  }

  /**
   * The queue answers an agent's seat over HTTP, and no other.
   */
  public function testQueueAnswersOverHttp(): void {
    $id = $this->project();
    $desk = $this->manager();
    $agent = $this->token('agent', Seat::AGENT, $id);
    $deskToken = $this->cockpit->seats->rotate('desk');
    $this->cockpit->tickets->create($id, 'Mine', 'feature', self::TEXT);
    $this->cockpit->tickets->create($id, 'Other', 'feature', self::TEXT);
    $this->cockpit->tickets->move($id, 'TICKET-1', 'ready', $desk);

    $none = $this->request('POST', '/work-items/v1/queue/next', $agent, ['ticket' => 'TICKET-2']);
    self::assertSame([200, NULL, 'TICKET-2 is not a ready ticket this seat may take.'], [
      $none->status,
      self::body($none)['ticket'],
      self::body($none)['why'],
    ]);

    $given = $this->request('POST', '/work-items/v1/queue/next', $agent, [
      'session' => ['cwd' => '/work/site', 'permission_mode' => 'default'],
    ]);
    self::assertSame([200, 'TICKET-1', 'default'], [
      $given->status,
      self::dig(self::body($given), 'ticket', 'id'),
      self::dig(self::body($given), 'session', 'permission_mode'),
    ]);
    self::assertStringStartsWith('Work on ticket TICKET-1: Mine', self::words(self::body($given)['first_prompt']), 'with what the agent is first told');

    self::assertSame(403, $this->request('POST', '/work-items/v1/queue/next', $deskToken)->status, 'a manager\'s seat starts no ticket');
    self::assertSame(401, $this->request('POST', '/work-items/v1/queue/next', 'no-such-token')->status);
    $refused = $this->request('POST', '/work-items/v1/queue/next', $agent, ['session' => ['permission_mode' => 'bypassPermissions']]);
    self::assertSame(200, $refused->status);
    self::assertNull(self::body($refused)['ticket'], 'the seat hosts a session already');
  }

}
