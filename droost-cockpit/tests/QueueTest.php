<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Operator;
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
    $this->cockpit->seats->setSessionBudget($scene['one']->name, 2.5, new Operator());

    $given = $this->cockpit->queue->next($scene['one'], ['session' => ['cwd' => '/work/site', 'host' => 'studio.local']]);

    self::assertSame(['TICKET-1', 'one', ''], [
      self::dig($given, 'ticket', 'id'),
      self::dig($given, 'ticket', 'assignee'),
      $given['why'],
    ]);
    self::assertSame(2.5, $given['session_budget_usd']);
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
   * A draft spec kept for a ticket from a run does not hold the ticket.
   */
  public function testKeptDraftSpecDoesNotHoldItsTicket(): void {
    $scene = $this->scene(1);
    $id = $scene['id'];
    $kept = $this->cockpit->specs->keep($id, 'TICKET-1', "# The footer\n\nWho built the site.", '', 'run-0a1b2c3d4e5f', $scene['one']);
    self::assertSame(['spec' => 'ticket-1', 'revision' => 1, 'changed' => TRUE], $kept);
    self::assertSame('draft', $this->cockpit->specs->get($id, 'ticket-1')['status']);

    $look = $this->cockpit->queue->look($scene['project']);
    self::assertTrue($look['queue'][0]['passes']);
    self::assertSame([], array_filter($look['queue'][0]['findings'], static fn (ReadinessFinding $f): bool => !$f->passes));
    self::assertSame('TICKET-1', $this->next($scene['one'])[0], 'the queue gives it: the kept spec is found by its name, not built');

    // The same spec, once the ticket names it as the one it builds, holds.
    $this->cockpit->tickets->create($id, 'Builds it', 'feature', self::TEXT);
    $this->cockpit->tickets->linkSpec($id, 'TICKET-2', $this->cockpit->specs->entity($id, 'ticket-1'), $scene['desk']);
    $this->cockpit->tickets->move($id, 'TICKET-2', 'ready', $scene['desk']);
    self::assertFalse($this->cockpit->queue->passes($this->cockpit->tickets->entity($id, 'TICKET-2')));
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

  /**
   * Two projects, demo and other, with three ready tickets and three agents.
   *
   * @return array{admin: \Droost\Cockpit\Entity\User, desk: \Droost\Cockpit\Entity\Seat, seats: array<string, \Droost\Cockpit\Entity\Seat>}
   *   An admin, a manager's seat, and the agents' seats by name: demo-one,
   *   demo-two, demo-three, other-one, other-two and other-three.
   */
  private function two(): array {
    $admin = $this->person('ada', 'Ada', TRUE);
    $desk = $this->manager();
    $seats = [];
    foreach (['demo', 'other'] as $slug) {
      $id = $this->project($slug);
      for ($n = 1; $n <= 3; $n++) {
        $this->cockpit->tickets->create($id, 'Ticket ' . $n, 'feature', self::TEXT);
        $this->cockpit->tickets->move($id, 'TICKET-' . $n, 'ready', $desk);
      }
      foreach (['one', 'two', 'three'] as $name) {
        $seats[$slug . '-' . $name] = $this->agent($id, $slug . '-' . $name);
      }
    }
    return ['admin' => $admin, 'desk' => $desk, 'seats' => $seats];
  }

  /**
   * A seat is given its ticket with a session; the session's id.
   */
  private function open(Seat $seat): int {
    $given = $this->cockpit->queue->next($seat, ['session' => ['cwd' => '/work/site']]);
    return self::whole(self::dig($given, 'session', 'id'));
  }

  /**
   * A second connection to the test's database: another process.
   */
  private function elsewhere(): \PDO {
    $params = $this->cockpit->unit->em->getConnection()->getParams();
    $read = static fn (string $key, string $default): string => is_scalar($params[$key] ?? NULL) ? (string) $params[$key] : $default;
    return new \PDO(
      sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $read('host', '127.0.0.1'), (int) $read('port', '3306'), $read('dbname', 'cockpit_test')),
      $read('user', 'root'),
      $read('password', ''),
    );
  }

  /**
   * Over all projects, no more are worked at once than the cockpit allows.
   */
  public function testLimitAtOnceHoldsOverAllProjects(): void {
    ['admin' => $admin, 'seats' => $seats] = $this->two();
    $this->cockpit->queue->setOverAll(['at_once' => 3], $admin);
    $first = $this->open($seats['demo-one']);
    $this->open($seats['demo-two']);
    $this->open($seats['other-one']);

    $reached = '3 tickets are being worked over all projects, and the cockpit allows 3 at once.';
    self::assertSame([NULL, $reached], $this->next($seats['other-two']), 'a seat of the project with room of its own');
    self::assertSame([NULL, $reached], $this->next($seats['demo-three']));
    $token = $this->cockpit->seats->rotate('other-three');
    $answer = $this->request('POST', '/work-items/v1/queue/next', $token);
    self::assertSame([200, NULL, $reached], [$answer->status, self::body($answer)['ticket'], self::body($answer)['why']]);
    $demo = $this->cockpit->projects->id('demo');
    $holder = fn (string $key): ?string => $this->cockpit->tickets->entity($demo, $key)->assignee?->name;
    self::assertSame(['demo-one', 'demo-two', NULL], array_map($holder, ['TICKET-1', 'TICKET-2', 'TICKET-3']), 'nothing was handed out');

    // Once fewer are being worked, the next seat that asks is given one.
    $this->cockpit->sessions->sync($seats['demo-one'], $first, ['status' => 'done']);
    $given = $this->cockpit->queue->next($seats['other-two'], ['session' => ['cwd' => '/work/site']]);
    self::assertSame('TICKET-2', self::dig($given, 'ticket', 'id'));
    self::assertSame([NULL, $reached], $this->next($seats['demo-three']), 'and then the limit is reached again');
  }

  /**
   * Over all projects, nothing new starts once a day has cost its limit.
   */
  public function testDayCostHoldsOverAllProjects(): void {
    ['admin' => $admin, 'seats' => $seats] = $this->two();
    $demo = $this->open($seats['demo-one']);
    $other = $this->open($seats['other-one']);
    $this->cockpit->sessions->sync($seats['demo-one'], $demo, [
      'status' => 'running',
      'cost_usd' => 1.5,
      'narrator_cost_usd' => 0.5,
    ]);
    $this->cockpit->sessions->sync($seats['other-one'], $other, ['status' => 'running', 'cost_usd' => 2.1]);
    $this->cockpit->queue->setOverAll(['day_budget_usd' => 4], $admin);

    $reached = 'today\'s sessions over all projects have cost $4.10 of the $4.00 a day may cost over all projects: nothing new starts until tomorrow (UTC), or until an admin raises the limit.';
    self::assertSame([NULL, $reached], $this->next($seats['demo-two']));
    self::assertSame([NULL, $reached], $this->next($seats['other-two']));

    // What is open goes on: it is neither paused nor stopped, and its cost
    // is still kept.
    $this->cockpit->sessions->sync($seats['demo-one'], $demo, ['status' => 'running', 'cost_usd' => 1.75]);
    self::assertSame(['running', 'running'], $this->cockpit->unit->em->getConnection()->fetchFirstColumn('SELECT status FROM agent_sessions ORDER BY id'));
    self::assertSame(0, $this->rows('session_commands'), 'nothing was sent to pause or stop a session');
    self::assertStringContainsString('have cost $4.35 of the $4.00', $this->next($seats['demo-two'])[1]);

    // Raised, the next seat that asks is given its ticket.
    $this->cockpit->queue->setOverAll(['day_budget_usd' => 10], $admin);
    self::assertSame('TICKET-2', $this->next($seats['demo-two'])[0]);
    // Lifted, too.
    $this->cockpit->queue->setOverAll(['day_budget_usd' => 4], $admin);
    self::assertNull($this->next($seats['other-two'])[0]);
    $this->cockpit->queue->setOverAll(['day_budget_usd' => NULL], $admin);
    self::assertSame('TICKET-2', $this->next($seats['other-two'])[0]);
  }

  /**
   * A project's own limits hold, and are the reason said before the cockpit's.
   */
  public function testProjectsOwnReasonsComeFirst(): void {
    ['admin' => $admin, 'desk' => $desk, 'seats' => $seats] = $this->two();
    $other = $this->cockpit->projects->entity($this->cockpit->projects->id('other'));
    $this->open($seats['demo-one']);
    $this->cockpit->queue->setOverAll(['at_once' => 1], $admin);
    $cockpits = '1 ticket is being worked over all projects, and the cockpit allows 1 at once.';
    self::assertSame([NULL, $cockpits], $this->next($seats['other-one']));

    // A held queue.
    $this->cockpit->queue->setLimits($other, ['held' => TRUE], $desk);
    self::assertSame([NULL, 'the queue is held by desk (a seat): nothing starts until it is released.'], $this->next($seats['other-one']));
    self::assertSame('The queue is held by desk (a seat): nothing starts until it is released.', $this->cockpit->queue->look($other)['verdict']);
    $this->cockpit->queue->setLimits($other, ['held' => FALSE], $desk);

    // The project's own limit at once.
    $this->cockpit->queue->setOverAll(['at_once' => 2], $admin);
    $session = $this->open($seats['other-one']);
    $this->cockpit->queue->setOverAll(['at_once' => 1], $admin);
    $this->cockpit->queue->setLimits($other, ['at_once' => 1], $desk);
    self::assertSame([NULL, '1 ticket is being worked, and the project allows 1 at once.'], $this->next($seats['other-two']));
    self::assertSame('1 ticket is being worked, and the project allows 1 at once.', $this->cockpit->queue->look($other)['verdict']);

    // The project's own day.
    $this->cockpit->queue->setLimits($other, ['at_once' => 0, 'day_budget_usd' => 1], $desk);
    $this->cockpit->sessions->sync($seats['other-one'], $session, ['status' => 'running', 'cost_usd' => 1.2]);
    $own = 'today\'s sessions have cost $1.20 of the $1.00 a day may cost: the queue goes on tomorrow (UTC), or when the limit is raised.';
    self::assertSame([NULL, $own], $this->next($seats['other-two']));

    // A seat that is at work is told that first.
    self::assertSame([NULL, sprintf('this seat hosts session %d on TICKET-1 already: one at a time.', $session)], $this->next($seats['other-one']));

    // Without the project's own, the cockpit's is said.
    $this->cockpit->queue->setLimits($other, ['day_budget_usd' => NULL], $desk);
    self::assertSame([NULL, '2 tickets are being worked over all projects, and the cockpit allows 1 at once.'], $this->next($seats['other-two']));

    // What one session may cost is the seat's, whatever holds over all.
    $this->cockpit->queue->setOverAll(['at_once' => 0], $admin);
    $this->cockpit->seats->setSessionBudget($seats['other-two']->name, 2.5, $admin);
    $given = $this->cockpit->queue->next($seats['other-two'], ['session' => ['cwd' => '/work/site']]);
    self::assertSame(['TICKET-2', 2.5, 2.5], [
      self::dig($given, 'ticket', 'id'),
      $given['session_budget_usd'],
      self::dig($given, 'session', 'budget_usd'),
    ]);
  }

  /**
   * Only an admin sets the limits over all projects, to what is allowed.
   */
  public function testOnlyAnAdminSetsTheLimitsOverAllProjects(): void {
    $id = $this->project();
    $admin = $this->person('ada', 'Ada', TRUE);
    $none = ['at_once' => 0, 'day_budget_usd' => NULL, 'changed_by' => NULL, 'changed_at' => NULL];
    self::assertSame($none, $this->cockpit->queue->overAllLimits(), 'until an admin sets one, there is no limit');
    self::assertSame([
      'at_once' => 0,
      'day_budget_usd' => NULL,
      'changed_by' => NULL,
      'changed_at' => NULL,
      'working' => 0,
      'spent_today' => 0.0,
      'stopped' => NULL,
    ], $this->cockpit->queue->overAll());

    // Nobody but an admin: no seat, a manager's included, no member and not
    // the cockpit's own command line.
    foreach ([
      'a manager\'s seat' => $this->manager(),
      'a manager\'s seat bound to the project' => $this->manager('bound', $id),
      'an agent\'s seat' => $this->agent($id),
      'a member' => $this->member('rae', 'Rae'),
      'the operator' => new Operator(),
    ] as $who => $by) {
      try {
        $this->cockpit->queue->setOverAll(['at_once' => 3, 'day_budget_usd' => 4], $by);
        self::fail($who . ' set the limits over all projects');
      }
      catch (CockpitError $refused) {
        self::assertSame(403, $refused->status, $who);
        self::assertSame('the limits over all projects are an admin\'s: an admin sets them on the Projects page, and no seat sets them.', $refused->getMessage(), $who);
      }
      self::assertSame($none, $this->cockpit->queue->overAllLimits(), $who);
    }

    $set = $this->cockpit->queue->setOverAll(['at_once' => 3, 'day_budget_usd' => 4.5], $admin);
    self::assertSame([3, 4.5, 'Ada'], [$set['at_once'], $set['day_budget_usd'], $set['changed_by']]);
    self::assertNotNull($set['changed_at']);
    self::assertSame($set, $this->cockpit->queue->overAllLimits());

    $count = 'how many tickets may be worked at once over all projects is a whole number from 0 to 500; 0 is no limit.';
    $amount = 'what a day may cost over all projects is a number of US dollars from 0 to 1000000; 0 or nothing is no limit.';
    foreach ([
      [['at_once' => -1], $count],
      [['at_once' => 501], $count],
      [['at_once' => '3'], $count],
      [['at_once' => 2.5], $count],
      [['at_once' => NULL], $count],
      [['day_budget_usd' => -0.01], $amount],
      [['day_budget_usd' => 1000000.01], $amount],
      [['day_budget_usd' => 'lots'], $amount],
      [['day_budget_usd' => INF], $amount],
      [['day_budget_usd' => NAN], $amount],
      [['at_once' => 5, 'day_budget_usd' => 'lots'], $amount],
      [[], 'nothing to set: give at_once or day_budget_usd.'],
    ] as $n => [$changes, $said]) {
      try {
        $this->cockpit->queue->setOverAll($changes, $admin);
        self::fail(sprintf('change %d was let through', $n));
      }
      catch (CockpitError $refused) {
        self::assertSame([400, $said], [$refused->status, $refused->getMessage()], sprintf('change %d', $n));
      }
      self::assertSame($set, $this->cockpit->queue->overAllLimits(), sprintf('after change %d the limits are as they were', $n));
    }

    // The ends of what is allowed, and 0 or nothing for no limit.
    $top = $this->cockpit->queue->setOverAll(['at_once' => 500, 'day_budget_usd' => 1000000], $admin);
    self::assertSame([500, 1000000.0], [$top['at_once'], $top['day_budget_usd']]);
    $off = $this->cockpit->queue->setOverAll(['at_once' => 0, 'day_budget_usd' => 0], $admin);
    self::assertSame([0, NULL, 'Ada'], [$off['at_once'], $off['day_budget_usd'], $off['changed_by']]);
    $this->cockpit->queue->setOverAll(['day_budget_usd' => 7], $admin);
    self::assertNull($this->cockpit->queue->setOverAll(['day_budget_usd' => NULL], $admin)['day_budget_usd']);
    self::assertSame(1, $this->rows('cockpit_limits'), 'one row for the whole cockpit');
  }

  /**
   * One request for work is decided at a time, over all projects.
   */
  public function testOneRequestForWorkIsDecidedAtOnce(): void {
    ['admin' => $admin, 'seats' => $seats] = $this->two();
    $this->cockpit->queue->setOverAll(['at_once' => 2], $admin);
    $this->open($seats['demo-one']);

    // Another connection holds the cockpit's row, as a request being
    // decided does. A seat of the same project and one of another wait for
    // it, and give up after a second.
    $main = $this->cockpit->unit->em->getConnection();
    $other = $this->elsewhere();
    $other->beginTransaction();
    $other->query('SELECT id FROM cockpit_limits WHERE id = 1 FOR UPDATE');
    $main->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
    try {
      foreach (['demo-two', 'other-one'] as $name) {
        $began = microtime(TRUE);
        try {
          $this->cockpit->queue->next($seats[$name], ['session' => ['cwd' => '/work/site']]);
          self::fail($name . ' was decided while another request was');
        }
        catch (LockWaitTimeoutException) {
          self::assertGreaterThanOrEqual(0.9, microtime(TRUE) - $began, $name . ' waited');
        }
      }
    }
    finally {
      $main->executeStatement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
      $other->rollBack();
      $other = NULL;
    }
    self::assertSame(1, $this->rows('agent_sessions'), 'neither was given a session');
    self::assertSame(1, self::whole($main->fetchOne('SELECT COUNT(*) FROM tickets WHERE assignee_seat_id IS NOT NULL')), 'nor a ticket');

    // Let go, the two ask in turn with one place left: one is given a
    // ticket, the other is told the limit is reached.
    $given = $this->cockpit->queue->next($seats['other-one'], ['session' => ['cwd' => '/work/site']]);
    self::assertSame('TICKET-1', self::dig($given, 'ticket', 'id'));
    self::assertSame([NULL, '2 tickets are being worked over all projects, and the cockpit allows 2 at once.'], $this->next($seats['demo-two']));
  }

}
