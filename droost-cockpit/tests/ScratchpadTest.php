<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Removals;
use Droost\Cockpit\Domain\Scratchpads;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Http\PageHeaders;
use Droost\Cockpit\Mcp\Server;

/**
 * The scratchpads: the rules, the pages, the editor's files and the tools.
 */
final class ScratchpadTest extends CockpitTestCase {

  /**
   * The pages of a scratchpad whose number is 1.
   */
  private const PAGES = [
    '/scratchpad',
    '/scratchpad/all',
    '/scratchpad/new',
    '/scratchpad/1',
    '/scratchpad/1/edit',
    '/scratchpad/1/remove',
  ];

  /**
   * A scratchpad is a row of its table, at revision 1, by its writer.
   */
  public function testWrittenScratchpadIsRowAtRevisionOne(): void {
    $project = $this->project();
    $agent = $this->agent($project);

    $written = $this->cockpit->scratchpads->write($project, "  Where the\n listing   stands ", ' Built, one check failing. ', " The run of\nTICKET-1 ", "## Built\n\nTwelve to a page.", $agent);
    $wide = $this->cockpit->scratchpads->write(NULL, 'For every project', '', '', '', $this->manager());

    $row = $this->row(self::whole($written['id']));
    $columns = array_keys($row);
    sort($columns);
    self::assertSame([
      'author',
      'body',
      'by_person',
      'created_at',
      'id',
      'project_id',
      'removed_at',
      'removed_by',
      'revision',
      'source',
      'summary',
      'title',
      'updated_at',
      'updated_by',
    ], $columns);
    self::assertSame(
      ['Where the listing stands', 'Built, one check failing.', 'The run of TICKET-1', 'agent', 'agent'],
      self::pick($row, 'title', 'summary', 'source', 'author', 'updated_by'),
    );
    self::assertSame("## Built\n\nTwelve to a page.", $row['body']);
    self::assertEquals([$project, 1, 0, NULL, NULL], self::pick($row, 'project_id', 'revision', 'by_person', 'removed_at', 'removed_by'));
    self::assertSame($row['created_at'], $row['updated_at']);
    self::assertSame(['demo', 1, 'agent', FALSE], self::pick($written, 'project', 'revision', 'author', 'by_person'));
    self::assertNull($this->row(self::whole($wide['id']))['project_id'], 'one of no project is for every project');
    self::assertSame([NULL, 'desk', ''], self::pick($wide, 'project', 'author', 'body'));
  }

  /**
   * What is empty, too long or not UTF-8 is refused, and nothing is kept.
   */
  public function testEmptyTooLongOrNotUtf8IsRefused(): void {
    $project = $this->project();
    $other = $this->project('other');
    $agent = $this->agent($project);
    $pads = $this->cockpit->scratchpads;
    $notUtf8 = "caf\xE9";
    // Characters are counted, and not bytes: each of these is two bytes.
    $most = static fn (int $characters): string => str_repeat('é', $characters);

    $kept = $pads->write($project, $most(Scratchpads::TITLE), $most(Scratchpads::SUMMARY), $most(Scratchpads::SOURCE), $most(Scratchpads::BODY), $agent);
    $id = self::whole($kept['id']);
    self::assertSame(Scratchpads::BODY, mb_strlen(self::words($this->row($id)['body'])), 'what is exactly as long as it may be is kept whole');
    // A form sends a line's end as two characters, and it counts as one.
    $lines = str_repeat("é\r\n", intdiv(Scratchpads::BODY, 2));
    self::assertSame(Scratchpads::BODY, mb_strlen(self::words($pads->rewrite($id, 1, NULL, NULL, NULL, $lines, $agent)['body'])));

    $refused = [
      'an empty title' => [['', '', '', 'B'], 'a scratchpad needs a title. Nothing was saved.'],
      'a title of spaces' => [[" \n ", '', '', 'B'], 'a scratchpad needs a title. Nothing was saved.'],
      'a long title' => [
        [$most(Scratchpads::TITLE + 1), '', '', 'B'],
        'the title is 121 characters, and a scratchpad\'s title is at most 120. Nothing was saved.',
      ],
      'a long summary' => [
        ['T', $most(Scratchpads::SUMMARY + 1), '', 'B'],
        'the summary is 401 characters, and a scratchpad\'s summary is at most 400. Nothing was saved.',
      ],
      'a long source' => [
        ['T', '', $most(Scratchpads::SOURCE + 1), 'B'],
        'the source is 256 characters, and a scratchpad\'s source is at most 255. Nothing was saved.',
      ],
      'a long body' => [
        ['T', '', '', $most(Scratchpads::BODY + 1)],
        'the body is 500,001 characters, and a scratchpad\'s body is at most 500,000. Nothing was saved.',
      ],
      'a title that is not UTF-8' => [[$notUtf8, '', '', 'B'], 'the title is not valid UTF-8. Nothing was saved.'],
      'a summary that is not UTF-8' => [['T', $notUtf8, '', 'B'], 'the summary is not valid UTF-8. Nothing was saved.'],
      'a source that is not UTF-8' => [['T', '', $notUtf8, 'B'], 'the source is not valid UTF-8. Nothing was saved.'],
      'a body that is not UTF-8' => [['T', '', '', $notUtf8], 'the body is not valid UTF-8. Nothing was saved.'],
    ];
    $before = $this->everything();
    foreach ($refused as $what => [[$title, $summary, $source, $body], $words]) {
      self::assertSame([400, $words], self::refusal(fn () => $pads->write($project, $title, $summary, $source, $body, $agent)), 'writing ' . $what);
      self::assertSame([400, $words], self::refusal(fn () => $pads->rewrite($id, 2, $title, $summary, $source, $body, $agent)), 'rewriting to ' . $what);
    }
    self::assertSame([404, 'no such project.'], self::refusal(fn () => $pads->write(999, 'T', '', '', 'B', $agent)));
    self::assertSame([404, 'no such project.'], self::refusal(fn () => $pads->write($other, 'T', '', '', 'B', $agent)), 'a project the writer may not use');
    self::assertSame($before, $this->everything(), 'a refusal keeps nothing');
    self::assertSame(1, $this->rows('scratchpads'));
  }

  /**
   * The newest written is the current one, whatever was rewritten since.
   */
  public function testNewestWrittenIsCurrent(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $pads = $this->cockpit->scratchpads;
    $none = [$pads->current($agent), $pads->latest($agent)];

    $first = self::whole($pads->write($project, 'First', '', '', 'One.', $agent)['id']);
    $second = self::whole($pads->write(NULL, 'Second', '', '', 'Two.', $agent)['id']);
    $third = self::whole($pads->write($project, 'Third', '', '', 'Three.', $agent)['id']);
    $pads->rewrite($first, 1, NULL, NULL, NULL, 'One, again.', $agent);

    self::assertSame([NULL, []], $none, 'before any is written there is none, and no current one');
    $latest = $pads->latest($agent);
    self::assertSame([$third, $second, $first], array_column($latest, 'id'));
    self::assertSame(['Third', 'Second', 'First'], array_column($latest, 'title'));
    self::assertArrayNotHasKey('body', $latest[0], 'a list holds no text');
    self::assertSame($third, $pads->current($agent)?->id, 'rewriting an older one does not make it the current one');
    self::assertSame([$third], array_column($pads->latest($agent, NULL, 1), 'id'));
  }

  /**
   * A rewrite changes the text, counts, and says who; the rest stays.
   */
  public function testRewriteChangesTextAndCountsRevision(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $rae = $this->member('rae', 'Rae');
    $pads = $this->cockpit->scratchpads;
    $id = self::whole($pads->write($project, 'Stands', 'Built.', 'Attempt 2', 'One.', $agent)['id']);
    $this->cockpit->unit->em->getConnection()->executeStatement("UPDATE scratchpads SET created_at = '2026-01-02 03:04:05', updated_at = '2026-01-02 03:04:05'");
    $this->cockpit->unit->em->clear();

    $rewritten = $pads->rewrite($id, 1, NULL, NULL, NULL, "One.\r\nTwo.", $rae);
    $row = $this->row($id);
    self::assertSame(['Stands', 'Built.', 'Attempt 2', "One.\nTwo.", 'agent', 'Rae'], self::pick($row, 'title', 'summary', 'source', 'body', 'author', 'updated_by'));
    self::assertEquals([2, 1], self::pick($row, 'revision', 'by_person'));
    self::assertSame('2026-01-02 03:04:05', $row['created_at'], 'when it was first written stays');
    self::assertGreaterThan('2026-12-01', $row['updated_at']);
    self::assertSame([2, 'agent', 'Rae', TRUE, "One.\nTwo."], self::pick($rewritten, 'revision', 'author', 'updated_by', 'by_person', 'body'));

    $pads->rewrite($id, 2, 'Stands now', '', 'Attempt 3', 'Three.', $this->cockpit->seats->byName('agent') ?? $agent);
    self::assertSame(['Stands now', '', 'Attempt 3', 'Three.', 'agent', 'agent'], self::pick($this->row($id), 'title', 'summary', 'source', 'body', 'author', 'updated_by'));
    self::assertEquals([3, 0], self::pick($this->row($id), 'revision', 'by_person'));
  }

  /**
   * A rewrite of what was rewritten since it was read changes nothing.
   */
  public function testRewriteOfWhatChangedSinceReadIsRefusedAndRowIsAsItWas(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $rae = $this->member('rae', 'Rae');
    $pads = $this->cockpit->scratchpads;
    $id = self::whole($pads->write($project, 'Stands', 'Built.', 'Attempt 2', 'One.', $agent)['id']);
    // Both read revision 1. The person saves first.
    $read = self::whole($pads->get($id, $agent)['revision']);
    $pads->rewrite($id, $read, 'Rae\'s title', NULL, NULL, 'Rae\'s words.', $rae);

    $row = $this->row($id);
    $before = $this->everything();
    $words = sprintf('scratchpad %d was rewritten since you read it: it is at revision 2, last written by Rae, and you read revision 1. Nothing was saved. Read it again and make your change to what it says now.', $id);
    self::assertSame([409, $words], self::refusal(fn () => $pads->rewrite($id, $read, 'The agent\'s title', 'S', 'S', 'The agent\'s words.', $agent)));
    self::assertSame([409, 2], [
      self::refusal(fn () => $pads->rewrite($id, 3, NULL, NULL, NULL, 'From a revision it never had.', $agent))[0],
      $pads->get($id, $agent)['revision'],
    ]);
    self::assertSame($row, $this->row($id), 'the row is as it was');
    self::assertSame($before, $this->everything());
    self::assertSame(['Rae\'s title', 'Rae\'s words.'], self::pick($pads->get($id, $agent), 'title', 'body'), 'and so is the scratchpad in memory');

    // Read again, it is rewritten.
    self::assertSame(3, $pads->rewrite($id, 2, NULL, NULL, NULL, 'The agent\'s words, after Rae\'s.', $agent)['revision']);
  }

  /**
   * A scratchpad is its project's and no other's; one of none is all's.
   */
  public function testScratchpadIsReachedByItsProjectAndNoOther(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $inOne = $this->agent($one, 'agent-one');
    $inTwo = $this->agent($two, 'agent-two');
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae', 'one');
    $admin = $this->person('chad', 'Chad', TRUE);
    $nobody = $this->person('ann', 'Ann');
    $pads = $this->cockpit->scratchpads;
    $ofOne = self::whole($pads->write($one, 'Of one', '', '', 'Gin.', $inOne)['id']);
    $ofTwo = self::whole($pads->write($two, 'Of two', '', '', 'Claro.', $inTwo)['id']);
    $ofAll = self::whole($pads->write(NULL, 'Of all', '', '', 'Both.', $desk)['id']);

    $titles = static fn (array $latest): array => array_column($latest, 'title');
    self::assertSame(['Of all', 'Of one'], $titles($pads->latest($inOne)));
    self::assertSame(['Of all', 'Of one'], $titles($pads->latest($rae)));
    self::assertSame(['Of all', 'Of two'], $titles($pads->latest($inTwo)));
    self::assertSame(['Of all', 'Of two', 'Of one'], $titles($pads->latest($desk)));
    self::assertSame(['Of all', 'Of two', 'Of one'], $titles($pads->latest($admin)));
    self::assertSame(['Of all', 'Of two'], $titles($pads->latest($admin, $two)));
    self::assertSame(['Of all'], $titles($pads->latest($nobody)), 'someone in no project reaches those of every project');
    self::assertSame([404, 'no such project.'], self::refusal(fn () => $pads->latest($rae, $two)));
    self::assertSame('Both.', $pads->get($ofAll, $inOne)['body']);
    self::assertSame('Claro.', $pads->get($ofTwo, $desk)['body']);

    // Another project's reads as one that is not there does.
    $before = $this->everything();
    self::assertSame([404, 'no scratchpad 999.'], self::refusal(fn () => $pads->get(999, $rae)));
    $missing = [404, sprintf('no scratchpad %d.', $ofTwo)];
    foreach (['an agent' => $inOne, 'a person' => $rae, 'someone in no project' => $nobody] as $who => $by) {
      self::assertSame($missing, self::refusal(fn () => $pads->get($ofTwo, $by)), $who . ' reading');
      self::assertSame($missing, self::refusal(fn () => $pads->rewrite($ofTwo, 1, NULL, NULL, NULL, 'Slipped in.', $by)), $who . ' rewriting');
    }
    self::assertSame($missing, self::refusal(fn () => $pads->remove($ofTwo, $rae)));
    self::assertSame($before, $this->everything());

    // A removed project's are there for nobody, an admin included.
    $this->cockpit->projects->remove('two', $admin, 'Closed.');
    self::assertSame($missing, self::refusal(fn () => $pads->get($ofTwo, $admin)));
    self::assertSame(['Of all', 'Of one'], $titles($pads->latest($admin)));
    self::assertSame($ofAll, $pads->current($admin)?->id);
    self::assertSame('Gin.', $pads->get($ofOne, $admin)['body']);
  }

  /**
   * A person removes one: it is hidden and kept; a seat is refused.
   */
  public function testPersonRemovesScratchpadAndSeatIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $pads = $this->cockpit->scratchpads;
    $older = self::whole($pads->write($project, 'Older', '', '', 'One.', $agent)['id']);
    $id = self::whole($pads->write($project, 'Stands', 'Built.', '', 'Two.', $agent)['id']);

    $before = $this->everything();
    foreach ([$agent, $desk] as $seat) {
      self::assertSame([403, Removals::A_PERSONS], self::refusal(fn () => $pads->remove($id, $seat)), $seat->role . ' removing');
    }
    self::assertSame($before, $this->everything());
    self::assertSame(0, $this->rows('removals'));

    $pads->remove($id, $rae, 'Written twice.');
    self::assertSame([$older], array_column($pads->latest($agent), 'id'));
    self::assertSame($older, $pads->current($rae)?->id, 'the one before it is the current one');
    $missing = [404, sprintf('no scratchpad %d.', $id)];
    self::assertSame($missing, self::refusal(fn () => $pads->get($id, $rae)));
    self::assertSame($missing, self::refusal(fn () => $pads->rewrite($id, 1, NULL, NULL, NULL, 'After.', $agent)));
    self::assertSame($missing, self::refusal(fn () => $pads->remove($id, $rae)), 'it is removed once');
    $row = $this->row($id);
    self::assertSame(['Stands', 'Two.', 'Rae'], self::pick($row, 'title', 'body', 'removed_by'), 'the row is kept');
    self::assertNotNull($row['removed_at']);
    $line = $this->cockpit->unit->em->getConnection()->fetchAssociative('SELECT kind, name, title, project_slug, actor, reason, note FROM removals');
    self::assertSame(['scratchpad', (string) $id, 'Stands', 'demo', 'Rae', 'Written twice.', 'at revision 1'], array_values((array) $line));

    $gone = $this->tool($agent, 'scratchpad_get', ['id' => $id]);
    self::assertSame([TRUE, $missing[1]], [$gone['error'], $gone['text']]);
    self::assertSame([$older], array_column((array) $this->tool($agent, 'scratchpad_list')['data']['scratchpads'], 'id'));
    $this->browser->loginUser($rae);
    foreach (['', '/edit', '/remove'] as $page) {
      $this->browser->request('GET', '/scratchpad/' . $id . $page);
      self::assertResponseStatusCodeSame(404);
    }
    $crawler = $this->browser->request('GET', '/scratchpad/all');
    self::assertSame(['Older'], $crawler->filter('#scratchpads tbody td:first-child a')->each(static fn ($link): string => $link->text()));
    $crawler = $this->browser->request('GET', '/activity?log=removed');
    self::assertStringContainsString(sprintf('removed the scratchpad %d Stands', $id), $crawler->filter('#removed .timeline__item')->text());
    self::assertStringContainsString('Written twice.', $crawler->filter('#removed .timeline__item')->text());
  }

  /**
   * Scratchpad is in the cockpit's bar, and marked on each of its pages.
   */
  public function testScratchpadIsInTheBarAndMarkedOnItsPages(): void {
    $project = $this->project();
    $this->cockpit->scratchpads->write($project, 'Stands', '', '', 'One.', $this->agent($project));
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/');
    $links = $crawler->filter('.masthead > .topbar .nav__label')->each(static fn ($label): string => $label->text());
    self::assertSame(['Dashboard', 'Questions', 'Agents', 'Activity', 'Scratchpad'], array_slice($links, 0, 5));
    self::assertSame('/scratchpad', $crawler->filter('.topbar .nav__link')->eq(4)->attr('href'));
    self::assertSame(['Dashboard'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())));
    foreach (self::PAGES as $path) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      self::assertSame(['Scratchpad'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())), $path);
    }
  }

  /**
   * The current one, the list and one are shown; one not there is a 404.
   */
  public function testPagesShowCurrentListAndOne(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/scratchpad');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.empty', 'No scratchpad yet.');
    self::assertCount(1, $crawler->filter('.page-actions a[href="/scratchpad/new"]'));
    self::assertCount(0, $crawler->filter('.page-actions a[href$="/edit"]'));
    self::assertSelectorTextContains('.empty', 'No scratchpad yet.');
    $this->browser->request('GET', '/scratchpad/all');
    self::assertSelectorTextContains('#scratchpads .empty', 'No scratchpad yet.');

    $this->cockpit->scratchpads->write($project, 'The first', 'Older.', '', 'One.', $agent);
    $this->cockpit->scratchpads->write(NULL, 'Where it <b>stands</b>', "Built.\nOne check fails.", 'The run of TICKET-1', "## Built\n\nTwelve to a **page**.\n\n<img src=x onerror=alert(1)> <script>alert(2)</script> [a link](javascript:alert(3))", $agent);

    $crawler = $this->browser->request('GET', '/scratchpad');
    self::assertResponseIsSuccessful();
    $html = (string) $this->browser->getResponse()->getContent();
    self::assertSelectorTextContains('h1', 'Where it <b>stands</b>');
    self::assertSelectorTextContains('.page-subtitle', 'current');
    self::assertSelectorTextContains('.page-subtitle', 'by agent');
    self::assertSelectorTextContains('.page-subtitle', 'about every project');
    self::assertSelectorTextContains('.scratchpad__summary', 'One check fails.');
    self::assertSelectorTextContains('.scratchpad__source', 'Source: The run of TICKET-1');
    self::assertSame('Built', $crawler->filter('.scratchpad__body h2')->text());
    self::assertSame('page', $crawler->filter('.scratchpad__body strong')->text(), 'the body is Markdown');
    foreach (['<img src=x', '<script>alert', 'href="javascript:', '<b>stands'] as $markup) {
      self::assertStringNotContainsString($markup, $html, 'what was written as markup is not markup: ' . $markup);
    }
    self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html, 'it is shown as the text it is');
    foreach (['/scratchpad/all', '/scratchpad/new', '/scratchpad/2/edit', '/scratchpad/2/remove'] as $link) {
      self::assertCount(1, $crawler->filter(sprintf('.page-actions a[href="%s"]', $link)), $link);
    }

    $crawler = $this->browser->request('GET', '/scratchpad/all');
    self::assertSame(['Where it <b>stands</b>', 'The first'], $crawler->filter('#scratchpads tbody td:first-child a')->each(static fn ($link): string => $link->text()));
    self::assertSame(['/scratchpad/2', '/scratchpad/1'], $crawler->filter('#scratchpads tbody td:first-child a')->each(static fn ($link): ?string => $link->attr('href')));
    self::assertCount(1, $crawler->filter('#scratchpads tbody tr')->eq(0)->filter('.badge'), 'the first is marked the current one');
    self::assertCount(0, $crawler->filter('#scratchpads tbody tr')->eq(1)->filter('.badge'));

    $crawler = $this->browser->request('GET', '/scratchpad/1');
    self::assertSelectorTextContains('h1', 'The first');
    self::assertSelectorTextContains('.scratchpad__body', 'One.');
    self::assertSelectorTextContains('.page-subtitle', 'about demo');
    self::assertSelectorTextNotContains('.page-subtitle', 'current');
    self::assertCount(1, $crawler->filter('.flash--notice a[href="/scratchpad"]'), 'an older one points to the current one');
    $this->browser->request('GET', '/scratchpad/2');
    self::assertSelectorTextContains('.page-subtitle', 'current');

    foreach (['/scratchpad/99', '/scratchpad/99/edit', '/scratchpad/99/remove', '/scratchpad/nothing'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseStatusCodeSame(404, $path);
    }
  }

  /**
   * The New form saves a scratchpad as the person, or says why it did not.
   */
  public function testPersonWritesNewScratchpad(): void {
    $project = $this->project();
    $this->project('other');
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/scratchpad/new');
    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('form#scratchpad-form textarea[name="body"]'), 'the form is a plain box of text');
    self::assertSame(['demo', 'Every project'], $crawler->filter('#project option')->each(static fn ($option): string => $option->text()), 'their projects, and every project');
    $token = (string) $crawler->filter('#scratchpad-form input[name=_token]')->attr('value');

    // The form as a browser with no script sends it: line ends and all.
    $text = "## Plan\r\n\r\n- One\r\n- Two";
    $this->browser->submitForm('Write it', [
      'project' => 'demo',
      'title' => 'A plan to read',
      'summary' => 'Two steps.',
      'source' => 'Thought up today',
      'body' => $text,
    ]);
    self::assertResponseRedirects('/scratchpad/1');
    $row = $this->row(1);
    self::assertSame(['A plan to read', 'Two steps.', 'Thought up today', "## Plan\n\n- One\n- Two", 'Rae', 'Rae'], self::pick($row, 'title', 'summary', 'source', 'body', 'author', 'updated_by'));
    self::assertEquals([$project, 1, 1], self::pick($row, 'project_id', 'by_person', 'revision'));
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'It is the current scratchpad.');
    self::assertSelectorTextContains('.scratchpad__body li', 'One');

    $fields = ['_token' => $token, 'title' => 'For all', 'summary' => '', 'source' => '', 'body' => 'Words.'];
    $this->browser->request('POST', '/scratchpad/new', $fields + ['project' => '']);
    self::assertResponseRedirects('/scratchpad/2');
    self::assertNull($this->row(2)['project_id'], 'every project');

    // A refusal shows the form again as it was typed, and saves nothing.
    $before = $this->everything();
    $typed = [
      'project' => '',
      'title' => '  ',
      'summary' => 'Kept on the form.',
      'source' => 'So is this',
      'body' => "Typed,\nand not lost.",
    ];
    $crawler = $this->browser->request('POST', '/scratchpad/new', $typed + ['_token' => $token]);
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.flash--error', 'A scratchpad needs a title. Nothing was saved.');
    self::assertSame("Typed,\nand not lost.", $crawler->filter('textarea[name="body"]')->text(NULL, FALSE));
    self::assertSame('Kept on the form.', $crawler->filter('textarea[name="summary"]')->text());
    self::assertSame('So is this', $crawler->filter('input[name="source"]')->attr('value'));
    self::assertSame('Every project', $crawler->filter('#project option[selected]')->text());
    $long = ['title' => str_repeat('t', 121)] + $typed;
    $this->browser->request('POST', '/scratchpad/new', $long + ['_token' => $token]);
    self::assertSelectorTextContains('.flash--error', 'The title is 121 characters');
    // A project that is not theirs is one that is not there.
    $this->browser->request('POST', '/scratchpad/new', ['project' => 'other', 'title' => 'Slipped in'] + $fields);
    self::assertResponseStatusCodeSame(404);
    self::assertSame($before, $this->everything());
  }

  /**
   * The Edit form rewrites, and one opened before a rewrite saves nothing.
   */
  public function testPersonEditsAndFormOpenedBeforeRewriteIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->cockpit->scratchpads->write($project, 'Stands', 'Built.', 'Attempt 2', "One.\n\n<b>Two.</b>", $agent);
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/scratchpad/1/edit');
    self::assertResponseIsSuccessful();
    self::assertSame("One.\n\n<b>Two.</b>", $crawler->filter('form#scratchpad-form textarea[name="body"]')->text(NULL, FALSE), 'the box holds the text as it was written');
    self::assertSame('1', $crawler->filter('#scratchpad-form input[name=revision]')->attr('value'));
    self::assertCount(0, $crawler->filter('#project'), 'its project is not changed here');
    $form = $crawler->selectButton('Save')->form(['title' => 'Stands, says Rae', 'body' => 'Rae\'s words.']);

    // The agent rewrites it while the form is open.
    $this->cockpit->scratchpads->rewrite(1, 1, NULL, NULL, NULL, 'The agent\'s words.', $this->cockpit->seats->byName('agent') ?? $agent);
    $before = $this->everything();
    $crawler = $this->browser->submit($form);
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.flash--error', 'Scratchpad 1 was rewritten since you read it: it is at revision 2, last written by agent, and you read revision 1. Nothing was saved.');
    self::assertSame($before, $this->everything(), 'nothing was saved');
    self::assertSame('Rae\'s words.', $crawler->filter('textarea[name="body"]')->text(NULL, FALSE), 'what was typed is still on the form');
    self::assertSame('Stands, says Rae', $crawler->filter('input[name="title"]')->attr('value'));
    self::assertSame('1', $crawler->filter('input[name=revision]')->attr('value'), 'the form stays at the revision it was opened at');
    self::assertSelectorTextContains('.flash--notice', 'now at revision 2');
    // Sent again as it stands, it is refused again.
    $this->browser->submit($crawler->selectButton('Save')->form());
    self::assertResponseIsSuccessful();
    self::assertSame($before, $this->everything());

    // Opened again, it saves.
    $crawler = $this->browser->request('GET', '/scratchpad/1/edit');
    self::assertSame('The agent\'s words.', $crawler->filter('textarea[name="body"]')->text(NULL, FALSE));
    $form = $crawler->selectButton('Save')->form(['title' => 'Stands, says Rae', 'body' => "Both.\r\nTogether."]);
    $this->browser->submit($form);
    self::assertResponseRedirects('/scratchpad/1');
    $row = $this->row(1);
    self::assertSame(['Stands, says Rae', 'Built.', 'Attempt 2', "Both.\nTogether.", 'agent', 'Rae'], self::pick($row, 'title', 'summary', 'source', 'body', 'author', 'updated_by'));
    self::assertEquals([3, 1], self::pick($row, 'revision', 'by_person'));
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.page-subtitle', 'rewritten by Rae');
    self::assertSelectorTextContains('.page-subtitle', 'revision 3');

    // A refusal of the text shows the form again, and saves nothing.
    $before = $this->everything();
    $crawler = $this->browser->request('GET', '/scratchpad/1/edit');
    $crawler = $this->browser->submit($crawler->selectButton('Save')->form(['title' => '', 'body' => 'No title.']));
    self::assertSelectorTextContains('.flash--error', 'A scratchpad needs a title.');
    self::assertSame('No title.', $crawler->filter('textarea[name="body"]')->text(NULL, FALSE));
    self::assertSame($before, $this->everything());
  }

  /**
   * A form without its page's token changes nothing; a stranger signs in.
   */
  public function testFormsNeedTheirTokenAndPagesNeedPerson(): void {
    $project = $this->project();
    $this->cockpit->scratchpads->write($project, 'Stands', '', '', 'One.', $this->agent($project));
    $rae = $this->member('rae', 'Rae');
    $text = [
      'project' => 'demo',
      'revision' => '1',
      'title' => 'Slipped in',
      'summary' => '',
      'source' => '',
      'body' => 'Words.',
      'reason' => 'x',
    ];

    $before = $this->everything();
    foreach (self::PAGES as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseRedirects('/login', NULL, $path . ' for a stranger');
    }
    foreach (['/scratchpad/new', '/scratchpad/1/edit', '/scratchpad/1/remove'] as $path) {
      $this->browser->request('POST', $path, $text);
      self::assertResponseRedirects('/login', NULL, 'POST ' . $path . ' for a stranger');
    }
    self::assertSame($before, $this->everything());

    $this->browser->loginUser($rae);
    $tokens = [
      'scratchpad' => (string) $this->browser->request('GET', '/scratchpad/1/edit')->filter('#scratchpad-form input[name=_token]')->attr('value'),
      'remove' => (string) $this->browser->request('GET', '/scratchpad/1/remove')->filter('form#remove input[name=_token]')->attr('value'),
    ];
    self::assertNotSame('', $tokens['scratchpad']);
    self::assertNotSame($tokens['scratchpad'], $tokens['remove']);
    $forged = bin2hex(random_bytes(8));
    $refused = [
      '/scratchpad/new' => ['none' => NULL, 'forged' => $forged, 'the remove form\'s' => $tokens['remove']],
      '/scratchpad/1/edit' => ['none' => NULL, 'forged' => $forged, 'the remove form\'s' => $tokens['remove']],
      '/scratchpad/1/remove' => ['none' => NULL, 'forged' => $forged, 'the edit form\'s' => $tokens['scratchpad']],
    ];
    foreach ($refused as $path => $with) {
      foreach ($with as $what => $token) {
        $this->browser->request('POST', $path, $token === NULL ? $text : $text + ['_token' => $token]);
        self::assertResponseStatusCodeSame(403, sprintf('%s with %s token', $path, $what));
        self::assertSame($before, $this->everything(), sprintf('%s with %s token changes nothing', $path, $what));
      }
    }

    // With its own token each does its work: the refusals are the token's.
    $this->browser->request('POST', '/scratchpad/1/edit', $text + ['_token' => $tokens['scratchpad']]);
    self::assertResponseRedirects('/scratchpad/1');
    self::assertSame('Slipped in', $this->row(1)['title']);
    $this->browser->request('POST', '/scratchpad/1/remove', $text + ['_token' => $tokens['remove']]);
    self::assertResponseRedirects('/scratchpad/all');
    self::assertNotNull($this->row(1)['removed_at']);
  }

  /**
   * The editor is the cockpit's own files, and the page names no other site.
   */
  public function testEditorIsServedByTheCockpitAndPageNamesNoOtherSite(): void {
    $project = $this->project();
    $this->cockpit->scratchpads->write($project, 'Stands', '', '', 'See https://example.test/news for the listing.', $this->agent($project));
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $public = $kernel->getProjectDir() . '/public';
    $own = static fn (?string $address): string => (string) preg_replace('/\?v=[0-9.]+$/', '', (string) $address);

    foreach (['/scratchpad/new', '/scratchpad/1/edit'] as $path) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      $response = $this->browser->getResponse();
      $html = (string) $response->getContent();

      $scripts = $crawler->filter('script[src]')->each(static fn ($script): string => $own($script->attr('src')));
      self::assertSame(['/cockpit.js', '/toastui-editor/toastui-editor-all.min.js', '/scratchpad-editor.js'], $scripts, $path);
      $styles = $crawler->filter('link[rel=stylesheet]')->each(static fn ($style): string => $own($style->attr('href')));
      self::assertSame(['/cockpit.css', '/toastui-editor/toastui-editor.css', '/toastui-editor/toastui-editor-dark.css'], $styles, $path);
      foreach (array_merge($scripts, $styles) as $file) {
        self::assertFileExists($public . $file, $file . ' is served by the cockpit');
      }
      // The editor's scripts wait for the page, so the box is there first.
      self::assertCount(3, $crawler->filter('script[src][defer]'));
      self::assertCount(1, $crawler->filter('textarea[name="body"][data-scratchpad-editor]'), 'the box the editor takes the place of');

      // Nothing the page loads, links to or posts to is on another site.
      foreach (['src', 'href', 'action', 'srcset', 'data', 'poster', 'formaction'] as $attribute) {
        foreach ($crawler->filter('[' . $attribute . ']')->each(static fn ($node): string => (string) $node->attr($attribute)) as $address) {
          self::assertDoesNotMatchRegularExpression('#^\s*([a-z][a-z0-9+.-]*:)?//#i', $address, sprintf('%s names another site in %s', $path, $attribute));
        }
      }
      self::assertStringNotContainsString('google-analytics', $html);
      self::assertStringNotContainsString('uicdn', $html);

      // The policy is the one every page is sent: nothing was loosened.
      self::assertSame(PageHeaders::policy(), $response->headers->get('Content-Security-Policy'), $path);
      preg_match_all('#<script(?![^>]*\ssrc=)[^>]*>(.*?)</script>#s', $html, $inline);
      self::assertSame([PageHeaders::INLINE['theme'], PageHeaders::INLINE['links']], $inline[1], 'no inline script but the theme\'s and the links\'');
      self::assertDoesNotMatchRegularExpression('/\son[a-z]+=/', $html, 'no handler written into the page');
    }
    self::assertStringContainsString("script-src 'self' 'sha256-", PageHeaders::policy());
    self::assertStringNotContainsString("'unsafe-eval'", PageHeaders::policy());
    self::assertStringNotContainsString('http', PageHeaders::policy(), 'the policy names no other site');

    // The script that starts the editor reports nothing to its maker.
    $start = (string) file_get_contents($public . '/scratchpad-editor.js');
    self::assertStringContainsString('usageStatistics: false', $start);
    self::assertSame(1, preg_match_all('/new window\.toastui\.Editor\(/', $start), 'the editor is started in one place');
    self::assertDoesNotMatchRegularExpression('#https?://#', $start, 'and names no other site');
    self::assertStringContainsString('MIT', (string) file_get_contents($public . '/toastui-editor/LICENSE.md'));
    self::assertStringContainsString('@license MIT', (string) file_get_contents($public . '/toastui-editor/toastui-editor-all.min.js', FALSE, NULL, 0, 400));

    // No other page loads it.
    foreach (['/', '/scratchpad', '/scratchpad/all', '/scratchpad/1', '/scratchpad/1/remove', '/p/demo/knowledge/new'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      self::assertStringNotContainsString('toastui', (string) $this->browser->getResponse()->getContent(), $path);
      self::assertStringNotContainsString('scratchpad-editor.js', (string) $this->browser->getResponse()->getContent(), $path);
    }
  }

  /**
   * Every seat has the four tools: list, read, write, rewrite.
   */
  public function testEachSeatListsReadsWritesAndRewrites(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();

    foreach ([$desk, $agent] as $seat) {
      $listed = self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $seat);
      $tools = array_column((array) self::dig($listed, 'result', 'tools'), NULL, 'name');
      $ours = array_values(array_filter(array_keys($tools), static fn (int|string $name): bool => str_starts_with((string) $name, 'scratchpad')));
      self::assertSame(['scratchpad_list', 'scratchpad_get', 'scratchpad_write', 'scratchpad_rewrite'], $ours, $seat->role);
      self::assertSame([TRUE, TRUE, FALSE, FALSE], array_map(static fn (string $name): mixed => self::dig($tools[$name], 'annotations', 'readOnlyHint'), $ours));
      self::assertSame(['id', 'revision', 'body'], self::dig($tools['scratchpad_rewrite'], 'inputSchema', 'required'));
      self::assertSame(['title', 'body'], self::dig($tools['scratchpad_write'], 'inputSchema', 'required'));
    }

    $none = $this->tool($agent, 'scratchpad_get');
    self::assertSame([TRUE, 'there is no scratchpad yet: scratchpad_write writes one.'], [$none['error'], $none['text']]);
    self::assertSame(['current' => NULL, 'scratchpads' => []], $this->tool($agent, 'scratchpad_list')['data']);

    $first = $this->tool($agent, 'scratchpad_write', [
      'title' => 'Where it stands',
      'body' => "## Built\n\nTwelve to a page.",
      'summary' => 'Built.',
      'source' => 'Attempt 2',
    ]);
    self::assertFalse($first['error'], $first['text']);
    self::assertSame([1, 'demo', 1, 'agent', FALSE], self::pick($first['data'], 'id', 'project', 'revision', 'author', 'by_person'));
    $wide = $this->tool($desk, 'scratchpad_write', ['title' => 'For all', 'body' => 'Both.']);
    self::assertSame([2, NULL, 'desk'], self::pick($wide['data'], 'id', 'project', 'author'), 'a manager of every project writes one for every project');

    $list = $this->tool($agent, 'scratchpad_list')['data'];
    self::assertSame(2, $list['current']);
    self::assertSame([[2, 'For all', NULL, 1], [1, 'Where it stands', 'demo', 1]], array_map(static fn (mixed $pad): array => self::pick($pad, 'id', 'title', 'project', 'revision'), (array) $list['scratchpads']));
    self::assertArrayNotHasKey('body', (array) self::dig($list, 'scratchpads', 0), 'a list holds no text');
    self::assertSame([2], array_column((array) $this->tool($agent, 'scratchpad_list', ['limit' => 1])['data']['scratchpads'], 'id'));
    self::assertCount(2, (array) $this->tool($desk, 'scratchpad_list', ['project' => 'demo'])['data']['scratchpads']);

    $current = $this->tool($agent, 'scratchpad_get')['data'];
    self::assertSame([2, 'Both.', 1, TRUE], self::pick($current, 'id', 'body', 'revision', 'current'), 'with no id, the current one');
    $read = $this->tool($agent, 'scratchpad_get', ['id' => 1])['data'];
    self::assertSame([1, "## Built\n\nTwelve to a page.", 1, 'Built.', 'Attempt 2', FALSE], self::pick($read, 'id', 'body', 'revision', 'summary', 'source', 'current'));

    $rewritten = $this->tool($desk, 'scratchpad_rewrite', [
      'id' => 1,
      'revision' => $read['revision'],
      'body' => 'Twelve, and a pager.',
    ]);
    self::assertFalse($rewritten['error'], $rewritten['text']);
    self::assertSame([2, 'Where it stands', 'Built.', 'Attempt 2', 'agent', 'desk', 'Twelve, and a pager.'], self::pick($rewritten['data'], 'revision', 'title', 'summary', 'source', 'author', 'updated_by', 'body'), 'what is left out stays');
    $retitled = $this->tool($agent, 'scratchpad_rewrite', [
      'id' => 1,
      'revision' => 2,
      'body' => '',
      'title' => 'Stands',
      'summary' => '',
      'source' => 'Attempt 3',
    ]);
    self::assertSame([3, 'Stands', '', 'Attempt 3', ''], self::pick($retitled['data'], 'revision', 'title', 'summary', 'source', 'body'));
    self::assertSame(['Stands', '', 'agent'], self::pick($this->row(1), 'title', 'body', 'updated_by'));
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
    $rae = $this->member('rae', 'Rae', 'one');
    $pads = $this->cockpit->scratchpads;
    $id = self::whole($pads->write($one, 'Stands', '', '', 'One.', $agent)['id']);
    $theirs = self::whole($pads->write($two, 'Theirs', '', '', 'Two.', $other)['id']);
    $pads->rewrite($id, 1, NULL, NULL, NULL, 'Rae\'s words.', $rae);

    $stale = ['id' => $id, 'revision' => 1, 'body' => 'The agent\'s words.'];
    $long = ['id' => $id, 'revision' => 2, 'body' => 'B', 'title' => str_repeat('t', 121)];
    $slipped = ['id' => $theirs, 'revision' => 1, 'body' => 'Slipped in.'];
    $asks = [
      'a revision that was rewritten since' => ['scratchpad_rewrite', $stale],
      'an empty title' => ['scratchpad_rewrite', ['id' => $id, 'revision' => 2, 'body' => 'B', 'title' => ' ']],
      'a summary too long' => ['scratchpad_write', ['title' => 'T', 'body' => 'B', 'summary' => str_repeat('s', 401)]],
      'a title too long' => ['scratchpad_rewrite', $long],
      'a body too long' => ['scratchpad_write', ['title' => 'T', 'body' => str_repeat('b', Scratchpads::BODY + 1)]],
      'reading another project\'s' => ['scratchpad_get', ['id' => $theirs]],
      'rewriting another project\'s' => ['scratchpad_rewrite', $slipped],
      'writing into another project' => ['scratchpad_write', ['project' => 'two', 'title' => 'T', 'body' => 'B']],
      'listing another project\'s' => ['scratchpad_list', ['project' => 'two']],
      'one that is not there' => ['scratchpad_get', ['id' => 999]],
    ];
    $rules = [
      'a revision that was rewritten since' => fn () => $pads->rewrite($id, 1, NULL, NULL, NULL, 'The agent\'s words.', $agent),
      'an empty title' => fn () => $pads->rewrite($id, 2, ' ', NULL, NULL, 'B', $agent),
      'a summary too long' => fn () => $pads->write($one, 'T', str_repeat('s', 401), '', 'B', $agent),
      'a title too long' => fn () => $pads->rewrite($id, 2, str_repeat('t', 121), NULL, NULL, 'B', $agent),
      'a body too long' => fn () => $pads->write($one, 'T', '', '', str_repeat('b', Scratchpads::BODY + 1), $agent),
      'reading another project\'s' => fn () => $pads->get($theirs, $agent),
      'rewriting another project\'s' => fn () => $pads->rewrite($theirs, 1, NULL, NULL, NULL, 'Slipped in.', $agent),
      'writing into another project' => NULL,
      'listing another project\'s' => NULL,
      'one that is not there' => fn () => $pads->get(999, $agent),
    ];
    $before = $this->everything();
    foreach ($asks as $what => [$tool, $arguments]) {
      $answer = $this->tool($agent, $tool, $arguments);
      self::assertTrue($answer['error'], $what . ' is refused');
      $rule = $rules[$what];
      if ($rule !== NULL) {
        self::assertSame(self::refusal($rule)[1], $answer['text'], $what . ' is refused in the rule\'s own words');
      }
      else {
        self::assertStringContainsString('is not in the project two', $answer['text'], $what);
      }
    }
    $refusal = $this->tool($agent, 'scratchpad_rewrite', $stale);
    self::assertStringContainsString('it is at revision 2, last written by Rae, and you read revision 1. Nothing was saved.', $refusal['text']);
    self::assertSame('this needs "body".', $this->tool($agent, 'scratchpad_write', ['title' => 'T'])['text']);
    $unread = $this->tool($agent, 'scratchpad_rewrite', ['id' => $id, 'body' => 'B']);
    self::assertSame('this needs "revision", a whole number.', $unread['text']);
    self::assertSame($before, $this->everything(), 'a refused tool changes nothing');
    self::assertSame('Rae\'s words.', $this->row($id)['body']);
    self::assertSame([$id], array_column((array) $this->tool($agent, 'scratchpad_list')['data']['scratchpads'], 'id'), 'another project\'s is not listed');
    self::assertSame([$theirs, $id], array_column((array) $this->tool($desk, 'scratchpad_list')['data']['scratchpads'], 'id'));

    // No tool removes one, in either seat.
    foreach ([$desk, $agent] as $seat) {
      $listed = self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $seat);
      foreach (array_column((array) self::dig($listed, 'result', 'tools'), 'name') as $name) {
        self::assertDoesNotMatchRegularExpression('/scratchpad_(remove|delete|erase|hide)/', self::words($name));
      }
      $called = self::service(Server::class)->handle([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'scratchpad_remove', 'arguments' => ['id' => $id]],
      ], $seat);
      self::assertSame(-32602, self::dig($called, 'error', 'code'), 'there is no such tool');
    }
    self::assertSame($before, $this->everything());
  }

  /**
   * A scratchpad's row, as the database has it.
   *
   * @return array<string, mixed>
   *   Each column.
   */
  private function row(int $id): array {
    $row = $this->cockpit->unit->em->getConnection()->fetchAssociative('SELECT * FROM scratchpads WHERE id = ?', [$id]);
    self::assertIsArray($row, sprintf('scratchpad %d has a row', $id));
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
