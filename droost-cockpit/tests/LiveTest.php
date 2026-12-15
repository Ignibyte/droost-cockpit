<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Domain\Changes;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Web\Live;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\ServerEvent;
use Symfony\Component\Yaml\Yaml;

/**
 * The pages' stream: that something a page shows changed, as it happens.
 *
 * Through the kernel the stream is held for no time at all (when@test): it
 * says hello, looks once and ends, and the whole of it is the answer's
 * body. A stream held for longer is read through the service, given what
 * it does between two looks, so a change made while it is held is made in
 * between.
 */
final class LiveTest extends CockpitTestCase {

  /**
   * A project, an agent's seat holding its first ticket, and its session.
   *
   * @return array{project: int, agent: \Droost\Cockpit\Entity\Seat, token: string, session: int}
   *   The project's id, the seat, its token and the session's id.
   */
  private function scene(string $slug = 'demo'): array {
    $project = $this->project($slug);
    $made = $this->cockpit->seats->create($slug . '-agent', Seat::AGENT, $project, 'claude-code');
    $operator = new Operator();
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug');
    $this->cockpit->tickets->move($project, $this->key($project), 'ready', $operator);
    $this->cockpit->tickets->assign($project, $this->key($project), $made['seat'], $operator);
    $opened = $this->cockpit->sessions->open($made['seat'], ['ticket' => $this->key($project), 'host' => 'studio.local']);
    return [
      'project' => $project,
      'agent' => $made['seat'],
      'token' => $made['token'],
      'session' => self::whole($opened['id'] ?? NULL),
    ];
  }

  /**
   * A project's first ticket's id.
   */
  private function key(int $project): string {
    return $this->cockpit->projects->entity($project)->ticketPrefix . '-1';
  }

  /**
   * The cursor now.
   */
  private function cursor(): int {
    return self::service(Changes::class)->cursor();
  }

  /**
   * A stream through the kernel, as the person signed in.
   *
   * @param string $query
   *   Its query.
   * @param array<string, string> $headers
   *   More headers, as the server names them (HTTP_LAST_EVENT_ID).
   *
   * @return list<array<string, string>>
   *   Its events, each by its fields.
   */
  private function stream(string $query, array $headers = []): array {
    $this->browser->request('GET', '/live?' . $query, [], [], $headers);
    self::assertResponseIsSuccessful();
    return self::events($this->sent());
  }

  /**
   * The body of the last answer, as it was sent.
   */
  private function sent(): string {
    return (string) $this->browser->getInternalResponse()->getContent();
  }

  /**
   * A stream's events, each by its fields.
   *
   * @return list<array<string, string>>
   *   The events.
   */
  private static function events(string $body): array {
    $events = [];
    foreach (preg_split('/\n\n/', trim($body)) ?: [] as $block) {
      $event = [];
      foreach (explode("\n", $block) as $line) {
        [$field, $value] = array_pad(explode(': ', $line, 2), 2, '');
        $event[$field] = $value;
      }
      $events[] = $event;
    }
    return $events;
  }

  /**
   * The topics of a stream's `changed` events, all of them.
   *
   * @param list<array<string, string>> $events
   *   The events.
   *
   * @return list<string>
   *   The topics, in the order they were told.
   */
  private static function told(array $events): array {
    $told = [];
    foreach ($events as $event) {
      if (($event['event'] ?? '') === 'changed') {
        $data = json_decode($event['data'] ?? '', TRUE);
        self::assertIsArray($data);
        foreach ((array) ($data['topics'] ?? []) as $topic) {
          $told[] = self::words($topic);
        }
      }
    }
    return $told;
  }

  /**
   * A server event as the stream sends it, by its fields.
   *
   * @return array<string, string>
   *   The fields.
   */
  private static function fields(ServerEvent $event): array {
    return self::events(implode('', iterator_to_array($event, FALSE)))[0];
  }

  /**
   * A stream service held for some seconds, with no limit beside the test's.
   */
  private function held(int $seconds, int $streams = 4): Live {
    return new Live($this->cockpit->unit, self::service(Changes::class), $this->cockpit->members, $seconds, 0.0, $streams);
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
   * A stream says hello first, with the cursor, and ends by itself.
   */
  public function testStreamSaysHelloAndEnds(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug');
    $this->browser->loginUser($this->member());
    $cursor = $this->cursor();
    self::assertGreaterThan(0, $cursor, 'filing a ticket noted a change');

    $events = $this->stream('topics=tickets,questions,nonsense');
    $response = $this->browser->getResponse();
    self::assertStringStartsWith('text/event-stream', (string) $response->headers->get('Content-Type'));
    self::assertStringContainsString('no-transform', (string) $response->headers->get('Cache-Control'));
    self::assertSame('no', $response->headers->get('X-Accel-Buffering'));
    self::assertSame(['hello', (string) $cursor, '1000', '{}'], [
      $events[0]['event'] ?? '',
      $events[0]['id'] ?? '',
      $events[0]['retry'] ?? '',
      $events[0]['data'] ?? '',
    ]);
    self::assertCount(1, $events, 'nothing changed after the cursor it began at, and it ended');

    // From before the ticket, it is told of it. (A cursor of 0 has no id.)
    $events = $this->stream('topics=tickets&since=0');
    self::assertSame(['hello', 'changed'], array_column($events, 'event'));
    self::assertSame([(string) $cursor], array_column($events, 'id'));
    self::assertSame(['tickets'], self::told($events));

    // A cursor ahead of the table's is taken as the table's.
    $events = $this->stream('topics=tickets&since=99999');
    self::assertSame([(string) $cursor], array_column($events, 'id'));

    // As shipped, a stream is held for twenty seconds and looks once a
    // second; the tests hold it for none.
    $config = Yaml::parseFile(dirname(__DIR__) . '/config/services.yaml');
    self::assertIsArray($config);
    self::assertSame([20, 1.0], self::pick(self::dig($config, 'parameters'), 'cockpit.live_hold', 'cockpit.live_wait'));
  }

  /**
   * Someone not signed in is sent to the sign-in page.
   */
  public function testStrangerGetsNoStream(): void {
    $this->project();
    $this->browser->request('GET', '/live?topics=tickets');
    self::assertResponseRedirects('/login');
  }

  /**
   * A question raised moves the cursor, and the cursor past it hears nothing.
   */
  public function testQuestionRaisedMovesTheCursor(): void {
    $scene = $this->scene();
    $this->browser->loginUser($this->member());

    // A run's question.asked event.
    $before = $this->cursor();
    $this->cockpit->runs->ingest($scene['project'], $scene['agent'], [
      self::event(1, 'run.started'),
      self::event(2, 'question.asked', ['question_id' => 'q-1', 'question' => ['question' => 'Fixed on mobile only?']]),
    ]);
    $events = $this->stream('topics=questions&since=' . $before);
    self::assertSame(['questions'], self::told($events));
    $later = (int) ($events[1]['id'] ?? 0);
    self::assertGreaterThan($before, $later);
    self::assertSame([], self::told($this->stream('topics=questions&since=' . $later)), 'asked again from there, nothing');
    // The browser says where it was when it opens a stream again.
    self::assertSame([], self::told($this->stream('topics=questions&since=' . $before, ['HTTP_LAST_EVENT_ID' => (string) $later])));

    // A supervised session's request.
    $before = $this->cursor();
    $this->cockpit->sessions->request($scene['agent'], $scene['session'], [
      'kind' => 'question',
      'questions' => [['question' => 'Mobile only, or everywhere?']],
    ]);
    $events = $this->stream('topics=questions&since=' . $before);
    self::assertSame(['questions'], self::told($events));
    $later = (int) ($events[1]['id'] ?? 0);
    self::assertGreaterThan($before, $later);
    self::assertSame([], self::told($this->stream('topics=questions&since=' . $later)));
  }

  /**
   * A stream already held hears a question raised while it waits.
   */
  public function testHeldStreamHearsQuestion(): void {
    $scene = $this->scene();
    $person = $this->member();
    $waited = 0;
    $wait = function () use ($scene, &$waited): void {
      $waited++;
      if ($waited === 1) {
        $this->cockpit->sessions->request($scene['agent'], $scene['session'], [
          'kind' => 'question',
          'questions' => [['question' => 'Mobile only, or everywhere?']],
        ]);
      }
    };

    $seen = [];
    foreach ($this->held(5)->events($person, NULL, ['questions'], $this->cursor(), NULL, $wait) as $event) {
      $seen[] = self::fields($event) + ['waited' => (string) $waited];
      if (count($seen) === 2) {
        break;
      }
    }
    self::assertSame(['hello', 'changed'], array_column($seen, 'event'));
    self::assertSame(['0', '1'], array_column($seen, 'waited'), 'hello before the question, changed after it, without asking again');
    self::assertSame('{"topics":["questions"]}', $seen[1]['data'] ?? '');
  }

  /**
   * A run event taken in is told, and a batch of ones the cockpit has is not.
   */
  public function testRunEventIsToldOnceAndDuplicateNever(): void {
    $scene = $this->scene();
    $this->browser->loginUser($this->member());
    $batch = ['events' => [self::event(1, 'run.started'), self::event(2, 'phase.began', ['phase' => 'plan'])]];

    $before = $this->cursor();
    self::assertSame(['accepted' => 2, 'duplicates' => 0], self::body($this->request('POST', '/work-items/v1/events', $scene['token'], $batch)));
    $events = $this->stream('topics=runs&since=' . $before);
    self::assertSame(['runs'], self::told($events));

    $after = $this->cursor();
    self::assertSame(['accepted' => 0, 'duplicates' => 2], self::body($this->request('POST', '/work-items/v1/events', $scene['token'], $batch)));
    self::assertSame($after, $this->cursor(), 'nothing was noted');
    self::assertSame([], self::told($this->stream('topics=runs&since=' . $after)));
  }

  /**
   * The changes, each with the topic it should be told on; NULL for none.
   *
   * @return array<string, array{0: string, 1: string|null}>
   *   The change, and its topic.
   */
  public static function kinds(): array {
    return [
      'a ticket filed' => ['filed', 'tickets'],
      'a ticket moved' => ['moved', 'tickets'],
      'a ticket edited' => ['edited', 'tickets'],
      'a ticket commented on' => ['commented', 'tickets'],
      'a ticket removed' => ['removed', 'tickets'],
      'a run question answered' => ['answered', 'questions'],
      'a session request answered' => ['request answered', 'questions'],
      'a heartbeat with another state' => ['another state', 'agents'],
      'a heartbeat with another line' => ['another line', 'agents'],
      'a heartbeat that says the same' => ['the same', NULL],
      'a session opened' => ['opened', 'sessions'],
      'a session changes state' => ['state', 'sessions'],
      'a session found stuck' => ['stuck', 'sessions'],
      'a session ends' => ['ends', 'sessions'],
      'a session stopped' => ['stopped', 'sessions'],
      'a sync that brings a step' => ['step', 'journal'],
      'a sync that brings a journal line' => ['line', 'journal'],
      'a sync that brings nothing' => ['nothing', NULL],
    ];
  }

  /**
   * Each kind of change is told on its topic, and what is not new on none.
   */
  #[DataProvider('kinds')]
  public function testEachKindOfChangeNamesItsTopic(string $change, ?string $topic): void {
    $scene = $this->scene();
    $project = $scene['project'];
    $agent = $scene['agent'];
    $session = $scene['session'];
    $key = $this->key($project);
    $person = $this->member();
    $this->browser->loginUser($person);
    $this->cockpit->seats->report($agent, 'working', 'TICKET-1, build');
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'question.asked', ['question_id' => 'q-1', 'question' => ['question' => 'Fixed on mobile only?']]),
    ]);
    $request = $this->cockpit->sessions->request($agent, $session, [
      'kind' => 'question',
      'questions' => [['question' => 'Mobile only, or everywhere?']],
    ]);
    $this->cockpit->sessions->sync($agent, $session, ['status' => 'running']);
    $this->cockpit->tickets->create($project, 'Filed twice', 'feature', '', $person);
    $twice = $this->cockpit->projects->entity($project)->ticketPrefix . '-2';

    $before = $this->cursor();
    match ($change) {
      'filed' => $this->cockpit->tickets->create($project, 'Another', 'feature', '', $person),
      'moved' => $this->cockpit->tickets->move($project, $key, 'backlog', $person),
      'edited' => $this->cockpit->tickets->update($project, $key, ['title' => 'Fix the footer, everywhere'], $person),
      'commented' => $this->cockpit->tickets->comment($project, $key, 'On every page.', $person),
      'removed' => $this->cockpit->tickets->remove($project, $twice, $person, 'Filed twice.'),
      'answered' => $this->cockpit->runs->answer($this->cockpit->runs->questionEntities($project, 'open')[0]->id, 'Everywhere', $person),
      'request answered' => $this->cockpit->sessions->answer(self::whole($request['id'] ?? NULL), ['answers' => ['Everywhere']], $person),
      'another state' => $this->cockpit->seats->report($agent, 'waiting', 'TICKET-1, build'),
      'another line' => $this->cockpit->seats->report($agent, 'working', 'TICKET-1, test'),
      'the same' => $this->cockpit->seats->report($agent, 'working', 'TICKET-1, build'),
      'opened' => $this->cockpit->sessions->open($agent, ['host' => 'studio.local']),
      'state' => $this->cockpit->sessions->sync($agent, $session, ['status' => 'idle']),
      'stuck' => $this->silence($session),
      'ends' => $this->cockpit->sessions->sync($agent, $session, ['status' => 'done']),
      'stopped' => $this->cockpit->sessions->command($session, 'stop', [], $person),
      'step' => $this->cockpit->sessions->sync($agent, $session, [
        'status' => 'running',
        'events' => [['type' => 'tool', 'summary' => 'Bash ls']],
      ]),
      'line' => $this->cockpit->sessions->sync($agent, $session, [
        'status' => 'running',
        'journal' => [['kind' => 'progress', 'plain' => 'Reading the footer.']],
      ]),
      'nothing' => $this->cockpit->sessions->sync($agent, $session, ['status' => 'running']),
      default => self::fail('no such change: ' . $change),
    };

    $journal = 'journal:' . $session;
    $told = self::told($this->stream('topics=tickets,runs,questions,agents,sessions,' . $journal . '&since=' . $before));
    $expected = $topic === NULL ? [] : [$topic === 'journal' ? $journal : $topic];
    if ($change === 'stopped') {
      // A person's stop is a line in the session's events as well.
      $expected = ['sessions', $journal];
    }
    self::assertSame($expected, $told);
  }

  /**
   * Makes a session's supervisor silent, and has the watch notice it.
   */
  private function silence(int $session): int {
    $entity = $this->cockpit->sessions->entity($session);
    $entity->heartbeatAt = new \DateTimeImmutable('-10 minutes');
    $this->cockpit->unit->em->flush();
    return $this->cockpit->sessions->lookForSilence();
  }

  /**
   * A stream tells a person only of the projects they are in.
   */
  public function testStreamKeepsToThePersonsProjects(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $member = $this->member('mo', 'Mo', 'one');
    $admin = $this->person('ada', 'Ada', TRUE);
    $everywhere = $this->manager('desk');

    // A change in a project the member is not in tells them nothing.
    $before = $this->cursor();
    $this->cockpit->tickets->create($two, 'In two', 'feature');
    $this->browser->loginUser($member);
    self::assertSame([], self::told($this->stream('topics=tickets&since=' . $before)));
    $this->browser->loginUser($admin);
    self::assertSame(['tickets'], self::told($this->stream('topics=tickets&since=' . $before)));

    // One in theirs does.
    $this->cockpit->tickets->create($one, 'In one', 'feature');
    $this->browser->loginUser($member);
    self::assertSame(['tickets'], self::told($this->stream('topics=tickets&since=' . $before)));

    // Kept to one project, it tells of that project alone.
    $between = $this->cursor();
    $this->cockpit->tickets->create($two, 'In two again', 'feature');
    $this->browser->loginUser($admin);
    self::assertSame([], self::told($this->stream('project=one&topics=tickets&since=' . $between)));
    self::assertSame(['tickets'], self::told($this->stream('project=two&topics=tickets&since=' . $between)));

    // A project the person is not in is refused as its pages refuse it.
    $this->browser->loginUser($member);
    $this->browser->request('GET', '/p/two/tickets');
    $page = $this->browser->getResponse()->getStatusCode();
    $this->browser->request('GET', '/live?project=two&topics=tickets');
    self::assertSame([404, 404], [$page, $this->browser->getResponse()->getStatusCode()]);

    // A seat of every project is told to an admin only, and not on a
    // project's own pages.
    $before = $this->cursor();
    $this->cockpit->seats->report($everywhere, 'working', 'Looking over both projects');
    self::assertGreaterThan($before, $this->cursor());
    self::assertSame([], self::told($this->stream('topics=agents&since=' . $before)));
    $this->browser->loginUser($admin);
    self::assertSame(['agents'], self::told($this->stream('topics=agents&since=' . $before)));
    self::assertSame([], self::told($this->stream('project=one&topics=agents&since=' . $before)));

    // A removed project's things are told to nobody, an admin included.
    // (Each request after the first empties the entity manager.)
    $admin = $this->cockpit->unit->em->find(User::class, $admin->id);
    self::assertNotNull($admin);
    $before = $this->cursor();
    $this->cockpit->tickets->create($two, 'In two, once more', 'feature');
    $this->cockpit->projects->remove('two', $admin, 'Wound up.');
    self::assertSame([], self::told($this->stream('topics=tickets,agents&since=' . $before)));
  }

  /**
   * A person taken out of a project hears no more of it, held or anew.
   */
  public function testPersonTakenOutHearsNoMore(): void {
    $project = $this->project('one');
    $person = $this->member('mo', 'Mo', 'one');
    $waited = 0;
    // Taken out by another process (the command line, another admin's
    // page), so nothing in this one's memory says so.
    $other = $this->elsewhere();
    $wait = function () use ($project, $person, $other, &$waited): void {
      $waited++;
      if ($waited === 1) {
        $this->cockpit->tickets->create($project, 'Heard', 'feature');
      }
      if ($waited === 2) {
        $out = $other->prepare('DELETE FROM project_members WHERE project_id = ? AND user_id = ?');
        $out->execute([$project, $person->id]);
        $this->cockpit->tickets->create($project, 'Not heard', 'feature');
      }
      usleep(20000);
    };

    $seen = [];
    foreach ($this->held(1)->events($person, NULL, ['tickets'], $this->cursor(), NULL, $wait) as $event) {
      $seen[] = self::fields($event) + ['waited' => (string) $waited];
    }
    self::assertGreaterThan(2, $waited, 'it went on looking after they were taken out');
    self::assertSame(['hello', 'changed'], array_column($seen, 'event'));
    self::assertSame(['0', '1'], array_column($seen, 'waited'), 'told while they were in, and not after');

    // Their next stream tells them nothing of it either, and is refused
    // when kept to it.
    $before = $this->cursor();
    $this->cockpit->tickets->create($project, 'Still not heard', 'feature');
    $this->browser->loginUser($person);
    self::assertSame([], self::told($this->stream('topics=tickets&since=' . $before)));
    $this->browser->request('GET', '/live?project=one&topics=tickets');
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * A changed event holds topics and a cursor, and no word of anything.
   */
  public function testStreamCarriesNoWords(): void {
    $this->cockpit->projects->create('harbour', 'Harbour Lights');
    $project = $this->cockpit->projects->id('harbour');
    $made = $this->cockpit->seats->create('lamp-agent', Seat::AGENT, $project, 'claude-code');
    $agent = $made['seat'];
    $operator = new Operator();
    $this->cockpit->tickets->create($project, 'Lanterns along the quay', 'feature', 'Paper lanterns, every ten metres.');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $operator);
    $this->cockpit->tickets->assign($project, 'TICKET-1', $agent, $operator);
    $this->cockpit->tickets->comment($project, 'TICKET-1', 'Ask the harbourmaster first.', $operator);
    $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started'),
      self::event(2, 'question.asked', [
        'question_id' => 'q-1',
        'question' => ['question' => 'Which colour are the lanterns?'],
      ]),
    ]);
    $opened = $this->cockpit->sessions->open($agent, ['ticket' => 'TICKET-1', 'host' => 'studio.local']);
    $session = self::whole($opened['id'] ?? NULL);
    $this->cockpit->sessions->sync($agent, $session, [
      'status' => 'running',
      'events' => [['type' => 'tool', 'summary' => 'Bash grep lantern']],
      'journal' => [['kind' => 'progress', 'plain' => 'Counting the bollards.']],
    ]);
    $this->cockpit->seats->report($agent, 'working', 'TICKET-1, hanging lanterns');

    $this->browser->loginUser($this->person('ada', 'Ada', TRUE));
    $events = $this->stream('topics=tickets,runs,questions,agents,sessions,journal:' . $session . '&since=0');
    $body = $this->sent();
    self::assertSame(['tickets', 'runs', 'questions', 'agents', 'sessions', 'journal:' . $session], self::told($events));
    $words = ['Lanterns', 'lantern', 'Paper', 'harbourmaster', 'colour', 'bollards', 'Harbour', 'harbour', 'lamp-agent'];
    foreach ($words as $word) {
      self::assertStringNotContainsString($word, $body);
    }
    foreach ($events as $event) {
      if (($event['event'] ?? '') === 'changed') {
        self::assertMatchesRegularExpression('/^\d+$/', $event['id'] ?? '');
        $data = json_decode($event['data'] ?? '', TRUE);
        self::assertIsArray($data);
        self::assertSame(['topics'], array_keys($data));
      }
    }
  }

  /**
   * No more streams are held than the cockpit allows; one that ends frees.
   */
  public function testNoMoreStreamsThanTheCockpitAllows(): void {
    $this->project();
    $person = $this->member();
    $this->browser->loginUser($person);
    $live = self::service(Live::class);
    self::assertSame(4, $live->limit(), 'four unless it is set');

    // Another process holds every place.
    $other = $this->elsewhere();
    $lock = static function (string $sql, string $name) use ($other): int {
      $statement = $other->prepare($sql);
      $statement->execute([$name]);
      return (int) $statement->fetchColumn();
    };
    foreach ([1, 2, 3, 4] as $place) {
      self::assertSame(1, $lock('SELECT GET_LOCK(?, 0)', $live->place($place)));
    }
    $this->browser->request('GET', '/live?topics=tickets');
    self::assertResponseStatusCodeSame(503);
    self::assertStringContainsString('the page goes on asking on its own', $this->sent());

    // One is freed: a stream takes it, and gives it back when it ends.
    self::assertSame(1, $lock('SELECT RELEASE_LOCK(?)', $live->place(2)));
    $events = $this->stream('topics=tickets');
    self::assertSame(['hello'], array_column($events, 'event'));
    self::assertSame(1, $lock('SELECT GET_LOCK(?, 0)', $live->place(2)), 'the stream gave its place back');
    foreach ([1, 2, 3, 4] as $place) {
      $lock('SELECT RELEASE_LOCK(?)', $live->place($place));
    }

    // Set to 0, every stream is refused.
    self::assertNull($this->held(0, 0)->take());
    self::ensureKernelShutdown();
    $was = [$_SERVER['COCKPIT_LIVE_STREAMS'] ?? NULL, $_ENV['COCKPIT_LIVE_STREAMS'] ?? NULL];
    $_SERVER['COCKPIT_LIVE_STREAMS'] = $_ENV['COCKPIT_LIVE_STREAMS'] = '0';
    try {
      $browser = static::createClient();
      $browser->loginUser($person);
      $browser->request('GET', '/live?topics=tickets');
      self::assertSame(503, $browser->getResponse()->getStatusCode());
      self::assertStringContainsString('COCKPIT_LIVE_STREAMS is 0', (string) $browser->getInternalResponse()->getContent());
    }
    finally {
      unset($_SERVER['COCKPIT_LIVE_STREAMS'], $_ENV['COCKPIT_LIVE_STREAMS']);
      if ($was[0] !== NULL) {
        $_SERVER['COCKPIT_LIVE_STREAMS'] = $was[0];
      }
      if ($was[1] !== NULL) {
        $_ENV['COCKPIT_LIVE_STREAMS'] = $was[1];
      }
    }
  }

}
