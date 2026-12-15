<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Health;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Web\Check\RunsCheck;
use Symfony\Component\DomCrawler\Crawler;

/**
 * What the cockpit reads from a run's events.
 */
final class RunsTest extends CockpitTestCase {

  /**
   * The live run's attempt at code, as droost relayed it.
   *
   * @return array<string, mixed>
   *   The phase.attempted payload.
   */
  private static function droostAttempt(): array {
    $payload = json_decode((string) file_get_contents(__DIR__ . '/fixtures/droost-attempt.json'), TRUE);
    self::assertIsArray($payload);
    $record = [];
    foreach ($payload as $key => $value) {
      $record[(string) $key] = $value;
    }
    return $record;
  }

  /**
   * A phase.attempted payload.
   *
   * @param string $phase
   *   The phase.
   * @param int $attempt
   *   The attempt.
   * @param list<array<string, mixed>> $gates
   *   Its report's gates.
   *
   * @return array<string, mixed>
   *   The payload.
   */
  private static function attempted(string $phase, int $attempt, array $gates): array {
    return ['phase' => $phase, 'attempt' => $attempt, 'report' => ['phase' => $phase, 'gates' => $gates]];
  }

  /**
   * The line a run's event reads as.
   */
  private function line(int $project, string $runId, int $index): string {
    $events = $this->cockpit->runs->get($project, $runId)['events'];
    self::assertIsArray($events);
    $line = self::dig($events, $index, 'summary');
    self::assertIsString($line);
    return $line;
  }

  /**
   * What a tool answers, decoded.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who calls.
   * @param string $tool
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   *
   * @return array<array-key, mixed>
   *   The answer.
   */
  private function tool(Seat $seat, string $tool, array $arguments = []): array {
    $answer = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => ['name' => $tool, 'arguments' => $arguments],
    ], $seat);
    $text = self::dig($answer, 'result', 'content', 0, 'text');
    self::assertIsString($text);
    self::assertFalse(self::dig($answer, 'result', 'isError'), $text);
    $data = json_decode($text, TRUE);
    self::assertIsArray($data);
    return $data;
  }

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
    self::assertSame('code, attempt 1: failing phpunit; 1 passed, 1 skipped', self::dig($events, 1, 'summary'));
    self::assertSame('code, attempt 2: no gate failed; 2 passed, 1 skipped', self::dig($events, 2, 'summary'));
  }

  /**
   * The live run's attempt fails only the two gates that could not run.
   *
   * The fixture is the phase.attempted of run-72cb055f19f8 at code, attempt
   * 1, from docs/live-run.md: phpcs and phpstan could not run, house_rules
   * passed and six gates were off.
   */
  public function testTheLiveRunsAttemptFailsOnlyTheGatesThatCouldNotRun(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $attempt = self::droostAttempt();
    $gates = self::dig($attempt, 'report', 'gates');
    self::assertIsArray($gates);
    self::assertCount(9, $gates);
    $expected = [];
    foreach ([0, 1] as $index) {
      $expected[] = [
        'gate' => self::dig($gates, $index, 'gate'),
        'status' => 'error-tool-missing',
        'summary' => self::dig($gates, $index, 'summary'),
      ];
    }

    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started', ['preset' => 'low', 'mode' => 'agentic'], 'run-72cb055f19f8'),
      self::event(2, 'phase.attempted', $attempt, 'run-72cb055f19f8'),
    ]);

    $run = $this->cockpit->runs->list($project)[0];
    self::assertSame(['phpcs', 'phpstan'], array_column($expected, 'gate'));
    self::assertSame($expected, $run['failing']);
    $line = 'code, attempt 1: failing phpcs, phpstan; 1 passed, 6 off';
    $events = $this->cockpit->runs->get($project, 'run-72cb055f19f8')['events'];
    self::assertIsArray($events);
    self::assertSame($line, self::dig($events, 1, 'summary'));

    $tool = $this->tool($this->manager(), 'run_get', ['project' => 'demo', 'run' => 'run-72cb055f19f8']);
    self::assertIsArray($tool['events']);
    self::assertSame($line, self::dig($tool['events'], 1, 'summary'));
    $listed = $this->tool($this->manager('desk-two'), 'run_list', ['project' => 'demo']);
    self::assertSame($expected, self::dig($listed, 'runs', 0, 'failing'));

    $this->browser->loginUser($this->member());
    $page = $this->browser->request('GET', '/p/demo/runs/run-72cb055f19f8');
    self::assertResponseIsSuccessful();
    $card = $page->filter('.card')->reduce(static fn (Crawler $card): bool => $card->filter('.card__title')->count() > 0 && $card->filter('.card__title')->text() === 'Failing now');
    self::assertCount(1, $card);
    self::assertSame(['phpcs', 'phpstan'], $card->filter('.gate__name')->each(static fn (Crawler $name): string => trim($name->text())));
    self::assertSame(['error-tool-missing', 'error-tool-missing'], $card->filter('.gate__status')->each(static fn (Crawler $status): string => trim($status->text())));
    self::assertSame(array_column($expected, 'summary'), $card->filter('.gate__summary')->each(static fn (Crawler $summary): string => trim($summary->text())));
    self::assertStringContainsString($line, $page->filter('.timeline')->text(), 'the events on the page carry the line');
  }

  /**
   * Of droost's eight verdicts and the workflow's four, which fail.
   */
  public function testOnlyTheVerdictsThatStopThePhaseAreFailing(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $droost = [];
    $verdicts = [
      'passed',
      'failed',
      'reported',
      'skipped-no-site',
      'error-tool-missing',
      'error-tool-failed',
      'off',
      'waived',
    ];
    foreach ($verdicts as $status) {
      $droost[] = ['gate' => 'g-' . $status, 'status' => $status, 'summary' => 'it was ' . $status, 'labelled' => FALSE];
    }
    $droost[] = ['gate' => 'g-labelled', 'status' => 'passed', 'summary' => 'it examined nothing', 'labelled' => TRUE];
    $workflow = [];
    foreach (['passed', 'failed', 'did_not_run', 'skipped'] as $status) {
      $workflow[] = ['gate' => 'w-' . $status, 'status' => $status, 'summary' => 'it was ' . $status];
    }

    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started', [], 'run-droost'),
      self::event(2, 'phase.attempted', self::attempted('code', 1, $droost), 'run-droost'),
      self::event(3, 'run.started', [], 'run-workflow', 'TICKET-2'),
      self::event(4, 'phase.attempted', self::attempted('code', 1, $workflow), 'run-workflow', 'TICKET-2'),
    ]);

    $runs = array_column($this->cockpit->runs->list($project), 'failing', 'run_id');
    self::assertSame([
      ['gate' => 'g-failed', 'status' => 'failed', 'summary' => 'it was failed'],
      ['gate' => 'g-error-tool-missing', 'status' => 'error-tool-missing', 'summary' => 'it was error-tool-missing'],
      ['gate' => 'g-error-tool-failed', 'status' => 'error-tool-failed', 'summary' => 'it was error-tool-failed'],
    ], $runs['run-droost']);
    self::assertSame([
      ['gate' => 'w-failed', 'status' => 'failed', 'summary' => 'it was failed'],
      ['gate' => 'w-did_not_run', 'status' => 'did_not_run', 'summary' => 'it was did_not_run'],
    ], $runs['run-workflow']);
    self::assertSame(
      'code, attempt 1: failing g-failed, g-error-tool-missing, g-error-tool-failed; 1 passed, 1 passed measuring nothing, 1 reported, 1 waived, 1 skipped-no-site, 1 off',
      $this->line($project, 'run-droost', 1),
    );
    self::assertSame('code, attempt 1: failing w-failed, w-did_not_run; 1 passed, 1 skipped', $this->line($project, 'run-workflow', 1));
  }

  /**
   * A verdict the cockpit does not know is failing, with its own word.
   */
  public function testAnUnknownVerdictIsFailing(): void {
    $project = $this->project();
    $agent = $this->agent($project);

    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started'),
      self::event(2, 'phase.attempted', self::attempted('test', 2, [
        ['gate' => 'phpunit', 'status' => 'passed', 'summary' => ''],
        ['gate' => 'visual', 'status' => 'flaky-retried', 'summary' => 'two of three runs differed'],
      ])),
    ]);

    self::assertSame([
      ['gate' => 'visual', 'status' => 'flaky-retried', 'summary' => 'two of three runs differed'],
    ], $this->cockpit->runs->list($project)[0]['failing']);
    self::assertSame('test, attempt 2: failing visual; 1 passed', $this->line($project, 'run-8c2d4e6f1a3b', 1));
  }

  /**
   * An attempt's line counts the gates that did not fail.
   *
   * It says "every gate passed" only when that is so, and "no gates" when the
   * report held none.
   */
  public function testAnAttemptsLineCountsTheGatesThatDidNotFail(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $gate = static fn (string $name, string $status, bool $labelled = FALSE): array => [
      'gate' => $name,
      'status' => $status,
      'summary' => '',
      'labelled' => $labelled,
    ];

    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started'),
      self::event(2, 'phase.attempted', self::attempted('plan', 1, [])),
      self::event(3, 'phase.attempted', self::attempted('code', 1, [$gate('a', 'passed'), $gate('b', 'passed')])),
      self::event(4, 'phase.attempted', self::attempted('code', 2, [
        $gate('off', 'off'),
        $gate('site', 'skipped-no-site'),
        $gate('skip', 'skipped'),
        $gate('waive', 'waived'),
        $gate('report', 'reported'),
        $gate('nothing', 'passed', TRUE),
        $gate('pass', 'passed'),
        $gate('pass-too', 'passed'),
      ])),
      self::event(5, 'phase.attempted', self::attempted('code', 3, [
        $gate('a', 'passed'),
        $gate('nothing', 'passed', TRUE),
      ])),
    ]);

    self::assertSame('plan, attempt 1: no gates', $this->line($project, 'run-8c2d4e6f1a3b', 1));
    self::assertSame('code, attempt 1: every gate passed', $this->line($project, 'run-8c2d4e6f1a3b', 2));
    $counted = '2 passed, 1 passed measuring nothing, 1 reported, 1 waived, 1 skipped, 1 skipped-no-site, 1 off';
    self::assertSame('code, attempt 2: no gate failed; ' . $counted, $this->line($project, 'run-8c2d4e6f1a3b', 3));
    self::assertSame('code, attempt 3: no gate failed; 1 passed, 1 passed measuring nothing', $this->line($project, 'run-8c2d4e6f1a3b', 4), 'a labelled pass is not every gate passing');
    self::assertSame([], $this->cockpit->runs->list($project)[0]['failing']);
  }

  /**
   * A running run whose gates did not fail shows as failing nowhere.
   *
   * Its gates were off, waived, reported or passed, at its third attempt and
   * later.
   */
  public function testRunWhoseGatesDidNotFailShowsAsFailingNowhere(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $gates = static fn (string $phpcs): array => [
      ['gate' => 'phpcs', 'status' => $phpcs, 'summary' => 'phpcs ' . $phpcs, 'labelled' => FALSE],
      ['gate' => 'eslint', 'status' => 'off', 'summary' => 'off: by preset low', 'labelled' => FALSE],
      ['gate' => 'mutation', 'status' => 'waived', 'summary' => 'waived by the owner', 'labelled' => FALSE],
      ['gate' => 'coverage', 'status' => 'reported', 'summary' => '61% covered', 'labelled' => FALSE],
      ['gate' => 'house_rules', 'status' => 'passed', 'summary' => 'held', 'labelled' => TRUE],
    ];
    $this->browser->loginUser($this->member());
    $badges = function (): array {
      $row = $this->browser->request('GET', '/p/demo/runs')->filter('table tbody tr')->first();
      $dashboard = $this->browser->request('GET', '/')->filter('#panel-runs');
      self::assertCount(1, $dashboard);
      return [
        trim($row->filter('td')->eq(5)->text()),
        $dashboard->filter('.badge--danger')->each(static fn (Crawler $badge): string => trim($badge->text())),
      ];
    };
    $health = static fn (): array => array_map(static fn ($finding): string => $finding->text, self::service(Health::class)->of($agent)['findings']);

    // Four attempts that fail phpcs: the seat's health says so, and each
    // place names the gate, so the checks below read the right places.
    $events = [self::event(1, 'run.started')];
    for ($attempt = 1; $attempt <= RunsCheck::ATTEMPTS; $attempt++) {
      $events[] = self::event(1 + $attempt, 'phase.attempted', self::attempted('code', $attempt, $gates('failed')));
    }
    $this->cockpit->runs->ingest($project, $agent, $events);
    self::assertSame(['phpcs', ['1 failing']], $badges());
    self::assertContains(sprintf('Gates keep failing: TICKET-1 (code, attempt %d).', RunsCheck::ATTEMPTS), $health());

    // The same run, attempted again with phpcs off: nothing is failing.
    $seq = 10;
    foreach ([3, RunsCheck::ATTEMPTS, RunsCheck::ATTEMPTS + 1] as $attempt) {
      $this->cockpit->runs->ingest($project, $agent, [self::event($seq++, 'phase.attempted', self::attempted('code', $attempt, $gates('off')))]);

      $run = $this->cockpit->runs->list($project)[0];
      self::assertSame(['running', $attempt, []], [$run['status'], $run['attempts'], $run['failing']], 'attempt ' . $attempt);
      self::assertSame(['', []], $badges(), 'attempt ' . $attempt);
      self::assertSame([], self::dig($this->tool($desk, 'run_list', ['project' => 'demo']), 'runs', 0, 'failing'), 'attempt ' . $attempt);
      self::assertSame([], self::dig($this->tool($desk, 'cockpit_overview'), 'projects', 0, 'active_runs', 0, 'failing'), 'attempt ' . $attempt);
      self::assertNotContains('Gates keep failing', array_map(static fn (string $text): string => substr($text, 0, 18), $health()), 'attempt ' . $attempt);
    }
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
