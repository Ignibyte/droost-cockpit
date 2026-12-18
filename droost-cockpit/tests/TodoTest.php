<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Removals;
use Droost\Cockpit\Domain\Todos;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Support\Time;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The to-do list: the rules, the pages, the dashboard's panel and the tools.
 */
final class TodoTest extends CockpitTestCase {

  /**
   * The moment the rules are asked about: a clock that does not move.
   */
  private const NOW = '2026-12-16 12:00:00';

  /**
   * The words that name the three forms of a time due.
   */
  private const FORMS = ' is not a time a to-do can be due. Give a date and time as 2026-12-31T17:00:00Z (UTC when it names no offset), a date alone as 2026-12-31 (09:00 UTC that day), or a number and m, h or d for minutes, hours or days from now, as 90m, 2h or 3d. Nothing was saved.';

  /**
   * A to-do is a row of its table, open, by its writer.
   */
  public function testAddedTodoIsOpenRowByItsWriter(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $rae = $this->member('rae', 'Rae');
    $now = self::at(self::NOW);

    $words = " It runs out on the 20th.\r\n\r\nAsk *Ann*. ";
    $tags = [' ops ', 'Certs', 'ops', ''];
    $added = $this->cockpit->todos->add($project, "  Renew the\n certificate ", $words, '2026-12-20', $tags, $agent, $now);
    $wide = $this->cockpit->todos->add(NULL, 'For every project', '', '', [], $rae, $now);

    $row = $this->row(self::whole($added['id']));
    $columns = array_keys($row);
    sort($columns);
    self::assertSame([
      'author',
      'by_person',
      'created_at',
      'description',
      'done_at',
      'done_by',
      'due_at',
      'id',
      'project_id',
      'removed_at',
      'removed_by',
      'tags',
      'title',
      'updated_at',
    ], $columns);
    self::assertSame(
      [
        'Renew the certificate',
        "It runs out on the 20th.\n\nAsk *Ann*.",
        '2026-12-20 09:00:00',
        '["ops","Certs"]',
        'agent',
      ],
      self::pick($row, 'title', 'description', 'due_at', 'tags', 'author'),
    );
    self::assertEquals([$project, 0, NULL, NULL, NULL, NULL], self::pick($row, 'project_id', 'by_person', 'done_at', 'done_by', 'removed_at', 'removed_by'));
    self::assertSame([self::NOW, self::NOW], self::pick($row, 'created_at', 'updated_at'));
    self::assertSame([
      'id' => 1,
      'project' => 'demo',
      'title' => 'Renew the certificate',
      'description' => "It runs out on the 20th.\n\nAsk *Ann*.",
      'due_at' => '2026-12-20 09:00:00',
      'overdue' => FALSE,
      'tags' => ['ops', 'Certs'],
      'author' => 'agent',
      'by_person' => FALSE,
      'created_at' => self::NOW,
      'updated_at' => self::NOW,
      'done' => FALSE,
      'done_at' => NULL,
      'done_by' => NULL,
    ], $added);
    $ofAll = $this->row(self::whole($wide['id']));
    self::assertEquals([NULL, 1, 'Rae', '', NULL, '[]'], self::pick($ofAll, 'project_id', 'by_person', 'author', 'description', 'due_at', 'tags'), 'one of no project is for every project');
    self::assertSame($added, $this->cockpit->todos->get(1, $rae, $now));
  }

  /**
   * What is empty, too long, too many or not UTF-8 is refused.
   */
  public function testEmptyTooLongTooManyOrNotUtf8IsRefused(): void {
    $project = $this->project();
    $other = $this->project('other');
    $agent = $this->agent($project);
    $todos = $this->cockpit->todos;
    $notUtf8 = "caf\xE9";
    // Characters are counted, and not bytes: each of these is two bytes.
    $most = static fn (int $characters): string => str_repeat('é', $characters);
    $ten = array_map(static fn (int $n): string => 'tag-' . $n, range(1, Todos::TAGS));

    $kept = $todos->add($project, $most(Todos::TITLE), $most(Todos::DESCRIPTION), '', array_merge(array_slice($ten, 1), [$most(Todos::TAG)]), $agent);
    $id = self::whole($kept['id']);
    self::assertSame(Todos::DESCRIPTION, mb_strlen(self::words($this->row($id)['description'])), 'what is exactly as long as it may be is kept whole');
    self::assertCount(Todos::TAGS, (array) $kept['tags']);
    // A form sends a line's end as two characters, and it counts as one.
    $lines = str_repeat("é\r\n", intdiv(Todos::DESCRIPTION, 2) - 1) . 'éé';
    self::assertSame(Todos::DESCRIPTION, mb_strlen(self::words($todos->edit($id, NULL, $lines, NULL, NULL, $agent)['description'])));

    $refused = [
      'an empty title' => [['', '', []], 'a to-do needs a title. Nothing was saved.'],
      'a title of spaces' => [[" \n ", '', []], 'a to-do needs a title. Nothing was saved.'],
      'a long title' => [
        [$most(Todos::TITLE + 1), '', []],
        'the title is 201 characters, and a to-do\'s title is at most 200. Nothing was saved.',
      ],
      'a long description' => [
        ['T', $most(Todos::DESCRIPTION + 1), []],
        'the description is 20,001 characters, and a to-do\'s description is at most 20,000. Nothing was saved.',
      ],
      'too many tags' => [
        ['T', '', array_merge($ten, ['one-more'])],
        'a to-do has at most 10 tags, and this one was given 11. Nothing was saved.',
      ],
      'a long tag' => [
        ['T', '', ['fine', str_repeat('x', Todos::TAG + 1)]],
        'the tag "xxxxxxxxxxxxxxxxxxxx…" is 41 characters, and a tag is at most 40. Nothing was saved.',
      ],
      'a tag with a comma' => [
        ['T', '', ['one,two']],
        'the tag "one,two" holds a comma, and a tag holds none: give each tag on its own. Nothing was saved.',
      ],
      'a title that is not UTF-8' => [[$notUtf8, '', []], 'the title is not valid UTF-8. Nothing was saved.'],
      'a description that is not UTF-8' => [
        ['T', $notUtf8, []],
        'the description is not valid UTF-8. Nothing was saved.',
      ],
      'a tag that is not UTF-8' => [['T', '', [$notUtf8]], 'a tag is not valid UTF-8. Nothing was saved.'],
    ];
    $before = $this->everything();
    foreach ($refused as $what => [[$title, $description, $tags], $words]) {
      self::assertSame([400, $words], self::refusal(fn () => $todos->add($project, $title, $description, '', $tags, $agent)), 'adding ' . $what);
      self::assertSame([400, $words], self::refusal(fn () => $todos->edit($id, $title, $description, '', $tags, $agent)), 'editing to ' . $what);
    }
    // The same tag twice is one tag, so eleven given may be ten.
    self::assertSame([0, ''], self::refusal(fn () => $todos->edit($id, NULL, NULL, NULL, array_merge($ten, ['TAG-1']), $agent)));
    self::assertSame($ten, $todos->get($id, $agent)['tags']);
    $before = $this->everything();
    self::assertSame([404, 'no such project. Nothing was saved.'], self::refusal(fn () => $todos->add(999, 'T', '', '', [], $agent)));
    self::assertSame([404, 'no such project. Nothing was saved.'], self::refusal(fn () => $todos->add($other, 'T', '', '', [], $agent)), 'a project the writer may not use');
    self::assertSame($before, $this->everything(), 'a refusal keeps nothing');
    self::assertSame(1, $this->rows('todos'));
  }

  /**
   * An edit changes what it is given, and what is left out stays.
   */
  public function testEditChangesWhatIsGivenAndKeepsTheRest(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $rae = $this->member('rae', 'Rae');
    $todos = $this->cockpit->todos;
    $now = self::at(self::NOW);
    $later = self::at('2026-12-17 08:30:00');
    $id = self::whole($todos->add($project, 'Renew it', 'Before the 20th.', '2026-12-20', ['ops'], $agent, $now)['id']);
    $todos->done($id, $rae, $now);
    $start = $this->row($id);

    $same = $todos->edit($id, NULL, NULL, NULL, NULL, $rae, $later);
    self::assertSame(['Renew it', 'Before the 20th.', '2026-12-20 09:00:00', ['ops']], self::pick($same, 'title', 'description', 'due_at', 'tags'), 'what is left out stays');
    self::assertSame('2026-12-17 08:30:00', $same['updated_at']);

    $retitled = $todos->edit($id, " Renew the\ncertificate ", NULL, NULL, NULL, $rae, $later);
    self::assertSame(['Renew the certificate', 'Before the 20th.', '2026-12-20 09:00:00', ['ops']], self::pick($retitled, 'title', 'description', 'due_at', 'tags'));
    $moved = $todos->edit($id, NULL, NULL, '2d', ['ops', 'certs'], $agent, $later);
    self::assertSame(['Renew the certificate', '2026-12-19 08:30:00', ['ops', 'certs']], self::pick($moved, 'title', 'due_at', 'tags'));
    $cleared = $todos->edit($id, NULL, '', '', [], $agent, $later);
    self::assertSame(['Renew the certificate', '', NULL, []], self::pick($cleared, 'title', 'description', 'due_at', 'tags'), 'an empty time due clears it, and an empty list the tags');

    $row = $this->row($id);
    self::assertSame(['Renew the certificate', '', NULL, '[]', '2026-12-17 08:30:00'], self::pick($row, 'title', 'description', 'due_at', 'tags', 'updated_at'));
    self::assertSame(
      self::pick($start, 'author', 'by_person', 'created_at', 'done_at', 'done_by', 'project_id'),
      self::pick($row, 'author', 'by_person', 'created_at', 'done_at', 'done_by', 'project_id'),
      'who wrote it, when, and its crossing off stay',
    );
    self::assertSame(['agent', self::NOW, self::NOW, 'Rae'], self::pick($row, 'author', 'created_at', 'done_at', 'done_by'));
  }

  /**
   * A time due is a date and time, a date alone, or so long from now.
   */
  public function testTimeDueIsReadInThreeForms(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $todos = $this->cockpit->todos;
    $now = self::at(self::NOW);

    $read = [
      // A date and time: UTC when it names no offset.
      '2026-12-31T17:00:00Z' => '2026-12-31 17:00:00',
      '2026-12-31t17:00:00z' => '2026-12-31 17:00:00',
      '2026-12-31T17:00:00' => '2026-12-31 17:00:00',
      '2026-12-31T17:00' => '2026-12-31 17:00:00',
      '2026-12-31 17:00' => '2026-12-31 17:00:00',
      '2026-12-31 17:00:45' => '2026-12-31 17:00:45',
      '2026-12-31T17:00:00.250Z' => '2026-12-31 17:00:00',
      // With an offset it is that moment, kept as UTC.
      '2026-12-31T17:00:00-06:00' => '2026-12-31 23:00:00',
      '2026-12-31T17:00:00+0530' => '2026-12-31 11:30:00',
      '2026-12-31T17:00+02' => '2026-12-31 15:00:00',
      '2027-01-01T00:30:00+01:00' => '2026-12-31 23:30:00',
      // A date alone: 09:00 UTC that day.
      '2026-12-31' => '2026-12-31 09:00:00',
      ' 2028-02-29 ' => '2028-02-29 09:00:00',
      // So long from now.
      '90m' => '2026-12-16 13:30:00',
      '2h' => '2026-12-16 14:00:00',
      '3d' => '2026-12-19 12:00:00',
      '3 D' => '2026-12-19 12:00:00',
      '0m' => self::NOW,
      // No time.
      '' => NULL,
      '  ' => NULL,
    ];
    foreach ($read as $given => $kept) {
      self::assertSame($kept, Time::text(Todos::due((string) $given, $now)), sprintf('"%s"', $given));
    }
    self::assertSame('UTC', Todos::due('2026-12-31T17:00:00-06:00', $now)?->getTimezone()->getName());
    $added = $todos->add($project, 'Dated', '', '2026-12-31', [], $agent, $now);
    self::assertSame('2026-12-31 09:00:00', $this->row(self::whole($added['id']))['due_at'], 'a date alone is kept as 09:00 UTC');

    $refused = [
      'tomorrow',
      'next week',
      '31/12/2026',
      '12-31-2026',
      '2026-02-30',
      '2026-13-01',
      '2026-12-31T25:00:00Z',
      '2026-12-31T17:60',
      '2026-12-31T17',
      '2026-12-31T17:00:00 Europe/Paris',
      '1969-12-31',
      '3w',
      '-2h',
      '1.5h',
      '2h30m',
      'd',
      '1700000000',
    ];
    $before = $this->everything();
    foreach ($refused as $given) {
      $words = '"' . $given . '"' . self::FORMS;
      self::assertSame([400, $words], self::refusal(static fn () => Todos::due($given, $now)), $given);
      self::assertSame([400, $words], self::refusal(fn () => $todos->add($project, 'T', '', $given, [], $agent, $now)), 'adding one due ' . $given);
      self::assertSame([400, $words], self::refusal(fn () => $todos->edit(1, NULL, NULL, $given, NULL, $agent, $now)), 'editing one to be due ' . $given);
    }
    self::assertSame([400, 'that' . self::FORMS], self::refusal(static fn () => Todos::due("caf\xE9", $now)));
    self::assertStringStartsWith('"' . str_repeat('x', 60) . '…" is not', self::refusal(static fn () => Todos::due(str_repeat('x', 500), $now))[1]);
    self::assertSame($before, $this->everything(), 'a time that cannot be read keeps nothing');
  }

  /**
   * A person and a manager's seat cross off; an agent's seat does not.
   */
  public function testPersonAndManagerCrossOffAndAgentIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $todos = $this->cockpit->todos;
    $now = self::at(self::NOW);
    $later = self::at('2026-12-17 08:30:00');
    $first = self::whole($todos->add($project, 'First', '', '', [], $agent, $now)['id']);
    $second = self::whole($todos->add($project, 'Second', '', '', [], $agent, $now)['id']);

    $done = $todos->done($first, $rae, $now);
    self::assertSame([TRUE, self::NOW, 'Rae'], self::pick($done, 'done', 'done_at', 'done_by'));
    self::assertSame([self::NOW, 'Rae', self::NOW], self::pick($this->row($first), 'done_at', 'done_by', 'updated_at'));
    $byDesk = $todos->done($second, $desk, $later);
    self::assertSame([TRUE, '2026-12-17 08:30:00', 'desk'], self::pick($byDesk, 'done', 'done_at', 'done_by'), 'a manager\'s seat acts on its person\'s word');

    // Crossed off again, by anyone, it is as it was the first time.
    $before = $this->everything();
    self::assertSame($done, $todos->done($first, $desk, $later));
    self::assertSame($done, $todos->done($first, $rae, $later));
    self::assertSame($before, $this->everything(), 'crossing off one that is crossed off changes nothing');

    // An agent's seat asks, and is told it is a person's.
    $asks = [
      'crossing off one that is crossed off' => fn () => $todos->done($first, $agent, $later),
      'putting one back' => fn () => $todos->reopen($first, $agent, $later),
    ];
    foreach ($asks as $what => $ask) {
      self::assertSame([403, Todos::A_PERSONS], self::refusal($ask), $what);
    }
    $reopened = $todos->reopen($second, $desk, $later);
    $open = $this->everything();
    self::assertSame([403, Todos::A_PERSONS], self::refusal(fn () => $todos->done($second, $agent, $later)), 'crossing off an open one');
    self::assertSame([403, Todos::A_PERSONS], self::refusal(fn () => $todos->done(999, $agent, $later)), 'it is told so before whether there is one');
    self::assertSame($open, $this->everything(), 'the row is as it was');
    self::assertStringContainsString('is a person\'s', Todos::A_PERSONS);
    self::assertStringEndsWith('Nothing was saved. Leave it open, and say what you did in its description (todo_edit).', Todos::A_PERSONS);

    // Put back, it is open; put back again, nothing changes.
    self::assertSame([FALSE, NULL, NULL], self::pick($reopened, 'done', 'done_at', 'done_by'));
    self::assertSame([NULL, NULL], self::pick($this->row($second), 'done_at', 'done_by'));
    self::assertSame($reopened, $todos->reopen($second, $rae, $later));
    self::assertSame($open, $this->everything(), 'putting back an open one changes nothing');
    self::assertSame([FALSE, NULL, NULL], self::pick($todos->reopen($first, $rae, $later), 'done', 'done_at', 'done_by'));
    // Crossed off anew, it has the new time.
    self::assertSame(['2026-12-17 08:30:00', 'Rae'], self::pick($todos->done($first, $rae, $later), 'done_at', 'done_by'));
  }

  /**
   * The list is in order, keeps seven days of the crossed off, and filters.
   */
  public function testListIsOrderedWindowedAndFiltered(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae', 'one');
    $todos = $this->cockpit->todos;
    $now = self::at(self::NOW);
    $add = function (string $title, string $due, array $tags = [], ?int $project = NULL) use ($todos, $desk, $now): int {
      $tags = array_values(array_filter($tags, is_string(...)));
      return self::whole($todos->add($project, $title, '', $due, $tags, $desk, $now)['id']);
    };

    $undated = $add('Undated', '', ['ops'], $one);
    $nextWeek = $add('Next week', '2026-12-23T12:00:00Z', [], $two);
    $overdue = $add('Overdue', '2026-12-16T11:59:59Z', ['Ops']);
    $dueNow = $add('Due now', self::NOW, [], $one);
    $soon = $add('In an hour', '60m', ['ops', 'certs'], $one);
    $alsoSoon = $add('Also in an hour', '2026-12-16T13:00:00Z', [], $two);
    $alsoUndated = $add('Undated too', '', [], $two);
    $tomorrow = $add('Tomorrow at noon', '1d');
    $gone = $add('Removed', '1h', ['ops'], $one);
    $todos->remove($gone, $rae);

    $justNow = $add('Crossed off just now', '', ['ops'], $one);
    $inside = $add('Crossed off seven days ago', '2026-12-01', [], $two);
    $outside = $add('Crossed off a second before that', '', ['OPS'], $one);
    $old = $add('Crossed off last month', '', [], $two);
    $sameMoment = $add('Crossed off at the same moment', '', []);
    $todos->done($inside, $desk, self::at('2026-12-09 12:00:00'));
    $todos->done($outside, $rae, self::at('2026-12-09 11:59:59'));
    $todos->done($old, $desk, self::at('2026-11-16 12:00:00'));
    $todos->done($justNow, $rae, $now);
    $todos->done($sameMoment, $rae, $now);

    $ids = static fn (array $todos): array => array_column($todos, 'id');
    $all = $todos->listing($desk, NULL, NULL, FALSE, NULL, $now);
    self::assertSame([$overdue, $dueNow, $soon, $alsoSoon, $tomorrow, $nextWeek, $undated, $alsoUndated], $ids($all['open']), 'those with a time first, soonest first, then the undated, each by id');
    self::assertSame([$sameMoment, $justNow, $inside], $ids($all['done']), 'newest crossed off first, of the last seven days');
    self::assertSame(2, $all['older'], 'how many older ones were left out');
    self::assertSame(
      [
        $overdue => TRUE,
        $dueNow => FALSE,
        $soon => FALSE,
        $alsoSoon => FALSE,
        $tomorrow => FALSE,
        $nextWeek => FALSE,
        $undated => FALSE,
        $alsoUndated => FALSE,
      ],
      array_column($all['open'], 'overdue', 'id'),
      'an open one whose time is past is overdue, and one due this second is not yet',
    );
    self::assertSame([FALSE, FALSE, FALSE], array_column($all['done'], 'overdue'), 'one that is crossed off is not overdue, whatever its time');
    self::assertSame([TRUE, TRUE], [$all['open'][0]['done'] === FALSE, $all['done'][0]['done']]);

    $every = $todos->listing($desk, NULL, NULL, TRUE, NULL, $now);
    self::assertSame([$sameMoment, $justNow, $inside, $outside, $old], $ids($every['done']), 'all of them when all are asked for');
    self::assertSame(0, $every['older']);
    self::assertSame($ids($all['open']), $ids($every['open']));

    // A second later the one crossed off seven days ago has left.
    $next = $todos->listing($desk, NULL, NULL, FALSE, NULL, self::at('2026-12-16 12:00:01'));
    self::assertSame([[$sameMoment, $justNow], 3], [$ids($next['done']), $next['older']]);
    self::assertTrue($next['open'][1]['overdue'], 'and the one due a second ago is overdue');

    // One project's, and those of every project.
    $ofOne = $todos->listing($desk, $one, NULL, FALSE, NULL, $now);
    self::assertSame([$overdue, $dueNow, $soon, $tomorrow, $undated], $ids($ofOne['open']));
    self::assertSame([[$sameMoment, $justNow], 1], [$ids($ofOne['done']), $ofOne['older']]);
    self::assertSame($ofOne, $todos->listing($rae, NULL, NULL, FALSE, NULL, $now), 'which is what a person in that project alone is listed');

    // Those with a tag, whatever its case.
    foreach (['ops', 'OPS', ' Ops '] as $tag) {
      $tagged = $todos->listing($desk, NULL, $tag, FALSE, NULL, $now);
      self::assertSame([$overdue, $soon, $undated], $ids($tagged['open']), $tag);
      self::assertSame([[$justNow], 1], [$ids($tagged['done']), $tagged['older']], $tag);
    }
    $certs = $todos->listing($desk, $one, 'certs', TRUE, NULL, $now);
    self::assertSame([[$soon], [], 0], [$ids($certs['open']), $ids($certs['done']), $certs['older']]);
    self::assertSame(['open' => [], 'done' => [], 'older' => 0], $todos->listing($desk, NULL, 'nothing-has-this', FALSE, NULL, $now));
    self::assertSame($ids($all['open']), $ids($todos->listing($desk, NULL, ' ', FALSE, NULL, $now)['open']), 'an empty tag is no tag');

    // What is due by a moment: at or before it.
    $due = static fn (?int $minutes): array => $ids($todos->listing($desk, NULL, NULL, FALSE, $minutes, $now)['open']);
    self::assertSame([$overdue, $dueNow], $due(0), 'due now: at or before the moment');
    self::assertSame([$overdue, $dueNow], $due(59));
    self::assertSame([$overdue, $dueNow, $soon, $alsoSoon], $due(60), 'due within the hour: at or before its end');
    self::assertSame([$overdue, $dueNow, $soon, $alsoSoon, $tomorrow], $due(1440));
    self::assertSame([$overdue, $dueNow, $soon, $alsoSoon, $tomorrow, $nextWeek], $due(20000), 'the undated are never due');
    self::assertSame([$overdue, $dueNow], $due(-30), 'less than none is none');
    $dueDone = $todos->listing($desk, NULL, NULL, FALSE, 0, $now);
    self::assertSame([[$sameMoment, $justNow, $inside], 2], [$ids($dueDone['done']), $dueDone['older']], 'the crossed off ones are listed as ever');
    self::assertSame([$overdue], $ids($todos->listing($desk, NULL, 'ops', FALSE, 0, $now)['open']));

    self::assertNotContains($gone, array_merge($ids($every['open']), $ids($every['done'])), 'one that was removed is not listed');
  }

  /**
   * A to-do is its project's people's and seats', and of no other's.
   */
  public function testTodoIsReachedByItsProjectAndNoOther(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $inOne = $this->agent($one, 'agent-one');
    $inTwo = $this->agent($two, 'agent-two');
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae', 'one');
    $admin = $this->person('chad', 'Chad', TRUE);
    $nobody = $this->person('ann', 'Ann');
    $todos = $this->cockpit->todos;
    $ofOne = self::whole($todos->add($one, 'Of one', 'Gin.', '', [], $inOne)['id']);
    $ofTwo = self::whole($todos->add($two, 'Of two', 'Claro.', '', [], $inTwo)['id']);
    $ofAll = self::whole($todos->add(NULL, 'Of all', 'Both.', '', [], $desk)['id']);
    $todos->done($ofTwo, $desk);

    $titles = static fn (array $listing): array => array_merge(
      array_column((array) $listing['open'], 'title'),
      array_column((array) $listing['done'], 'title'),
    );
    self::assertSame(['Of one', 'Of all'], $titles($todos->listing($inOne)));
    self::assertSame(['Of one', 'Of all'], $titles($todos->listing($rae)));
    self::assertSame(['Of all', 'Of two'], $titles($todos->listing($inTwo)));
    self::assertSame(['Of one', 'Of all', 'Of two'], $titles($todos->listing($desk)));
    self::assertSame(['Of one', 'Of all', 'Of two'], $titles($todos->listing($admin)));
    self::assertSame(['Of all', 'Of two'], $titles($todos->listing($admin, $two)));
    self::assertSame(['Of all'], $titles($todos->listing($nobody)), 'someone in no project reaches those of every project');
    self::assertSame([404, 'no such project.'], self::refusal(fn () => $todos->listing($rae, $two)));
    self::assertSame('Both.', $todos->get($ofAll, $inOne)['description']);
    self::assertSame('Claro.', $todos->get($ofTwo, $desk)['description']);
    self::assertSame('Gin, and tonic.', $todos->edit($ofOne, NULL, 'Gin, and tonic.', NULL, NULL, $rae)['description'], 'a person edits what a seat wrote');
    self::assertSame('For all.', $todos->edit($ofAll, NULL, 'For all.', NULL, NULL, $inTwo)['description'], 'and any seat one of every project');

    // Another project's reads as one that is not there does.
    $bound = $this->manager('desk-one', $one);
    $before = $this->everything();
    self::assertSame([404, 'no to-do 999.'], self::refusal(fn () => $todos->get(999, $rae)));
    self::assertSame([404, 'no to-do 999. Nothing was saved.'], self::refusal(fn () => $todos->edit(999, 'T', NULL, NULL, NULL, $rae)));
    $missing = [404, sprintf('no to-do %d.', $ofTwo)];
    $unsaved = [404, sprintf('no to-do %d. Nothing was saved.', $ofTwo)];
    foreach (['an agent' => $inOne, 'a person' => $rae, 'someone in no project' => $nobody] as $who => $by) {
      self::assertSame($missing, self::refusal(fn () => $todos->get($ofTwo, $by)), $who . ' reading');
      self::assertSame($unsaved, self::refusal(fn () => $todos->edit($ofTwo, 'Slipped in', NULL, NULL, NULL, $by)), $who . ' editing');
    }
    foreach (['a person' => $rae, 'someone in no project' => $nobody] as $who => $by) {
      self::assertSame($unsaved, self::refusal(fn () => $todos->done($ofTwo, $by)), $who . ' crossing off');
      self::assertSame($unsaved, self::refusal(fn () => $todos->reopen($ofTwo, $by)), $who . ' putting back');
      self::assertSame($unsaved, self::refusal(fn () => $todos->remove($ofTwo, $by)), $who . ' removing');
    }
    // A manager's seat bound to the first project is no nearer.
    self::assertSame($unsaved, self::refusal(fn () => $todos->reopen($ofTwo, $bound)));
    self::assertSame($before, $this->everything());

    // A removed project's are there for nobody, an admin included.
    $this->cockpit->projects->remove('two', $admin, 'Closed.');
    self::assertSame($missing, self::refusal(fn () => $todos->get($ofTwo, $admin)));
    self::assertSame($unsaved, self::refusal(fn () => $todos->reopen($ofTwo, $admin)));
    self::assertSame(['Of one', 'Of all'], $titles($todos->listing($admin, NULL, NULL, TRUE)));
    self::assertSame(0, $todos->listing($admin)['older']);
  }

  /**
   * A person removes one: it is hidden and kept; a seat is refused.
   */
  public function testPersonRemovesTodoAndSeatIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $todos = $this->cockpit->todos;
    $kept = self::whole($todos->add($project, 'Kept', '', '', [], $agent)['id']);
    $id = self::whole($todos->add($project, 'Written twice', 'The same again.', '1h', ['ops'], $agent)['id']);

    $before = $this->everything();
    foreach ([$agent, $desk] as $seat) {
      self::assertSame([403, Removals::A_PERSONS], self::refusal(fn () => $todos->remove($id, $seat)), $seat->role . ' removing');
    }
    self::assertSame($before, $this->everything());
    self::assertSame(0, $this->rows('removals'));

    $todos->remove($id, $rae, 'It is there twice.');
    self::assertSame([$kept], array_column($todos->listing($agent, NULL, NULL, TRUE)['open'], 'id'));
    self::assertSame([404, sprintf('no to-do %d.', $id)], self::refusal(fn () => $todos->get($id, $rae)));
    $unsaved = [404, sprintf('no to-do %d. Nothing was saved.', $id)];
    self::assertSame($unsaved, self::refusal(fn () => $todos->edit($id, 'After', NULL, NULL, NULL, $agent)));
    self::assertSame($unsaved, self::refusal(fn () => $todos->done($id, $rae)));
    self::assertSame($unsaved, self::refusal(fn () => $todos->remove($id, $rae)), 'it is removed once');
    $row = $this->row($id);
    self::assertSame(['Written twice', 'The same again.', 'Rae', NULL], self::pick($row, 'title', 'description', 'removed_by', 'done_at'), 'the row is kept, and is not crossed off');
    self::assertNotNull($row['removed_at']);
    $line = $this->cockpit->unit->em->getConnection()->fetchAssociative('SELECT kind, name, title, project_slug, actor, reason, note FROM removals');
    self::assertSame(['todo', (string) $id, 'Written twice', 'demo', 'Rae', 'It is there twice.', 'open'], array_values((array) $line));

    $listed = $this->tool($agent, 'todo_list', ['all' => TRUE])['data'];
    self::assertSame([[$kept], []], [array_column((array) $listed['open'], 'id'), $listed['done']]);
    $gone = $this->tool($agent, 'todo_edit', ['id' => $id, 'title' => 'After']);
    self::assertSame([TRUE, $unsaved[1]], [$gone['error'], $gone['text']]);
    $this->browser->loginUser($rae);
    foreach (['/edit' => 'GET', '/remove' => 'GET', '/done' => 'POST', '/reopen' => 'POST'] as $page => $method) {
      $this->browser->request($method, '/todo/' . $id . $page);
      self::assertResponseStatusCodeSame(404, $page);
    }
    $crawler = $this->browser->request('GET', '/todo?all=1');
    self::assertSame(['Kept'], $crawler->filter('tr.todo .todo__title')->each(static fn ($title): string => $title->text()));
    self::assertSame([], $crawler->filter('#panel-todos')->each(static fn ($panel): string => $panel->text()));
    $crawler = $this->browser->request('GET', '/activity?log=removed');
    self::assertStringContainsString(sprintf('removed the to-do %d Written twice', $id), $crawler->filter('#removed .timeline__item')->text());
    self::assertStringContainsString('It is there twice.', $crawler->filter('#removed .timeline__item')->text());
  }

  /**
   * The To-do link is in the cockpit's bar, and marked on its pages.
   */
  public function testTodoIsInTheBarAndMarkedOnItsPages(): void {
    $project = $this->project();
    $this->cockpit->todos->add($project, 'Renew it', '', '', [], $this->agent($project));
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/');
    $links = $crawler->filter('.masthead > .topbar .nav__label')->each(static fn ($label): string => $label->text());
    self::assertSame(['Dashboard', 'Questions', 'Agents', 'Activity', 'Scratchpad', 'Research', 'Pages', 'To-do'], array_slice($links, 0, 8));
    self::assertSame('/todo', $crawler->filter('.topbar .nav__link')->eq(7)->attr('href'));
    self::assertSame(['Dashboard'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())));
    foreach (['/todo', '/todo?all=1', '/todo/new', '/todo/1/edit', '/todo/1/remove'] as $path) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      self::assertSame(['To-do'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())), $path);
    }
  }

  /**
   * The page lists the open ones, then the ones crossed off of late.
   */
  public function testPageListsOpenThenCrossedOff(): void {
    $project = $this->project();
    $this->project('other');
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $todos = $this->cockpit->todos;
    $this->browser->loginUser($rae);

    $crawler = $this->browser->request('GET', '/todo');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('#todos-open .empty', 'Nothing is open.');
    self::assertSelectorTextContains('#todos-done .empty', 'None was crossed off in the last 7 days.');
    self::assertCount(0, $crawler->filter('#todos-older'));
    self::assertCount(1, $crawler->filter('.page-actions a[href="/todo/new"]'), 'with none, New is still offered');

    $now = Time::now();
    $undated = self::whole($todos->add($project, 'Undated <b>one</b>', '', '', [], $agent)['id']);
    $markup = "Ask **Ann**.\n\n<img src=x onerror=alert(1)> <script>alert(2)</script> [a link](javascript:alert(3))";
    $late = self::whole($todos->add(NULL, 'Late', $markup, '2026-01-05T08:00:00Z', ['ops', 'certs & keys'], $desk)['id']);
    $soon = self::whole($todos->add($project, 'Soon', '', '3d', [], $agent)['id']);
    self::whole($todos->add($this->cockpit->projects->id('other'), 'Not theirs', 'Elsewhere.', '1h', [], $desk)['id']);
    $ticked = self::whole($todos->add($project, 'Ticked today', 'It **was** done.', '', ['ops'], $agent)['id']);
    $before = self::whole($todos->add($project, 'Ticked the day before', '', '', [], $agent)['id']);
    $long = self::whole($todos->add($project, 'Ticked long ago', '', '', [], $agent)['id']);
    $longer = self::whole($todos->add(NULL, 'Ticked longer ago', '', '', [], $agent)['id']);
    $todos->done($ticked, $rae, $now);
    $todos->done($before, $desk, $now->modify('-1 day'));
    $todos->done($long, $rae, $now->modify('-8 days'));
    $todos->done($longer, $rae, $now->modify('-30 days'));

    $crawler = $this->browser->request('GET', '/todo');
    self::assertResponseIsSuccessful();
    $html = (string) $this->browser->getResponse()->getContent();
    $rows = static fn (Crawler $crawler, string $card): array => $crawler->filter($card . ' tr.todo')->each(static fn (Crawler $row): string => (string) $row->attr('id'));
    self::assertSame(['todo-' . $late, 'todo-' . $soon, 'todo-' . $undated], $rows($crawler, '#todos-open'), 'soonest due first, then the undated');
    self::assertSame(['todo-' . $ticked, 'todo-' . $before], $rows($crawler, '#todos-done'), 'then the ones crossed off in the last seven days, newest first');
    self::assertStringNotContainsString('Not theirs', $html);

    $first = $crawler->filter('#todo-' . $late);
    self::assertStringContainsString('Late', $first->filter('.todo__title')->text());
    self::assertSame(['ops', 'certs & keys'], $first->filter('.todo__tag')->each(static fn ($tag): string => $tag->text()));
    self::assertSame('Ann', $first->filter('.todo__description strong')->text(), 'the description is Markdown');
    self::assertSame('every project', $first->filter('.todo__about')->text());
    self::assertSame('overdue', $first->filter('.todo__due .badge--danger')->text(), 'one whose time is past is marked');
    self::assertStringContainsString('2026-01-05 08:00 UTC', $first->filter('.todo__due')->text());
    self::assertStringContainsString('desk', $first->filter('.todo__by')->text());
    self::assertTrue($first->matches('.todo--overdue'));
    $second = $crawler->filter('#todo-' . $soon);
    self::assertCount(0, $second->filter('.todo__due .badge'), 'one that is not yet due is not marked');
    self::assertStringContainsString($now->modify('+3 days')->format('Y-m-d H:i') . ' UTC', $second->filter('.todo__due')->text());
    self::assertSame('demo', $second->filter('.todo__about')->text());
    self::assertStringContainsString('agent', $second->filter('.todo__by')->text());
    self::assertSame('no time', $crawler->filter('#todo-' . $undated . ' .todo__due')->text());
    self::assertSame('Undated <b>one</b>', $crawler->filter('#todo-' . $undated . ' .todo__title')->text());
    foreach (['<img src=x', '<script>alert', 'href="javascript:', '<b>one'] as $markup) {
      self::assertStringNotContainsString($markup, $html, 'what was written as markup is not markup: ' . $markup);
    }
    self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html, 'it is shown as the text it is');
    foreach (['/todo/' . $late . '/edit', '/todo/' . $late . '/remove'] as $link) {
      self::assertCount(1, $first->filter(sprintf('a[href="%s"]', $link)), $link);
    }

    $crossed = $crawler->filter('#todo-' . $ticked);
    self::assertStringContainsString('by Rae', $crossed->filter('.todo__due')->text(), 'who crossed it off');
    self::assertSame('was', $crossed->filter('.todo__description strong')->text());
    self::assertStringContainsString('by desk', $crawler->filter('#todo-' . $before . ' .todo__due')->text());
    self::assertSame('2 older crossed off to-dos are not shown. Show all', $crawler->filter('#todos-older')->text());
    self::assertSame('/todo?all=1', $crawler->filter('#todos-older a')->attr('href'));

    $crawler = $this->browser->request('GET', '/todo?all=1');
    self::assertSame(['todo-' . $ticked, 'todo-' . $before, 'todo-' . $long, 'todo-' . $longer], $rows($crawler, '#todos-done'), 'all of them');
    self::assertSame(['todo-' . $late, 'todo-' . $soon, 'todo-' . $undated], $rows($crawler, '#todos-open'));
    self::assertSame('/todo', $crawler->filter('#todos-older a')->attr('href'));
    self::assertStringNotContainsString('not shown', $crawler->filter('#todos-older')->text());

    // With one older one, the line says one.
    $todos->remove($longer, $this->cockpit->unit->em->getRepository(User::class)->findOneBy(['username' => 'rae']) ?? $rae);
    self::assertSame('1 older crossed off to-do is not shown. Show all', $this->browser->request('GET', '/todo')->filter('#todos-older')->text());
  }

  /**
   * A button crosses one off as the person, and a button puts it back.
   */
  public function testPersonCrossesOffAndPutsBack(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $rae = $this->member('rae', 'Rae');
    $this->cockpit->todos->add($project, 'Renew it', '', '1h', [], $agent);
    $this->cockpit->todos->add($project, 'Leave this', '', '', [], $agent);
    $this->browser->loginUser($rae);

    $crawler = $this->browser->request('GET', '/todo');
    $forms = $crawler->filter('#todos-open tr.todo form');
    self::assertSame(['/todo/1/done', '/todo/2/done'], $forms->each(static fn ($form): ?string => $form->attr('action')));
    self::assertSame(['post', 'post'], $forms->each(static fn ($form): string => strtolower((string) $form->attr('method'))));
    self::assertCount(2, $crawler->filter('#todos-open form input[name=_token][value]'));
    self::assertCount(0, $crawler->filter('#todos-done form'));
    self::assertCount(0, $crawler->filter('a[href$="/done"], a[href$="/reopen"]'), 'nothing is crossed off by following a link');

    $this->browser->submit($crawler->filter('#todo-1 form')->selectButton('Cross off')->form());
    self::assertResponseRedirects('/todo');
    $row = $this->row(1);
    self::assertSame('Rae', $row['done_by']);
    self::assertNotNull($row['done_at']);
    self::assertNull($this->row(2)['done_at']);
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', '“Renew it” is crossed off.');
    self::assertSame(['todo-2'], $crawler->filter('#todos-open tr.todo')->each(static fn ($row): ?string => $row->attr('id')));
    self::assertSame(['todo-1'], $crawler->filter('#todos-done tr.todo')->each(static fn ($row): ?string => $row->attr('id')));
    self::assertSame('/todo/1/reopen', $crawler->filter('#todos-done form')->attr('action'));

    // Sent again, it keeps the first time.
    $token = (string) $crawler->filter('#todo-2 form input[name=_token]')->attr('value');
    $this->cockpit->unit->em->getConnection()->executeStatement("UPDATE todos SET done_at = '2026-01-01 00:00:00' WHERE id = 1");
    $this->cockpit->unit->em->clear();
    $this->browser->request('POST', '/todo/1/done', ['_token' => $token]);
    self::assertResponseRedirects('/todo');
    self::assertSame(['2026-01-01 00:00:00', 'Rae'], self::pick($this->row(1), 'done_at', 'done_by'));

    // It was crossed off long ago, so it is on the page of all, and put
    // back from there goes back there.
    $crawler = $this->browser->request('GET', '/todo?all=1');
    $this->browser->submit($crawler->filter('#todo-1 form')->selectButton('Put back')->form());
    self::assertResponseRedirects('/todo?all=1');
    self::assertSame([NULL, NULL], self::pick($this->row(1), 'done_at', 'done_by'));
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', '“Renew it” is back on the list.');
    self::assertSame(['todo-1', 'todo-2'], $crawler->filter('#todos-open tr.todo')->each(static fn ($row): ?string => $row->attr('id')));
  }

  /**
   * The New form saves a to-do as the person, or says why it did not.
   */
  public function testPersonAddsTodo(): void {
    $project = $this->project();
    $this->project('other');
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/todo/new');
    self::assertResponseIsSuccessful();
    self::assertSame(['demo', 'Every project'], $crawler->filter('#project option')->each(static fn ($option): string => $option->text()), 'their projects, and every project');
    $token = (string) $crawler->filter('#todo-form input[name=_token]')->attr('value');

    $this->browser->submitForm('Write it down', [
      'project' => 'demo',
      'title' => 'Renew the certificate',
      'description' => "It runs out.\r\n\r\n- Ask Ann",
      'due' => '2026-12-31',
      'tags' => ' ops, Certs ,, ops',
    ]);
    self::assertResponseRedirects('/todo');
    $row = $this->row(1);
    self::assertSame(
      ['Renew the certificate', "It runs out.\n\n- Ask Ann", '2026-12-31 09:00:00', '["ops","Certs"]', 'Rae'],
      self::pick($row, 'title', 'description', 'due_at', 'tags', 'author'),
    );
    self::assertEquals([$project, 1, NULL], self::pick($row, 'project_id', 'by_person', 'done_at'));
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Written down.');
    self::assertSelectorTextContains('#todo-1 .todo__title', 'Renew the certificate');

    $fields = [
      '_token' => $token,
      'title' => 'For all',
      'description' => '',
      'due' => '2026-12-31T17:00:00-06:00',
      'tags' => '',
    ];
    $this->browser->request('POST', '/todo/new', $fields + ['project' => '']);
    self::assertResponseRedirects('/todo');
    self::assertSame([NULL, '2026-12-31 23:00:00', '[]'], self::pick($this->row(2), 'project_id', 'due_at', 'tags'), 'every project, and the moment as UTC');
    $this->browser->request('POST', '/todo/new', ['due' => '2h', 'title' => 'Soon', 'project' => 'demo'] + $fields);
    self::assertEqualsWithDelta(time() + 7200, strtotime(self::words($this->row(3)['due_at']) . ' UTC'), 5, 'so long from now');

    // A refusal shows the form again as it was typed, and saves nothing.
    $before = $this->everything();
    $typed = [
      'project' => '',
      'title' => 'Kept on the form',
      'description' => "Typed,\nand not lost.",
      'due' => 'tomorrow-ish',
      'tags' => 'one, two',
    ];
    $crawler = $this->browser->request('POST', '/todo/new', $typed + ['_token' => $token]);
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.flash--error', '"tomorrow-ish" is not a time a to-do can be due. Give a date and time as 2026-12-31T17:00:00Z');
    self::assertSelectorTextContains('.flash--error', 'Nothing was saved.');
    self::assertSame("Typed,\nand not lost.", $crawler->filter('textarea[name="description"]')->text(NULL, FALSE));
    self::assertSame(['Kept on the form', 'tomorrow-ish', 'one, two'], [
      $crawler->filter('input[name="title"]')->attr('value'),
      $crawler->filter('input[name="due"]')->attr('value'),
      $crawler->filter('input[name="tags"]')->attr('value'),
    ]);
    self::assertSame('Every project', $crawler->filter('#project option[selected]')->text());
    $this->browser->request('POST', '/todo/new', ['title' => '  ', 'due' => ''] + $typed + ['_token' => $token]);
    self::assertSelectorTextContains('.flash--error', 'A to-do needs a title. Nothing was saved.');
    $this->browser->request('POST', '/todo/new', ['tags' => implode(',', range(1, 11)), 'due' => ''] + $typed + ['_token' => $token]);
    self::assertSelectorTextContains('.flash--error', 'A to-do has at most 10 tags, and this one was given 11.');
    // A project that is not theirs is one that is not there.
    $this->browser->request('POST', '/todo/new', ['project' => 'other', 'title' => 'Slipped in'] + $fields);
    self::assertResponseStatusCodeSame(404);
    self::assertSame($before, $this->everything());
  }

  /**
   * The Edit form holds the to-do, saves the change, and clears the time.
   */
  public function testPersonEditsTodo(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $words = "Before the 20th.\n\n<b>Soon.</b>";
    $this->cockpit->todos->add($project, 'Renew it', $words, '2026-12-20T17:30:00Z', ['ops', 'certs'], $agent);
    $this->cockpit->todos->add($project, 'To the second', '', '2026-12-20T17:30:45Z', [], $agent);
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/todo/1/edit');
    self::assertResponseIsSuccessful();
    self::assertSame("Before the 20th.\n\n<b>Soon.</b>", $crawler->filter('form#todo-form textarea[name="description"]')->text(NULL, FALSE), 'the box holds the words as they were written');
    self::assertSame(['Renew it', '2026-12-20 17:30', 'ops, certs'], [
      $crawler->filter('input[name="title"]')->attr('value'),
      $crawler->filter('input[name="due"]')->attr('value'),
      $crawler->filter('input[name="tags"]')->attr('value'),
    ]);
    self::assertCount(0, $crawler->filter('#project'), 'its project is not changed here');
    self::assertSame('2026-12-20 17:30:45', $this->browser->request('GET', '/todo/2/edit')->filter('input[name="due"]')->attr('value'));

    // Saved as it stands, it is as it was.
    $crawler = $this->browser->request('GET', '/todo/1/edit');
    $this->browser->submit($crawler->selectButton('Save')->form());
    self::assertResponseRedirects('/todo');
    self::assertSame(['Renew it', "Before the 20th.\n\n<b>Soon.</b>", '2026-12-20 17:30:00', '["ops","certs"]', 'agent'], self::pick($this->row(1), 'title', 'description', 'due_at', 'tags', 'author'));

    $changed = ['title' => 'Renew the certificate', 'due' => '', 'tags' => 'certs'];
    $this->browser->submit($crawler->selectButton('Save')->form($changed));
    self::assertResponseRedirects('/todo');
    $row = $this->row(1);
    self::assertSame(['Renew the certificate', "Before the 20th.\n\n<b>Soon.</b>", NULL, '["certs"]', 'agent'], self::pick($row, 'title', 'description', 'due_at', 'tags', 'author'), 'an emptied box clears the time');
    self::assertEquals(0, $row['by_person'], 'who wrote it stays');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Saved.');

    // A refusal shows the form again, and saves nothing.
    $before = $this->everything();
    $crawler = $this->browser->request('GET', '/todo/1/edit');
    $untitled = ['title' => '', 'description' => 'No title.', 'due' => '3d'];
    $crawler = $this->browser->submit($crawler->selectButton('Save')->form($untitled));
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.flash--error', 'A to-do needs a title. Nothing was saved.');
    self::assertSame('No title.', $crawler->filter('textarea[name="description"]')->text(NULL, FALSE));
    self::assertSame('3d', $crawler->filter('input[name="due"]')->attr('value'));
    $crawler = $this->browser->submit($crawler->selectButton('Save')->form(['title' => 'T', 'due' => '31/12/2026']));
    self::assertSelectorTextContains('.flash--error', '"31/12/2026" is not a time a to-do can be due.');
    self::assertSame($before, $this->everything());
  }

  /**
   * A form without its page's token changes nothing; a stranger signs in.
   */
  public function testFormsNeedTheirTokenAndPagesNeedPerson(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $rae = $this->member('rae', 'Rae');
    $this->cockpit->todos->add($project, 'Open', '', '', [], $agent);
    $this->cockpit->todos->add($project, 'Crossed off', '', '', [], $agent);
    $this->cockpit->todos->done(2, $rae);
    $text = [
      'project' => 'demo',
      'title' => 'Slipped in',
      'description' => 'Words.',
      'due' => '',
      'tags' => '',
      'reason' => 'x',
    ];
    $gets = ['/todo', '/todo?all=1', '/todo/new', '/todo/1/edit', '/todo/1/remove'];
    $posts = ['/todo/new', '/todo/1/edit', '/todo/1/done', '/todo/2/reopen', '/todo/1/remove'];

    $before = $this->everything();
    foreach ($gets as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseRedirects('/login', NULL, $path . ' for a stranger');
    }
    foreach ($posts as $path) {
      $this->browser->request('POST', $path, $text);
      self::assertResponseRedirects('/login', NULL, 'POST ' . $path . ' for a stranger');
    }
    self::assertSame($before, $this->everything());

    $this->browser->loginUser($rae);
    $list = $this->browser->request('GET', '/todo');
    $tokens = [
      'todo' => (string) $this->browser->request('GET', '/todo/1/edit')->filter('#todo-form input[name=_token]')->attr('value'),
      'todo_done' => (string) $list->filter('#todo-1 form input[name=_token]')->attr('value'),
      'todo_reopen' => (string) $list->filter('#todo-2 form input[name=_token]')->attr('value'),
      'remove' => (string) $this->browser->request('GET', '/todo/1/remove')->filter('form#remove input[name=_token]')->attr('value'),
    ];
    self::assertCount(4, array_unique(array_filter($tokens)), 'each form has a token of its own');
    $own = [
      '/todo/new' => 'todo',
      '/todo/1/edit' => 'todo',
      '/todo/1/done' => 'todo_done',
      '/todo/2/reopen' => 'todo_reopen',
      '/todo/1/remove' => 'remove',
    ];
    $forged = bin2hex(random_bytes(8));
    foreach ($own as $path => $form) {
      $with = ['none' => NULL, 'forged' => $forged];
      foreach ($tokens as $other => $token) {
        if ($other !== $form) {
          $with['the ' . $other . ' form\'s'] = $token;
        }
      }
      foreach ($with as $what => $token) {
        $this->browser->request('POST', $path, $token === NULL ? $text : $text + ['_token' => $token]);
        self::assertResponseStatusCodeSame(403, sprintf('%s with %s token', $path, $what));
        self::assertSame($before, $this->everything(), sprintf('%s with %s token changes nothing', $path, $what));
      }
    }

    // One that is not there is a 404, with a token or without.
    foreach (['/todo/99/edit' => 'GET', '/todo/99/remove' => 'GET', '/todo/nothing/edit' => 'GET'] as $path => $method) {
      $this->browser->request($method, $path);
      self::assertResponseStatusCodeSame(404, $path);
    }
    $absent = [
      '/todo/99/edit' => 'todo',
      '/todo/99/done' => 'todo_done',
      '/todo/99/reopen' => 'todo_reopen',
      '/todo/99/remove' => 'remove',
    ];
    foreach ($absent as $path => $form) {
      $this->browser->request('POST', $path, $text + ['_token' => $tokens[$form]]);
      self::assertResponseStatusCodeSame(404, $path);
    }
    // A link is not a way to cross one off.
    foreach (['/todo/1/done', '/todo/2/reopen'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseStatusCodeSame(405, 'GET ' . $path);
    }
    self::assertSame($before, $this->everything());

    // With its own token each does its work: the refusals are the token's.
    $this->browser->request('POST', '/todo/1/edit', $text + ['_token' => $tokens['todo']]);
    self::assertResponseRedirects('/todo');
    self::assertSame('Slipped in', $this->row(1)['title']);
    $this->browser->request('POST', '/todo/1/done', ['_token' => $tokens['todo_done']]);
    self::assertResponseRedirects('/todo');
    self::assertSame('Rae', $this->row(1)['done_by']);
    $elsewhere = ['_token' => $tokens['todo_reopen'], '_back' => 'https://example.test/elsewhere'];
    $this->browser->request('POST', '/todo/2/reopen', $elsewhere);
    self::assertResponseRedirects('/todo', NULL, 'and never goes to another site');
    self::assertNull($this->row(2)['done_at']);
    $this->browser->request('POST', '/todo/1/remove', $text + ['_token' => $tokens['remove']]);
    self::assertResponseRedirects('/todo');
    self::assertNotNull($this->row(1)['removed_at']);
  }

  /**
   * The dashboard shows what is overdue or due within a day, or no panel.
   */
  public function testDashboardShowsWhatIsDueSoon(): void {
    $project = $this->project();
    $other = $this->project('other');
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $todos = $this->cockpit->todos;
    $this->browser->loginUser($rae);

    $todos->add($project, 'Undated', '', '', [], $agent);
    $todos->add($project, 'In two days', '', '2d', [], $agent);
    $todos->add($project, 'Just over a day away', '', '1441m', [], $agent);
    $ticked = self::whole($todos->add($project, 'Overdue, and crossed off', '', '2026-01-01', [], $agent)['id']);
    $todos->done($ticked, $rae);
    $todos->add($other, 'Not theirs', '', '1h', [], $desk);
    $crawler = $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('#panel-todos'), 'with none due soon the panel is not there');
    self::assertGreaterThan(2, $crawler->filter('.dashboard__panel')->count());

    $tomorrow = self::whole($todos->add($project, 'Within the day', '', '1439m', [], $agent)['id']);
    $late = self::whole($todos->add(NULL, 'Late <b>one</b>', '', '2026-01-05T08:00:00Z', [], $desk)['id']);
    $soon = self::whole($todos->add($project, 'In an hour', '', '1h', [], $agent)['id']);
    $crawler = $this->browser->request('GET', '/');
    $panel = $crawler->filter('#panel-todos');
    self::assertCount(1, $panel);
    $links = $panel->filter('.row a');
    self::assertSame(['Late <b>one</b>', 'In an hour', 'Within the day'], $links->each(static fn ($link): string => $link->text()), 'the open ones that are overdue or due within 24 hours, soonest first');
    self::assertSame(['/todo#todo-' . $late, '/todo#todo-' . $soon, '/todo#todo-' . $tomorrow], $links->each(static fn ($link): ?string => $link->attr('href')));
    self::assertSame(['overdue', 'due', 'due'], $panel->filter('.row .badge')->each(static fn ($badge): string => $badge->text()));
    self::assertSame(['badge badge--danger', 'badge badge--warn', 'badge badge--warn'], $panel->filter('.row .badge')->each(static fn ($badge): ?string => $badge->attr('class')));
    self::assertSame('/todo', $panel->filter('.card__actions a')->attr('href'));
    self::assertStringNotContainsString('Not theirs', $panel->text());
    self::assertCount(0, $panel->filter('form'), 'nothing is crossed off from the dashboard');
    self::assertStringContainsString('every project · 2026-01-05 08:00 UTC', $panel->filter('.row')->eq(0)->text());

    // Crossed off, they leave it.
    foreach ([$tomorrow, $late, $soon] as $id) {
      $todos->done($id, $rae);
    }
    self::assertCount(0, $this->browser->request('GET', '/')->filter('#panel-todos'));
  }

  /**
   * Every seat lists, adds and edits; a manager's also crosses off.
   */
  public function testEachSeatHasItsTodoTools(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();

    $ours = [];
    foreach (['manager' => $desk, 'agent' => $agent] as $role => $seat) {
      $listed = self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $seat);
      $tools = array_column((array) self::dig($listed, 'result', 'tools'), NULL, 'name');
      $ours[$role] = array_values(array_filter(array_keys($tools), static fn (int|string $name): bool => str_starts_with((string) $name, 'todo')));
      $reads = static fn (string $name): mixed => self::dig($tools[$name], 'annotations', 'readOnlyHint');
      $needs = static fn (string $name): mixed => self::dig($tools[$name], 'inputSchema', 'required');
      self::assertSame([TRUE, FALSE, FALSE], [$reads('todo_list'), $reads('todo_add'), $reads('todo_edit')]);
      self::assertSame([['title'], ['id'], []], [$needs('todo_add'), $needs('todo_edit'), $needs('todo_list')]);
      self::assertSame(['project', 'tag', 'all', 'due_within'], array_keys((array) self::dig($tools['todo_list'], 'inputSchema', 'properties')));
      self::assertSame(['title', 'description', 'due', 'tags', 'project'], array_keys((array) self::dig($tools['todo_add'], 'inputSchema', 'properties')));
      self::assertSame(['id', 'title', 'description', 'due', 'tags'], array_keys((array) self::dig($tools['todo_edit'], 'inputSchema', 'properties')));
      if ($role === 'manager') {
        foreach (['todo_done', 'todo_reopen'] as $name) {
          self::assertSame([['id'], ['id'], FALSE], [
            array_keys((array) self::dig($tools[$name], 'inputSchema', 'properties')),
            self::dig($tools[$name], 'inputSchema', 'required'),
            self::dig($tools[$name], 'annotations', 'readOnlyHint'),
          ]);
        }
      }
    }
    self::assertSame(['todo_list', 'todo_add', 'todo_edit', 'todo_done', 'todo_reopen'], $ours['manager']);
    self::assertSame(['todo_list', 'todo_add', 'todo_edit'], $ours['agent'], 'an agent\'s seat is not shown the two that cross off');

    self::assertSame(['open' => [], 'done' => [], 'older' => 0], $this->tool($agent, 'todo_list')['data']);

    $first = $this->tool($agent, 'todo_add', [
      'title' => 'Renew the certificate',
      'description' => 'It runs out on the **20th**.',
      'due' => '2026-01-05',
      'tags' => ['ops', 'certs'],
    ]);
    self::assertFalse($first['error'], $first['text']);
    self::assertSame([
      'id',
      'project',
      'title',
      'description',
      'due_at',
      'overdue',
      'tags',
      'author',
      'by_person',
      'created_at',
      'updated_at',
      'done',
      'done_at',
      'done_by',
    ], array_keys($first['data']));
    self::assertSame(
      [1, 'demo', 'Renew the certificate', 'It runs out on the **20th**.', '2026-01-05 09:00:00', TRUE],
      self::pick($first['data'], 'id', 'project', 'title', 'description', 'due_at', 'overdue'),
    );
    self::assertSame(
      [['ops', 'certs'], 'agent', FALSE, FALSE, NULL, NULL],
      self::pick($first['data'], 'tags', 'author', 'by_person', 'done', 'done_at', 'done_by'),
    );
    $wide = $this->tool($desk, 'todo_add', ['title' => 'For all', 'due' => '2h']);
    self::assertSame([2, NULL, 'desk', FALSE, []], self::pick($wide['data'], 'id', 'project', 'author', 'overdue', 'tags'), 'a manager of every project writes one for every project');
    $plain = $this->tool($agent, 'todo_add', ['title' => 'Undated']);
    self::assertSame([3, 'demo', '', NULL], self::pick($plain['data'], 'id', 'project', 'description', 'due_at'));

    $list = $this->tool($agent, 'todo_list')['data'];
    self::assertSame(['open', 'done', 'older'], array_keys($list));
    self::assertSame([[1, TRUE], [2, FALSE], [3, FALSE]], array_map(static fn (mixed $todo): array => self::pick($todo, 'id', 'overdue'), (array) $list['open']));
    self::assertSame(array_keys($first['data']), array_keys((array) self::dig($list, 'open', 0)), 'a list holds every field');
    self::assertSame([1], array_column((array) $this->tool($agent, 'todo_list', ['tag' => 'Certs'])['data']['open'], 'id'));
    self::assertSame([1], array_column((array) $this->tool($agent, 'todo_list', ['due_within' => 0])['data']['open'], 'id'));
    self::assertSame([1, 2], array_column((array) $this->tool($agent, 'todo_list', ['due_within' => 120])['data']['open'], 'id'));
    self::assertSame([1, 2, 3], array_column((array) $this->tool($desk, 'todo_list', ['project' => 'demo'])['data']['open'], 'id'));

    $edited = $this->tool($agent, 'todo_edit', ['id' => 1, 'title' => 'Renew it']);
    self::assertSame(['Renew it', 'It runs out on the **20th**.', '2026-01-05 09:00:00', ['ops', 'certs']], self::pick($edited['data'], 'title', 'description', 'due_at', 'tags'), 'what is left out stays');
    $cleared = $this->tool($agent, 'todo_edit', ['id' => 1, 'due' => '', 'tags' => []]);
    self::assertSame(['Renew it', NULL, FALSE, []], self::pick($cleared['data'], 'title', 'due_at', 'overdue', 'tags'), 'an empty due clears the time');
    $this->tool($agent, 'todo_edit', ['id' => 1, 'due' => '2026-01-05T08:00:00Z']);
    $nulled = $this->tool($agent, 'todo_edit', ['id' => 1, 'due' => NULL]);
    self::assertNull($nulled['data']['due_at'], 'and so does a due given as nothing');

    $done = $this->tool($desk, 'todo_done', ['id' => 1]);
    self::assertFalse($done['error'], $done['text']);
    self::assertSame([TRUE, 'desk'], self::pick($done['data'], 'done', 'done_by'));
    self::assertSame($done['data'], $this->tool($desk, 'todo_done', ['id' => 1])['data'], 'crossed off again, it is as it was');
    $list = $this->tool($agent, 'todo_list')['data'];
    self::assertSame([2, 3], array_column((array) $list['open'], 'id'));
    self::assertSame([[1], 0], [array_column((array) $list['done'], 'id'), $list['older']]);
    $this->cockpit->unit->em->getConnection()->executeStatement("UPDATE todos SET done_at = '2026-01-01 00:00:00' WHERE id = 1");
    $this->cockpit->unit->em->clear();
    $list = $this->tool($agent, 'todo_list')['data'];
    self::assertSame([[], 1], [$list['done'], $list['older']], 'one crossed off long ago is counted, and not listed');
    self::assertSame([1], array_column((array) $this->tool($agent, 'todo_list', ['all' => TRUE])['data']['done'], 'id'));
    $back = $this->tool($desk, 'todo_reopen', ['id' => 1]);
    self::assertSame([FALSE, NULL, NULL], self::pick($back['data'], 'done', 'done_at', 'done_by'));
    self::assertSame([NULL, NULL], self::pick($this->row(1), 'done_at', 'done_by'));
  }

  /**
   * A tool is refused in the rule's own words, and no tool removes one.
   */
  public function testToolsRefuseAsTheRulesDo(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $agent = $this->agent($one, 'agent-one');
    $other = $this->agent($two, 'agent-two');
    $desk = $this->manager();
    $todos = $this->cockpit->todos;
    $id = self::whole($todos->add($one, 'Stands', '', '', [], $agent)['id']);
    $theirs = self::whole($todos->add($two, 'Theirs', '', '', [], $other)['id']);
    $crossed = self::whole($todos->add($one, 'Crossed off', '', '', [], $agent)['id']);
    $todos->done($crossed, $desk);
    $eleven = array_map(static fn (int $n): string => 't' . $n, range(1, 11));

    $asks = [
      'an empty title' => ['todo_edit', ['id' => $id, 'title' => ' ']],
      'a title too long' => ['todo_add', ['title' => str_repeat('t', 201)]],
      'a description too long' => ['todo_edit', ['id' => $id, 'description' => str_repeat('d', Todos::DESCRIPTION + 1)]],
      'too many tags' => ['todo_add', ['title' => 'T', 'tags' => $eleven]],
      'a tag too long' => ['todo_edit', ['id' => $id, 'tags' => [str_repeat('x', 41)]]],
      'a tag with a comma' => ['todo_add', ['title' => 'T', 'tags' => ['a,b']]],
      'a time that cannot be read' => ['todo_add', ['title' => 'T', 'due' => 'tomorrow']],
      'a date that does not exist' => ['todo_edit', ['id' => $id, 'due' => '2026-02-30']],
      'editing another project\'s' => ['todo_edit', ['id' => $theirs, 'title' => 'Slipped in']],
      'editing one that is not there' => ['todo_edit', ['id' => 999, 'title' => 'T']],
      'crossing one off' => ['todo_done', ['id' => $id]],
      'putting one back' => ['todo_reopen', ['id' => $crossed]],
      'adding to another project' => ['todo_add', ['project' => 'two', 'title' => 'T']],
      'listing another project\'s' => ['todo_list', ['project' => 'two']],
    ];
    $rules = [
      'an empty title' => fn () => $todos->edit($id, ' ', NULL, NULL, NULL, $agent),
      'a title too long' => fn () => $todos->add($one, str_repeat('t', 201), '', '', [], $agent),
      'a description too long' => fn () => $todos->edit($id, NULL, str_repeat('d', Todos::DESCRIPTION + 1), NULL, NULL, $agent),
      'too many tags' => fn () => $todos->add($one, 'T', '', '', $eleven, $agent),
      'a tag too long' => fn () => $todos->edit($id, NULL, NULL, NULL, [str_repeat('x', 41)], $agent),
      'a tag with a comma' => fn () => $todos->add($one, 'T', '', '', ['a,b'], $agent),
      'a time that cannot be read' => fn () => $todos->add($one, 'T', '', 'tomorrow', [], $agent),
      'a date that does not exist' => fn () => $todos->edit($id, NULL, NULL, '2026-02-30', NULL, $agent),
      'editing another project\'s' => fn () => $todos->edit($theirs, 'Slipped in', NULL, NULL, NULL, $agent),
      'editing one that is not there' => fn () => $todos->edit(999, 'T', NULL, NULL, NULL, $agent),
      'crossing one off' => fn () => $todos->done($id, $agent),
      'putting one back' => fn () => $todos->reopen($crossed, $agent),
      'adding to another project' => NULL,
      'listing another project\'s' => NULL,
    ];
    $before = $this->everything();
    foreach ($asks as $what => [$tool, $arguments]) {
      $answer = $this->tool($agent, $tool, $arguments);
      self::assertTrue($answer['error'], $what . ' is refused');
      $rule = $rules[$what];
      if ($rule !== NULL) {
        $words = self::refusal($rule)[1];
        self::assertNotSame('', $words, $what . ' is refused by the rule');
        self::assertSame($words, $answer['text'], $what . ' is refused in the rule\'s own words');
        if ($tool !== 'todo_list') {
          self::assertStringContainsString('Nothing was saved.', $answer['text'], $what);
        }
      }
      else {
        self::assertStringContainsString('is not in the project two', $answer['text'], $what);
      }
    }
    self::assertSame(Todos::A_PERSONS, $this->tool($agent, 'todo_done', ['id' => $id])['text']);
    self::assertSame(Todos::A_PERSONS, $this->tool($agent, 'todo_reopen', ['id' => $crossed])['text']);
    self::assertSame('this needs "title".', $this->tool($agent, 'todo_add', ['description' => 'D'])['text']);
    self::assertSame('this needs "id", a whole number.', $this->tool($agent, 'todo_edit', ['title' => 'T'])['text']);
    self::assertSame('tags is a list of strings.', $this->tool($agent, 'todo_add', ['title' => 'T', 'tags' => 'ops'])['text']);
    $missing = $this->tool($desk, 'todo_done', ['id' => 999]);
    self::assertSame([TRUE, 'no to-do 999. Nothing was saved.'], [$missing['error'], $missing['text']]);
    self::assertSame($before, $this->everything(), 'a refused tool changes nothing');

    // A manager's tool that gives no words of its own refuses as it did.
    $moved = $this->tool($agent, 'ticket_move', ['ticket' => 'TICKET-1', 'to' => 'ready']);
    self::assertStringStartsWith('ticket_move is a manager\'s tool, and yours is an agent\'s seat.', $moved['text']);

    self::assertSame([$id], array_column((array) $this->tool($agent, 'todo_list')['data']['open'], 'id'), 'another project\'s is not listed');
    self::assertSame([$id, $theirs], array_column((array) $this->tool($desk, 'todo_list')['data']['open'], 'id'));

    // No tool removes one, in either seat.
    foreach ([$desk, $agent] as $seat) {
      $listed = self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $seat);
      foreach (array_column((array) self::dig($listed, 'result', 'tools'), 'name') as $name) {
        self::assertDoesNotMatchRegularExpression('/todo_(remove|delete|erase|hide)/', self::words($name));
      }
      $called = self::service(Server::class)->handle([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'todo_remove', 'arguments' => ['id' => $id]],
      ], $seat);
      self::assertSame(-32602, self::dig($called, 'error', 'code'), 'there is no such tool');
    }
    self::assertSame($before, $this->everything());
  }

  /**
   * A moment, UTC.
   */
  private static function at(string $moment): \DateTimeImmutable {
    return new \DateTimeImmutable($moment, new \DateTimeZone('UTC'));
  }

  /**
   * A to-do's row, as the database has it.
   *
   * @return array<string, mixed>
   *   Each column.
   */
  private function row(int $id): array {
    $row = $this->cockpit->unit->em->getConnection()->fetchAssociative('SELECT * FROM todos WHERE id = ?', [$id]);
    self::assertIsArray($row, sprintf('to-do %d has a row', $id));
    return $row;
  }

  /**
   * Calls a tool as a seat, and answers what it said.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who calls.
   * @param string $tool
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   *
   * @return array{error: bool, text: string, data: array<array-key, mixed>}
   *   Whether it was refused, its text, and the text decoded.
   */
  private function tool(Seat $seat, string $tool, array $arguments = []): array {
    $answer = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => ['name' => $tool, 'arguments' => $arguments],
    ], $seat);
    $text = self::words(self::dig($answer, 'result', 'content', 0, 'text'));
    $data = json_decode($text, TRUE);
    return [
      'error' => self::dig($answer, 'result', 'isError') === TRUE,
      'text' => $text,
      'data' => is_array($data) ? $data : [],
    ];
  }

  /**
   * What a rule answered: its status and its words.
   *
   * @return array{0: int, 1: string}
   *   The status and the message; [0, ''] when it was not refused.
   */
  private static function refusal(callable $ask): array {
    try {
      $ask();
    }
    catch (CockpitError $refused) {
      return [$refused->status, $refused->getMessage()];
    }
    return [0, ''];
  }

}
