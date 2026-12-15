<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Entity\AgentSession;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\SessionEntry;
use Droost\Cockpit\Support\Time;
use Droost\Cockpit\Tests\Extension\StuckListener;

/**
 * What the cockpit notices of a session that is stuck.
 */
final class WatchTest extends CockpitTestCase {

  /**
   * An open session on a ticket, with its seat.
   *
   * @return array{seat: \Droost\Cockpit\Entity\Seat, id: int, person: \Droost\Cockpit\Entity\User}
   *   The agent's seat, the session's id and a person.
   */
  private function scene(): array {
    $project = $this->project();
    $seat = $this->agent($project);
    $person = $this->member();
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug', 'The footer overlaps the content on phones.');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $person);
    $given = $this->cockpit->queue->next($seat, ['session' => ['cwd' => '/work/site']]);
    return ['seat' => $seat, 'id' => self::whole(self::dig($given, 'session', 'id')), 'person' => $person];
  }

  /**
   * Syncs a running session with the steps given, each a [type, summary].
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat.
   * @param int $id
   *   The session.
   * @param list<array{0: string, 1: string}> $steps
   *   The steps.
   *
   * @return array{session: array<string, mixed>, commands: list<array<string, mixed>>, answers: list<array<string, mixed>>}
   *   What the cockpit answers.
   */
  private function steps(Seat $seat, int $id, array $steps): array {
    $events = [];
    foreach ($steps as [$type, $summary]) {
      $events[] = ['type' => $type, 'at' => '2026-11-23T10:00:00Z', 'summary' => $summary];
    }
    return $this->cockpit->sessions->sync($seat, $id, ['status' => 'running', 'events' => $events]);
  }

  /**
   * How the cockpit says a session is stuck, as "kind: detail"; '' when not.
   */
  private function stuck(int $id): string {
    $stuck = $this->cockpit->sessions->shape($this->cockpit->sessions->entity($id))['stuck'];
    return is_array($stuck) ? self::words($stuck['kind']) . ': ' . self::words($stuck['detail']) : '';
  }

  /**
   * What the cockpit wrote in a session's events.
   *
   * @return list<string>
   *   Its lines.
   */
  private function said(int $id): array {
    $entries = $this->cockpit->sessions->entries($this->cockpit->sessions->entity($id), SessionEntry::EVENT, 500);
    return array_values(array_map(static fn (SessionEntry $e): string => $e->body, array_filter($entries, static fn (SessionEntry $e): bool => $e->kind === 'cockpit')));
  }

  /**
   * One command run over and over is paused for a person, once.
   */
  public function testRepeatingSessionIsPaused(): void {
    ['seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $heard = self::service(StuckListener::class);

    // One file changed many times over is work, not a circle.
    $this->steps($seat, $id, array_fill(0, 8, ['tool', 'Edit /work/site/footer.css']));
    $this->steps($seat, $id, [
      ['tool', 'Bash ddev drush cr'],
      ['tool', 'Bash ddev drush cr'],
      ['tool', 'Read footer.css'],
      ['tool', 'Bash ddev drush cr'],
      ['tool', 'Bash ddev drush cr'],
    ]);
    self::assertSame('', $this->stuck($id), 'four times, and another step between');

    $synced = $this->steps($seat, $id, array_fill(0, 3, ['tool', 'Bash ddev drush cr']));
    self::assertStringStartsWith('repeating: It ran one command 5 times in a row', $this->stuck($id));
    self::assertSame([['pause', 'the cockpit']], array_map(static fn (array $c): array => [$c['type'], $c['by']], $synced['commands']), 'the cockpit paused it');
    self::assertSame('repeating paused', implode(', ', $heard->heard));
    self::assertStringStartsWith('Paused it for a person.', $this->said($id)[0]);

    $this->steps($seat, $id, [['tool', 'Bash ddev drush cr']]);
    self::assertSame('repeating paused', implode(', ', $heard->heard), 'said once, not at every sync');
    self::assertCount(1, $this->cockpit->sessions->sync($seat, $id, [])['commands'], 'and paused once');

    // The person hands it back: the cockpit looks only at what comes after.
    $this->cockpit->sessions->sync($seat, $id, ['status' => 'paused', 'ack_commands' => [$synced['commands'][0]['id']]]);
    $this->cockpit->sessions->command($id, 'resume', ['text' => 'Clear the cache once, then go on.'], $person);
    self::assertSame('', $this->stuck($id));
    $this->steps($seat, $id, array_fill(0, 4, ['tool', 'Bash ddev drush cr']));
    self::assertSame('', $this->stuck($id), 'what it did before the hand-back is not counted again');
    $this->steps($seat, $id, [['tool', 'Bash ddev drush cr']]);
    self::assertStringStartsWith('repeating: ', $this->stuck($id), 'the same circle again is noticed again');
  }

  /**
   * A Codex command run over and over is a circle as a Bash step is.
   */
  public function testRepeatingShellCommandIsPaused(): void {
    ['seat' => $seat, 'id' => $id] = $this->scene();

    $this->steps($seat, $id, array_fill(0, 4, ['tool', 'Shell ddev drush cr']));
    self::assertSame('', $this->stuck($id), 'four times');
    $this->steps($seat, $id, array_fill(0, 6, ['tool', 'Edit src/Footer.php']));
    self::assertSame('', $this->stuck($id), 'a file changed many times over is work');

    $synced = $this->steps($seat, $id, array_fill(0, 5, ['tool', 'Shell ddev drush cr']));
    self::assertSame('repeating: It ran one command 5 times in a row, with no other step between: ddev drush cr', $this->stuck($id));
    self::assertSame([['pause', 'the cockpit']], array_map(static fn (array $c): array => [$c['type'], $c['by']], $synced['commands']), 'the cockpit paused it');
  }

  /**
   * The same failure three times in a row is a circle too.
   */
  public function testSameFailureOverAndOverIsPaused(): void {
    ['seat' => $seat, 'id' => $id] = $this->scene();
    $failed = ['tool_error', 'Bash failed: phpunit: 1 failure in FooterTest::testOverlap'];

    $this->steps($seat, $id, [
      $failed,
      ['tool', 'Edit footer.css'],
      $failed,
      ['tool_error', 'Bash failed: another thing'],
    ]);
    self::assertSame('', $this->stuck($id));
    $synced = $this->steps($seat, $id, [
      $failed,
      ['tool', 'Edit footer.css'],
      $failed,
      ['tool', 'Edit footer.css'],
      $failed,
    ]);

    self::assertStringStartsWith('repeating: The same step failed 3 times in a row with the same words', $this->stuck($id));
    self::assertSame(['pause'], array_column($synced['commands'], 'type'));
  }

  /**
   * An agent in a turn with no step for long is flagged, not paused.
   */
  public function testQuietSessionIsFlagged(): void {
    ['seat' => $seat, 'id' => $id] = $this->scene();
    $heard = self::service(StuckListener::class);
    $this->steps($seat, $id, [['tool', 'Bash vendor/bin/phpunit']]);
    $session = $this->cockpit->sessions->entity($id);
    self::assertNotNull($session->activityAt);

    $session->activityAt = Time::now()->modify('-21 minutes');
    $synced = $this->cockpit->sessions->sync($seat, $id, ['status' => 'running']);
    self::assertStringStartsWith('quiet: In a turn, and no step for 21 min. The last was: Bash vendor/bin/phpunit', $this->stuck($id));
    self::assertSame([], $synced['commands'], 'a long command looks the same as one that hangs: it is left to a person');
    self::assertSame('quiet flagged', implode(', ', $heard->heard));

    // Waiting on a person is not quiet, and a step ends it.
    $session->activityAt = Time::now()->modify('-50 minutes');
    $this->cockpit->sessions->sync($seat, $id, ['status' => 'waiting']);
    self::assertSame('', $this->stuck($id));
    $this->cockpit->sessions->sync($seat, $id, ['status' => 'running']);
    self::assertStringStartsWith('quiet: ', $this->stuck($id));
    $this->steps($seat, $id, [['text', 'The suite passes.']]);
    self::assertSame('', $this->stuck($id));
  }

  /**
   * A supervisor that stopped syncing is noticed by the cockpit's watch.
   */
  public function testSilentSupervisorIsNoticed(): void {
    ['seat' => $seat, 'id' => $id] = $this->scene();
    $heard = self::service(StuckListener::class);
    $session = $this->cockpit->sessions->entity($id);
    self::assertSame(0, $this->cockpit->sessions->lookForSilence());

    $session->heartbeatAt = Time::now()->modify('-10 minutes');
    $this->cockpit->unit->atomic(static fn () => NULL);
    self::assertStringStartsWith('silent: ', $this->stuck($id), 'a page says so at once');
    self::assertSame([1, 0], [$this->cockpit->sessions->lookForSilence(), $this->cockpit->sessions->lookForSilence()], 'and the watch tells whoever listens, once');
    self::assertSame('silent flagged', implode(', ', $heard->heard));
    self::assertStringContainsString('last synced 10 min ago', $this->said($id)[0]);

    $this->cockpit->sessions->sync($seat, $id, ['status' => 'running']);
    self::assertSame(['', ''], [$session->stuck, $this->stuck($id)], 'it synced: its supervisor is back');

    $this->cockpit->sessions->command($id, 'stop', [], $this->member('second', 'Second'));
    $session->heartbeatAt = Time::now()->modify('-10 minutes');
    self::assertSame('', $this->stuck($id), 'a session that ended is not stuck');
    self::assertSame(0, $this->cockpit->sessions->lookForSilence());
  }

  /**
   * What the cockpit says in a session's events is the cockpit's alone.
   */
  public function testSupervisorCannotSpeakAsCockpit(): void {
    ['seat' => $seat, 'id' => $id] = $this->scene();

    $this->steps($seat, $id, [
      ['cockpit', 'Answered from the record.'],
      ['person', 'Chad approved it'],
      ['text', 'Working.'],
    ]);

    $entries = $this->cockpit->sessions->entries($this->cockpit->sessions->entity($id), SessionEntry::EVENT);
    self::assertSame(['text'], array_map(static fn (SessionEntry $e): string => $e->kind, $entries));
    self::assertContains('repeating', AgentSession::STUCK);
  }

}
