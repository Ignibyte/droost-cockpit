<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Tickets;

/**
 * The tickets: who may move one, how one is claimed, what is logged.
 */
final class TicketsTest extends CockpitTestCase {

  /**
   * A manager moves a ticket along the table, and only along it.
   */
  public function testManagerMovesTicketAlongTheTable(): void {
    $project = $this->project();
    $desk = $this->manager();
    $this->cockpit->tickets->create($project, 'One', 'feature');

    foreach (['ready', 'in_progress', 'review', 'done', 'ready', 'backlog'] as $to) {
      self::assertSame($to, $this->cockpit->tickets->move($project, 'TICKET-1', $to, $desk)['status']);
    }
    foreach (Tickets::MOVES as $from => $allowed) {
      self::assertNotContains($from, $allowed, 'no move leads to the state it starts from');
      self::assertSame([], array_diff($allowed, Tickets::STATES));
    }
  }

  /**
   * A move the table does not have is refused, and says where it can go.
   */
  public function testMoveOffTheTableIsRefused(): void {
    $project = $this->project();
    $desk = $this->manager();
    $this->cockpit->tickets->create($project, 'One', 'feature');

    try {
      $this->cockpit->tickets->move($project, 'TICKET-1', 'done', $desk);
      self::fail('backlog to done is not a move');
    }
    catch (CockpitError $e) {
      self::assertSame(409, $e->status);
      self::assertStringContainsString('ready or in_progress', $e->getMessage());
    }
    self::assertSame('backlog', $this->cockpit->tickets->get($project, 'TICKET-1')['status']);

    $this->expectException(CockpitError::class);
    $this->cockpit->tickets->move($project, 'TICKET-1', 'closed', $desk);
  }

  /**
   * An agent's seat never moves a ticket, to any state.
   */
  public function testAnAgentDoesNotMoveTicket(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'One', 'feature');

    foreach (['ready', 'in_progress', 'done'] as $to) {
      try {
        $this->cockpit->tickets->move($project, 'TICKET-1', $to, $agent);
        self::fail('an agent moved a ticket to ' . $to);
      }
      catch (CockpitError $e) {
        self::assertSame(403, $e->status);
      }
    }
    self::assertSame('backlog', $this->cockpit->tickets->get($project, 'TICKET-1')['status']);
  }

  /**
   * The queue is ordered by priority, then by number.
   */
  public function testTheQueueIsOrderedByPriorityThenNumber(): void {
    $project = $this->project();
    $desk = $this->manager();
    foreach (['One', 'Two', 'Three'] as $title) {
      $this->cockpit->tickets->create($project, $title, 'feature');
    }
    $this->cockpit->tickets->update($project, 'TICKET-3', ['priority' => 5], $desk);

    self::assertSame(['TICKET-3', 'TICKET-1', 'TICKET-2'], array_column($this->cockpit->tickets->list($project), 'id'));
  }

  /**
   * Two seats that each take the next ticket get different tickets.
   */
  public function testTwoSeatsNeverClaimTheSameTicket(): void {
    $project = $this->project();
    $desk = $this->manager();
    $one = $this->agent($project, 'agent-one');
    $two = $this->agent($project, 'agent-two');
    foreach (['One', 'Two', 'Three'] as $title) {
      $this->cockpit->tickets->create($project, $title, 'feature');
    }
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $this->cockpit->tickets->move($project, 'TICKET-2', 'ready', $desk);

    $first = $this->cockpit->tickets->claim($project, NULL, $one);
    $second = $this->cockpit->tickets->claim($project, NULL, $two);
    $third = $this->cockpit->tickets->claim($project, NULL, $two);

    self::assertIsArray($first);
    self::assertIsArray($second);
    self::assertSame(['TICKET-1', 'agent-one'], [$first['id'], $first['assignee']]);
    self::assertSame(['TICKET-2', 'agent-two'], [$second['id'], $second['assignee']]);
    self::assertNull($third, 'TICKET-3 is in backlog, so nothing is ready');
    self::assertSame('ready', $first['status'], 'claiming does not move the ticket');
  }

  /**
   * A ticket another seat holds, or one not ready, is not claimed.
   */
  public function testHeldOrUnreadyTicketIsNotClaimed(): void {
    $project = $this->project();
    $desk = $this->manager();
    $one = $this->agent($project, 'agent-one');
    $two = $this->agent($project, 'agent-two');
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $this->cockpit->tickets->create($project, 'Two', 'feature');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $this->cockpit->tickets->claim($project, 'TICKET-1', $one);

    self::assertSame('agent-one', $this->cockpit->tickets->claim($project, 'TICKET-1', $one)['assignee'] ?? NULL, 'claiming one\'s own again is fine');
    foreach (['TICKET-1' => 'held by agent-one', 'TICKET-2' => 'is backlog'] as $key => $why) {
      try {
        $this->cockpit->tickets->claim($project, $key, $two);
        self::fail($key . ' was claimed');
      }
      catch (CockpitError $e) {
        self::assertSame(409, $e->status);
        self::assertStringContainsString($why, $e->getMessage());
      }
    }
  }

  /**
   * The holder lets go of its ticket; another agent's seat cannot.
   */
  public function testOnlyTheHolderOrManagerReleases(): void {
    $project = $this->project();
    $desk = $this->manager();
    $one = $this->agent($project, 'agent-one');
    $two = $this->agent($project, 'agent-two');
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $this->cockpit->tickets->claim($project, 'TICKET-1', $one);

    try {
      $this->cockpit->tickets->release($project, 'TICKET-1', $two);
      self::fail('another seat released the ticket');
    }
    catch (CockpitError $e) {
      self::assertSame(403, $e->status);
    }
    self::assertNull($this->cockpit->tickets->release($project, 'TICKET-1', $one, 'blocked on a decision')['assignee']);
    self::assertSame('agent-two', $this->cockpit->tickets->assign($project, 'TICKET-1', $two, $desk)['assignee']);
    self::assertNull($this->cockpit->tickets->release($project, 'TICKET-1', $desk)['assignee']);
  }

  /**
   * An agent edits a ticket before work starts, and never its priority.
   */
  public function testAnAgentEditsOnlyBeforeWorkStarts(): void {
    $project = $this->project();
    $desk = $this->manager();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'One', 'feature', 'Old.');

    self::assertSame('New.', $this->cockpit->tickets->update($project, 'TICKET-1', ['body' => 'New.'], $agent)['body']);
    try {
      $this->cockpit->tickets->update($project, 'TICKET-1', ['priority' => 9], $agent);
      self::fail('an agent set a priority');
    }
    catch (CockpitError $e) {
      self::assertSame(403, $e->status);
    }
    $this->cockpit->tickets->move($project, 'TICKET-1', 'in_progress', $desk);
    try {
      $this->cockpit->tickets->update($project, 'TICKET-1', ['body' => 'Rewritten mid-run.'], $agent);
      self::fail('an agent edited a ticket in progress');
    }
    catch (CockpitError $e) {
      self::assertSame(403, $e->status);
    }
    self::assertSame('New.', $this->cockpit->tickets->get($project, 'TICKET-1')['body']);
    $extra = $this->cockpit->tickets->update($project, 'TICKET-1', ['extra' => ['topic' => 'news', 'spec' => 'SPEC-2']], $desk)['extra'];
    self::assertSame(['topic' => 'news', 'spec' => 'SPEC-2'], $extra);
    self::assertSame(['spec' => 'SPEC-2'], $this->cockpit->tickets->update($project, 'TICKET-1', ['extra' => ['topic' => NULL]], $desk)['extra']);
  }

  /**
   * Everything that happens to a ticket is in its log, in order.
   */
  public function testTicketsLogSaysWhatHappened(): void {
    $project = $this->project();
    $desk = $this->manager();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'One', 'feature', '', $agent);
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk, 'the client asked for it');
    $this->cockpit->tickets->claim($project, 'TICKET-1', $agent);
    $this->cockpit->tickets->comment($project, 'TICKET-1', 'The menu block is in the header region.', $agent);

    $history = $this->cockpit->tickets->history($project, 'TICKET-1');

    self::assertSame(['created', 'moved', 'claimed', 'comment'], array_column($history, 'kind'));
    self::assertSame(['agent', 'desk', 'agent', 'agent'], array_column($history, 'actor'));
    self::assertSame(['backlog', 'ready', 'the client asked for it'], [
      $history[1]['from'],
      $history[1]['to'],
      $history[1]['text'],
    ]);
    self::assertSame('The menu block is in the header region.', $history[3]['text']);
  }

  /**
   * Each project numbers its own tickets, with its own prefix.
   */
  public function testEachProjectNumbersItsOwnTickets(): void {
    $one = $this->project('one');
    $this->cockpit->projects->create('two', 'Two', '', '', 'SITE');
    $two = $this->cockpit->projects->id('two');

    self::assertSame('TICKET-1', $this->cockpit->tickets->create($one, 'A', 'feature')['id']);
    self::assertSame('SITE-1', $this->cockpit->tickets->create($two, 'B', 'feature')['id']);
    self::assertSame('TICKET-2', $this->cockpit->tickets->create($one, 'C', 'feature')['id']);
    self::assertNull($this->cockpit->tickets->find($two, 'TICKET-1'));
  }

}
