<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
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

    $this->cockpit->specs->mark($id, 'footer', 'approved', $this->person());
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
    $this->cockpit->tickets->move($id, 'TICKET-1', 'done', $this->person());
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

    self::assertSame(403, $this->request('POST', '/work-items/v1/queue/next', $deskToken)->status, 'a manager\'s seat starts no ticket');
    self::assertSame(401, $this->request('POST', '/work-items/v1/queue/next', 'no-such-token')->status);
    $refused = $this->request('POST', '/work-items/v1/queue/next', $agent, ['session' => ['permission_mode' => 'bypassPermissions']]);
    self::assertSame(200, $refused->status);
    self::assertNull(self::body($refused)['ticket'], 'the seat hosts a session already');
  }

}
