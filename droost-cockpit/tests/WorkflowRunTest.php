<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Entity\Seat;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A run of the cockpit's own workflow, as its relay posts it.
 *
 * The events are tests/fixtures/workflow-run.jsonl, which the workflow's
 * own test holds to what its engine writes: two runs, the first from plan to
 * review through a failed attempt, a hold and an approval, the second given
 * up.
 */
final class WorkflowRunTest extends CockpitTestCase {

  /**
   * The first run's id in the fixture.
   */
  private const RUN = 'run-000000000001';

  /**
   * The second's, given up.
   */
  private const GIVEN_UP = 'run-000000000002';

  /**
   * The fixture's events, in order.
   *
   * @return list<array<string, mixed>>
   *   The events.
   */
  private static function fixture(): array {
    $events = [];
    foreach (file(__DIR__ . '/fixtures/workflow-run.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
      $event = json_decode($line, TRUE);
      self::assertIsArray($event);
      $record = [];
      foreach ($event as $key => $value) {
        $record[(string) $key] = $value;
      }
      $events[] = $record;
    }
    return $events;
  }

  /**
   * A page as a person signed in reads it.
   */
  private function page(string $path): Crawler {
    $crawler = $this->browser->request('GET', $path);
    self::assertResponseIsSuccessful();
    return $crawler;
  }

  /**
   * What "Failing now" names on a run's page: each gate, its verdict, why.
   *
   * @return list<string>
   *   One line a gate.
   */
  private function failingNow(string $runId): array {
    return $this->page('/p/demo/runs/' . $runId)
      ->filter('.gates .gate')
      ->each(static fn (Crawler $gate): string => trim($gate->filter('.gate__name')->text()) . ' ' . trim($gate->filter('.gate__status')->text()) . ': ' . trim($gate->filter('.gate__summary')->text()));
  }

  /**
   * The workflow's run moves its ticket and shows on the Runs pages.
   */
  public function testWorkflowRunShowsOnTheRunsPages(): void {
    $project = $this->project();
    $token = $this->token('droost-cockpit-agent', Seat::AGENT, $project);
    $this->cockpit->tickets->create($project, 'A thing', 'feature', 'The app says hello to whoever opens it.');
    $this->cockpit->tickets->create($project, 'Another thing', 'feature', 'The app says goodbye when it is closed.');
    $this->cockpit->tickets->move($project, 'TICKET-2', 'ready', $this->manager());
    $this->browser->loginUser($this->member());
    $events = self::fixture();
    self::assertCount(22, $events);
    $post = function (int $from, int $to) use ($token, $events): void {
      $answer = $this->request('POST', '/work-items/v1/events', $token, ['events' => array_slice($events, $from - 1, $to - $from + 1)]);
      self::assertSame(200, $answer->status, $answer->body);
      self::assertSame(['accepted' => $to - $from + 1, 'duplicates' => 0], self::body($answer));
    };
    $status = fn (string $key): mixed => $this->cockpit->tickets->get($project, $key)['status'];

    // Begun, and plan's first attempt had no spec.
    $post(1, 3);
    self::assertSame('in_progress', $status('TICKET-1'));
    $row = $this->page('/p/demo/runs')->filter('table tbody tr')->first();
    self::assertSame([self::RUN, 'TICKET-1', 'droost-cockpit-agent', 'Running', 'plan'], [
      $row->filter('td')->eq(0)->text(),
      $row->filter('td')->eq(1)->text(),
      $row->filter('td')->eq(2)->text(),
      $row->filter('td')->eq(3)->text(),
      trim($row->filter('td')->eq(4)->text()),
    ]);
    $failing = [
      'spec_shape failed: no spec at workflow/specs/TICKET-1.md: write it from workflow/templates/spec.md',
      'docs_declared failed: no spec at workflow/specs/TICKET-1.md: write it from workflow/templates/spec.md',
      'plan_grounded failed: no spec at workflow/specs/TICKET-1.md: write it from workflow/templates/spec.md',
    ];
    self::assertSame($failing, $this->failingNow(self::RUN), 'plan_wrote_no_code passed and is not there');
    $page = $this->page('/p/demo/runs/' . self::RUN);
    self::assertStringContainsString('plan · attempt 1', $page->filter('.meta')->text());
    self::assertStringContainsString('cockpit-workflow', $page->filter('.meta')->text());

    // The next attempt passes, and plan is held for the person's yes: the
    // hold is listed and changes nothing else.
    $post(4, 5);
    self::assertSame([], $this->failingNow(self::RUN));
    $page = $this->page('/p/demo/runs/' . self::RUN);
    self::assertContains('phase.held', $page->filter('.timeline__actor')->each(static fn (Crawler $c): string => $c->text()));
    self::assertSame('running', $this->cockpit->runs->list($project)[0]['status']);
    self::assertSame('in_progress', $status('TICKET-1'));
    self::assertSame([], $this->cockpit->runs->questions($project), 'a hold is no question');

    // Approved, and code's first attempt: lint failed, tool did not run.
    $post(6, 10);
    self::assertSame([
      'lint failed: exit 1 in 0s',
      'tool did_not_run: the command could not be run (exit 127)',
    ], $this->failingNow(self::RUN), 'not criteria_as_approved, which passed, nor docs_lint, which was skipped');
    $page = $this->page('/p/demo/runs/' . self::RUN);
    self::assertContains('phase.approved', $page->filter('.timeline__actor')->each(static fn (Crawler $c): string => $c->text()));
    self::assertStringContainsString('code · attempt 1', $page->filter('.meta')->text());
    self::assertSame('running', $this->cockpit->runs->list($project)[0]['status']);
    self::assertSame('in_progress', $status('TICKET-1'));
    $row = $this->page('/p/demo/runs')->filter('table tbody tr')->first();
    self::assertSame('lint tool', trim($row->filter('td')->eq(5)->text()));

    // The next attempt passes, and the run goes on to complete.
    $post(11, 11);
    self::assertSame([], $this->failingNow(self::RUN), 'nothing is failing');
    $post(12, 19);
    self::assertSame('review', $status('TICKET-1'));
    $run = $this->cockpit->runs->list($project)[0];
    self::assertSame(['completed', 'document', 1], [$run['status'], $run['phase'], $run['attempts']]);

    // The second run is given up.
    $post(20, 22);
    self::assertSame('in_progress', $status('TICKET-2'), 'a reset moves nothing in the cockpit');
    $row = $this->page('/p/demo/runs')->filter('table tbody tr')->first();
    self::assertSame([self::GIVEN_UP, 'TICKET-2', 'Reset'], [
      $row->filter('td')->eq(0)->text(),
      $row->filter('td')->eq(1)->text(),
      $row->filter('td')->eq(3)->text(),
    ]);
    self::assertStringContainsString('Reset', $this->page('/p/demo/runs/' . self::GIVEN_UP)->filter('.meta')->text());
    self::assertStringContainsString('run ' . self::GIVEN_UP . ' was reset before it completed.', implode("\n", array_map(self::words(...), array_column($this->cockpit->tickets->history($project, 'TICKET-2'), 'text'))));
  }

}
