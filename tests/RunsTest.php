<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;

/**
 * What the cockpit reads from a run's events.
 */
final class RunsTest extends CockpitTestCase {

  /**
   * A run moves its ticket to in_progress and review, and never to done.
   */
  public function testRunMovesItsTicket(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'One', 'feature');

    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started', ['preset' => 'high', 'mode' => 'agentic']),
      self::event(2, 'phase.began', ['phase' => 'plan']),
    ]);
    $started = $this->cockpit->tickets->get($project, 'TICKET-1');
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(3, 'phase.began', ['phase' => 'complete']),
      self::event(4, 'run.completed', ['outcome' => ['outcome' => 'completed']]),
    ]);
    $completed = $this->cockpit->tickets->get($project, 'TICKET-1');

    self::assertSame(['in_progress', 'agent'], [$started['status'], $started['assignee']]);
    self::assertSame('review', $completed['status']);
    $run = $this->cockpit->runs->list($project)[0];
    self::assertSame(['run-8c2d4e6f1a3b', 'TICKET-1', 'agent', 'completed', 'complete'], [
      $run['run_id'],
      $run['ticket'],
      $run['seat'],
      $run['status'],
      $run['phase'],
    ]);
    self::assertSame(['preset' => 'high', 'mode' => 'agentic'], $run['levers']);
    $moves = array_values(array_filter($this->cockpit->tickets->history($project, 'TICKET-1'), static fn (array $entry): bool => $entry['kind'] === 'moved'));
    self::assertSame(['droost', 'droost'], array_column($moves, 'actor'));
    self::assertSame('run run-8c2d4e6f1a3b started', $moves[0]['text']);
  }

  /**
   * Events sent twice are read once: the ticket is not moved again.
   */
  public function testResentBatchChangesNothing(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $batch = [self::event(1, 'run.started'), self::event(2, 'run.completed', ['outcome' => []])];
    $this->cockpit->runs->ingest($project, $agent, $batch);
    $this->cockpit->tickets->move($project, 'TICKET-1', 'done', $desk, 'accepted');

    self::assertSame(['accepted' => 0, 'duplicates' => 2], $this->cockpit->runs->ingest($project, $agent, $batch));
    self::assertSame('done', $this->cockpit->tickets->get($project, 'TICKET-1')['status']);
  }

  /**
   * A run on a ticket that is done leaves it done, and says so in its log.
   */
  public function testRunDoesNotReopenDoneTicket(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $this->cockpit->tickets->create($project, 'One', 'feature');
    foreach (['ready', 'in_progress', 'review', 'done'] as $to) {
      $this->cockpit->tickets->move($project, 'TICKET-1', $to, $desk);
    }

    $this->cockpit->runs->ingest($project, $agent, [self::event(1, 'run.started')]);

    self::assertSame('done', $this->cockpit->tickets->get($project, 'TICKET-1')['status']);
    $history = $this->cockpit->tickets->history($project, 'TICKET-1');
    self::assertSame('run run-8c2d4e6f1a3b started; the ticket stays done.', end($history)['text'] ?? NULL);
  }

  /**
   * A ticket in review goes back to in_progress when a new run starts.
   */
  public function testNewRunOnTicketInReviewIsRework(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started'),
      self::event(2, 'run.completed', ['outcome' => []]),
    ]);

    $this->cockpit->runs->ingest($project, $agent, [self::event(3, 'run.started', [], 'run-second')]);

    self::assertSame('in_progress', $this->cockpit->tickets->get($project, 'TICKET-1')['status']);
    self::assertSame(['run-second', 'run-8c2d4e6f1a3b'], array_column($this->cockpit->runs->list($project), 'run_id'));
    self::assertSame(['run-second'], array_column($this->cockpit->runs->list($project, 'active'), 'run_id'));
  }

  /**
   * An attempt's failing gates are the run's, until the next attempt.
   */
  public function testRunShowsTheGatesFailingNow(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $report = static fn (string $phpunit): array => [
      'phase' => 'code',
      'advance' => $phpunit === 'passed',
      'gates' => [
        ['gate' => 'phpcs', 'status' => 'passed', 'summary' => ''],
        ['gate' => 'phpunit', 'status' => $phpunit, 'summary' => $phpunit === 'failed' ? '2 tests failed' : ''],
        ['gate' => 'playwright', 'status' => 'skipped', 'summary' => ''],
      ],
    ];

    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started'),
      self::event(2, 'phase.attempted', ['phase' => 'code', 'attempt' => 1, 'report' => $report('failed')]),
    ]);
    $failing = $this->cockpit->runs->list($project)[0];
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(3, 'phase.attempted', ['phase' => 'code', 'attempt' => 2, 'report' => $report('passed')]),
    ]);
    $passing = $this->cockpit->runs->list($project)[0];

    self::assertSame([['gate' => 'phpunit', 'status' => 'failed', 'summary' => '2 tests failed']], $failing['failing']);
    self::assertSame(['code', 1], [$failing['phase'], $failing['attempts']]);
    self::assertSame([[], 2], [$passing['failing'], $passing['attempts']]);
    $events = $this->cockpit->runs->get($project, 'run-8c2d4e6f1a3b')['events'];
    self::assertIsArray($events);
    self::assertSame('code, attempt 1: failing phpunit', self::dig($events, 1, 'summary'));
    self::assertSame('code, attempt 2: every gate passed', self::dig($events, 2, 'summary'));
  }

  /**
   * A paused run's question is open until a person answers it.
   */
  public function testQuestionWaitsForPerson(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $asked = self::event(2, 'question.asked', [
      'question_id' => 'q-code-1',
      'question' => [
        'phase' => 'code',
        'headline' => 'phpunit keeps failing',
        'question' => 'Carry on or stop?',
        'options' => ['Carry on', 'Stop the run'],
      ],
    ]);
    $this->cockpit->runs->ingest($project, $agent, [self::event(1, 'run.started'), $asked]);

    $open = $this->cockpit->runs->questions($project);
    self::assertCount(1, $open);
    self::assertSame("phpunit keeps failing\n\nCarry on or stop?", $open[0]['question']);
    self::assertSame(['Carry on', 'Stop the run'], $open[0]['options']);
    self::assertSame('TICKET-1', $open[0]['ticket']);
    self::assertSame('waiting', $this->cockpit->runs->list($project)[0]['status']);

    try {
      $this->cockpit->runs->answer(self::whole($open[0]['id']), 'Carry on', $agent);
      self::fail('an agent answered a question');
    }
    catch (CockpitError $e) {
      self::assertSame(403, $e->status);
    }
    $answered = $this->cockpit->runs->answer(self::whole($open[0]['id']), 'Carry on', $desk);
    self::assertSame(['answered', 'Carry on', 'desk', FALSE], [
      $answered['status'],
      $answered['answer'],
      $answered['answered_by'],
      $answered['delivered'],
    ]);
    self::assertSame([], $this->cockpit->runs->questions($project));
    self::assertCount(1, $this->cockpit->runs->pendingAnswers($project));

    // The project took the answer and its own event says so.
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(3, 'question.answered', ['question_id' => 'q-code-1', 'answer' => 'Carry on']),
    ]);
    self::assertSame([], $this->cockpit->runs->pendingAnswers($project));
    self::assertSame('running', $this->cockpit->runs->list($project)[0]['status']);
    self::assertTrue($this->cockpit->runs->questions($project, 'answered')[0]['delivered']);
  }

  /**
   * A question answered in the project is closed here as the project's.
   */
  public function testAnAnswerGivenInTheProjectClosesTheQuestion(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'question.asked', ['question_id' => 'q-1', 'question' => ['question' => 'Which menu?']]),
      self::event(2, 'question.answered', ['question_id' => 'q-1', 'answer' => 'Main']),
    ]);

    $question = $this->cockpit->runs->questions($project, 'all')[0];
    self::assertSame(['answered', 'Main', 'the project'], [
      $question['status'],
      $question['answer'],
      $question['answered_by'],
    ]);
    self::assertSame([], $this->cockpit->runs->pendingAnswers($project));
    $this->expectException(CockpitError::class);
    $this->cockpit->runs->answer(self::whole($question['id']), 'Footer', $desk);
  }

  /**
   * An intake's questions replace the ones still pending.
   */
  public function testAnIntakesQuestionsReplaceThosePending(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $ask = static fn (int $seq, array $questions): array => self::event($seq, 'intake.asked', [
      'intake_id' => 'intake-1',
      'asked_at' => 'now',
      'questions' => $questions,
    ], 'intake-1', NULL);
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'intake.opened', [
        'intake_id' => 'intake-1',
        'request' => 'Build me a site off this html',
        'source' => 'design/',
      ], 'intake-1', NULL),
      $ask(2, [
        ['id' => 'Q1', 'question' => 'Is the blog a content type?', 'options' => ['Yes', 'No'], 'recommended' => 0],
        ['id' => 'Q2', 'question' => 'One menu or two?', 'options' => ['One', 'Two'], 'recommended' => 1],
      ]),
    ]);
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(3, 'intake.answered', [
        'intake_id' => 'intake-1',
        'question' => 'Is the blog a content type?',
        'answer' => 'Yes',
        'via' => 'terminal',
      ], 'intake-1', NULL),
      $ask(4, [
        ['id' => 'approval', 'question' => 'Approve this roadmap?', 'options' => ['Yes', 'No'], 'recommended' => 0],
      ]),
    ]);

    $open = $this->cockpit->runs->questions($project);
    self::assertSame(['approval'], array_column($open, 'ref'));
    self::assertSame(['intake', 0], [$open[0]['kind'], $open[0]['recommended']]);
    $all = array_column($this->cockpit->runs->questions($project, 'all'), 'status', 'ref');
    self::assertSame(['Q1' => 'answered', 'Q2' => 'withdrawn', 'approval' => 'open'], $all);
    $run = $this->cockpit->runs->list($project)[0];
    self::assertSame(['intake', 'waiting', NULL], [$run['kind'], $run['status'], $run['ticket']]);
  }

  /**
   * A reset run stops being active, and its ticket's log says so.
   */
  public function testResetRunIsNoLongerActive(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $this->cockpit->runs->ingest($project, $agent, [self::event(1, 'run.started')]);

    $this->cockpit->runs->ingest($project, $agent, [self::event(2, 'run.reset', ['archived_run_id' => 'run-8c2d4e6f1a3b'])]);

    self::assertSame([], $this->cockpit->runs->list($project, 'active'));
    self::assertSame('reset', $this->cockpit->runs->list($project)[0]['status']);
    self::assertSame('in_progress', $this->cockpit->tickets->get($project, 'TICKET-1')['status'], 'putting it back in the queue is a person\'s move');
    $history = $this->cockpit->tickets->history($project, 'TICKET-1');
    self::assertSame('run run-8c2d4e6f1a3b was reset before it completed.', end($history)['text'] ?? NULL);
  }

  /**
   * Events for a ticket the cockpit does not have are kept all the same.
   */
  public function testEventsForAnUnknownTicketAreKept(): void {
    $project = $this->project();
    $agent = $this->agent($project);

    $counts = $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started', [], 'run-x', 'TICKET-404'),
      self::event(2, 'weather.changed', ['to' => 'rain'], 'run-x', 'TICKET-404'),
    ]);

    self::assertSame(['accepted' => 2, 'duplicates' => 0], $counts);
    self::assertSame('TICKET-404', $this->cockpit->runs->list($project)[0]['ticket']);
    $whole = $this->cockpit->runs->get($project, 'run-x', TRUE)['events'];
    self::assertIsArray($whole);
    self::assertSame(['to' => 'rain'], self::dig($whole, 1, 'payload'));
  }

}
