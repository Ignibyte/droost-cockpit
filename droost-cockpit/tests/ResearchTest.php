<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Removals;
use Droost\Cockpit\Domain\Research;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Mcp\Server;

/**
 * Research: the rules, the pages, the tools and the switch.
 */
final class ResearchTest extends CockpitTestCase {

  /**
   * The pages of a piece whose number is 1.
   */
  private const PAGES = [
    '/research',
    '/research/new',
    '/research/1',
    '/research/1/edit',
    '/research/1/remove',
  ];

  /**
   * A piece with every part written.
   */
  private const WHOLE = [
    'title' => 'Which crop the old site used',
    'question' => 'Did the old site crop news images to 4:3 or to 16:9?',
    'sources' => "- The old theme's `image.styles.yml`, read today\n- Three archived pages",
    'verified' => 'The style **news_card** is 4:3 in the old theme.',
    'inferred' => 'The listing used the same style: no page shows another.',
    'age' => 'Read today; the archive is from March',
    'decisions' => '- Keep 16:9, or go back to 4:3',
    'body' => "## What was found\n\nThe old site cropped to 4:3.",
  ];

  /**
   * A piece is a row of its table, at revision 1, by its writer.
   */
  public function testWrittenPieceIsRowAtRevisionOne(): void {
    $project = $this->project();
    $agent = $this->agent($project);

    $untidy = [
      'title' => "  Which\n crop ",
      'age' => " Read\ntoday ",
      'question' => "  Which crop?\r\nAnd why? ",
    ];
    $written = $this->cockpit->research->write($project, $untidy + self::WHOLE, $agent);
    $bare = $this->cockpit->research->write(NULL, ['title' => 'For every project', 'question' => 'Is it so?'], $this->manager());

    $row = $this->row(self::whole($written['id']));
    $columns = array_keys($row);
    sort($columns);
    self::assertSame([
      'age',
      'author',
      'body',
      'by_person',
      'created_at',
      'decisions',
      'id',
      'inferred',
      'project_id',
      'question',
      'removed_at',
      'removed_by',
      'revision',
      'sources',
      'title',
      'updated_at',
      'updated_by',
      'verified',
    ], $columns);
    self::assertSame(
      ['Which crop', "Which crop?\nAnd why?", 'Read today', 'agent', 'agent'],
      self::pick($row, 'title', 'question', 'age', 'author', 'updated_by'),
    );
    self::assertSame(
      self::pick(self::WHOLE, 'sources', 'verified', 'inferred', 'decisions', 'body'),
      self::pick($row, 'sources', 'verified', 'inferred', 'decisions', 'body'),
    );
    self::assertEquals([$project, 1, 0, NULL, NULL], self::pick($row, 'project_id', 'revision', 'by_person', 'removed_at', 'removed_by'));
    self::assertSame($row['created_at'], $row['updated_at']);
    self::assertSame(['demo', 1, 'agent', FALSE, []], self::pick($written, 'project', 'revision', 'author', 'by_person', 'missing'));
    self::assertNull($this->row(self::whole($bare['id']))['project_id'], 'one of no project is for every project');
    self::assertSame([NULL, 'desk', '', ''], self::pick($bare, 'project', 'author', 'sources', 'body'));
    self::assertSame(['sources', 'verified', 'inferred', 'age', 'decisions', 'body'], $bare['missing'], 'the parts nobody wrote are named');
  }

  /**
   * What is empty, too long or not UTF-8 is refused, and nothing is kept.
   */
  public function testEmptyTooLongOrNotUtf8IsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $research = $this->cockpit->research;
    // Characters are counted, and not bytes: each of these is two bytes.
    $most = static fn (int $characters): string => str_repeat('é', $characters);
    $limits = [
      'question' => 2000,
      'sources' => 100000,
      'verified' => 100000,
      'inferred' => 100000,
      'age' => 255,
      'decisions' => 100000,
      'body' => 500000,
    ];

    $full = ['title' => $most(Research::TITLE)];
    foreach ($limits as $part => $limit) {
      self::assertSame($limit, Research::PARTS[$part][1]);
      $full[$part] = $most($limit);
    }
    $kept = $research->write($project, $full, $agent);
    $id = self::whole($kept['id']);
    self::assertSame(500000, mb_strlen(self::words($this->row($id)['body'])), 'what is exactly as long as it may be is kept whole');
    // A form sends a line's end as two characters, and it counts as one.
    $lines = str_repeat("é\r\n", 50000);
    self::assertSame(100000, mb_strlen(self::words($research->rewrite($id, 1, ['sources' => $lines], $agent)['sources'])));

    $ok = ['title' => 'T', 'question' => 'Q?'];
    $refused = [
      'no title' => [['title' => ''] + $ok, 'a piece of research needs a title. Nothing was saved.'],
      'a title of spaces' => [['title' => " \n "] + $ok, 'a piece of research needs a title. Nothing was saved.'],
      'no question' => [['title' => 'T'], 'a piece of research needs the question that was asked. Nothing was saved.'],
      'a question of spaces' => [
        ['question' => " \n "] + $ok,
        'a piece of research needs the question that was asked. Nothing was saved.',
      ],
      'a long title' => [
        ['title' => $most(121)] + $ok,
        'the title is 121 characters, and a piece of research\'s title is at most 120. Nothing was saved.',
      ],
      'a long question' => [
        ['question' => $most(2001)] + $ok,
        'the question is 2,001 characters, and a piece of research\'s question is at most 2,000. Nothing was saved.',
      ],
      'long sources' => [
        $ok + ['sources' => $most(100001)],
        'the sources is 100,001 characters, and a piece of research\'s sources is at most 100,000. Nothing was saved.',
      ],
      'a long age' => [
        $ok + ['age' => $most(256)],
        'the age is 256 characters, and a piece of research\'s age is at most 255. Nothing was saved.',
      ],
      'long findings' => [
        $ok + ['body' => $most(500001)],
        'the findings is 500,001 characters, and a piece of research\'s findings is at most 500,000. Nothing was saved.',
      ],
      'a title that is not UTF-8' => [['title' => "caf\xE9"] + $ok, 'the title is not valid UTF-8. Nothing was saved.'],
      'what is verified, not UTF-8' => [
        $ok + ['verified' => "caf\xE9"],
        'the verified is not valid UTF-8. Nothing was saved.',
      ],
    ];
    $desk = $this->manager();
    $before = $this->everything();
    foreach ($refused as $what => [$parts, $says]) {
      self::assertSame([400, $says], self::refusal(fn () => $research->write($project, $parts, $agent)), $what . ', written');
      if (isset($parts['question'])) {
        self::assertSame([400, $says], self::refusal(fn () => $research->rewrite($id, 2, $parts, $agent)), $what . ', rewritten');
      }
    }
    self::assertSame([404, 'no such project.'], self::refusal(fn () => $research->write(999, $ok, $desk)));
    self::assertSame($before, $this->everything(), 'a refusal keeps nothing');
  }

  /**
   * A rewrite changes the parts it names; one of what changed is refused.
   */
  public function testRewriteChangesNamedPartsAndStaleOneIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $rae = $this->member('rae', 'Rae');
    $research = $this->cockpit->research;
    $id = self::whole($research->write($project, self::WHOLE, $agent)['id']);

    $rewritten = $research->rewrite($id, 1, ['verified' => 'Checked on the live site too.', 'decisions' => ''], $rae);
    self::assertSame([2, 'agent', 'Rae', TRUE], self::pick($rewritten, 'revision', 'author', 'updated_by', 'by_person'));
    self::assertSame(
      array_values(['verified' => 'Checked on the live site too.', 'decisions' => ''] + self::WHOLE),
      self::pick($this->row($id), 'verified', 'decisions', 'title', 'question', 'sources', 'inferred', 'age', 'body'),
      'what is named changes, and what is left out stays',
    );
    self::assertSame(['decisions'], $rewritten['missing']);

    // The agent read revision 1, and Rae has rewritten it since.
    $before = $this->everything();
    $stale = self::refusal(fn () => $research->rewrite($id, 1, ['body' => 'The agent\'s words.'], $agent));
    $says = sprintf('research %d was rewritten since you read it: it is at revision 2, last written by Rae, and you read revision 1. Nothing was saved. Read it again and make your change to what it says now.', $id);
    self::assertSame([409, $says], $stale);
    self::assertSame(409, self::refusal(fn () => $research->rewrite($id, 3, ['body' => 'Ahead of it.'], $agent))[0], 'nor at a revision it has not reached');
    self::assertSame($before, $this->everything(), 'the row is as it was');
    self::assertSame(self::WHOLE['body'], $research->get($id, $agent)['body'], 'and so is the piece in memory');

    // Read again, it saves; a rewrite that names no part still counts.
    $read = self::whole($research->get($id, $agent)['revision']);
    $again = $research->rewrite($id, $read, ['body' => 'The agent\'s words, after Rae\'s.', 'title' => 'Retitled'], $agent);
    self::assertSame([3, 'Retitled', 'agent', FALSE], self::pick($again, 'revision', 'title', 'updated_by', 'by_person'));
    self::assertSame(4, $research->rewrite($id, 3, [], $agent)['revision']);
  }

  /**
   * A piece is its project's and no other's; one of none is all's.
   */
  public function testPieceIsReachedByItsProjectAndNoOther(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $inOne = $this->agent($one, 'agent-one');
    $inTwo = $this->agent($two, 'agent-two');
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae', 'one');
    $admin = $this->person('chad', 'Chad', TRUE);
    $nobody = $this->person('ann', 'Ann');
    $research = $this->cockpit->research;
    $piece = static fn (string $title): array => ['title' => $title, 'question' => 'Q?', 'body' => $title . '.'];
    $ofOne = self::whole($research->write($one, $piece('Of one'), $inOne)['id']);
    $ofTwo = self::whole($research->write($two, $piece('Of two'), $inTwo)['id']);
    $ofAll = self::whole($research->write(NULL, $piece('Of all'), $desk)['id']);

    $titles = static fn (array $latest): array => array_column($latest, 'title');
    self::assertSame(['Of all', 'Of one'], $titles($research->latest($inOne)));
    self::assertSame(['Of all', 'Of one'], $titles($research->latest($rae)));
    self::assertSame(['Of all', 'Of two'], $titles($research->latest($inTwo)));
    self::assertSame(['Of all', 'Of two', 'Of one'], $titles($research->latest($desk)), 'the newest written first');
    self::assertSame(['Of all', 'Of two', 'Of one'], $titles($research->latest($admin)));
    self::assertSame(['Of all', 'Of two'], $titles($research->latest($admin, $two)));
    self::assertSame(['Of all'], $titles($research->latest($nobody)), 'someone in no project reaches those of every project');
    self::assertSame([404, 'no such project.'], self::refusal(fn () => $research->latest($rae, $two)));
    self::assertSame('Of all.', $research->get($ofAll, $inOne)['body']);
    self::assertSame('Of two.', $research->get($ofTwo, $desk)['body']);
    self::assertArrayNotHasKey('body', $research->latest($desk)[0], 'a list holds no long part');

    // Another project's reads as one that is not there does.
    $before = $this->everything();
    self::assertSame([404, 'no research 999.'], self::refusal(fn () => $research->get(999, $rae)));
    $missing = [404, sprintf('no research %d.', $ofTwo)];
    foreach (['an agent' => $inOne, 'a person' => $rae, 'someone in no project' => $nobody] as $who => $by) {
      self::assertSame($missing, self::refusal(fn () => $research->get($ofTwo, $by)), $who . ' reading');
      self::assertSame($missing, self::refusal(fn () => $research->rewrite($ofTwo, 1, ['body' => 'Slipped in.'], $by)), $who . ' rewriting');
    }
    self::assertSame($missing, self::refusal(fn () => $research->remove($ofTwo, $rae)));
    self::assertSame(404, self::refusal(fn () => $research->write($two, $piece('Slipped in'), $rae))[0], 'nor is one written into it');
    self::assertSame($before, $this->everything());

    // On the pages too: Rae is in one, and not in two.
    $this->browser->loginUser($rae);
    $crawler = $this->browser->request('GET', '/research');
    self::assertSame(['Of all', 'Of one'], $crawler->filter('#research tbody td:first-child a')->each(static fn ($link): string => $link->text()));
    foreach (['', '/edit', '/remove'] as $page) {
      $this->browser->request('GET', '/research/' . $ofTwo . $page);
      self::assertResponseStatusCodeSame(404, 'another project\'s' . $page);
    }
    $token = (string) $this->browser->request('GET', '/research/' . $ofOne . '/edit')->filter('#research-form input[name=_token]')->attr('value');
    $slipped = ['_token' => $token, 'revision' => '1'] + $piece('Slipped in');
    $this->browser->request('POST', '/research/' . $ofTwo . '/edit', $slipped);
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('POST', '/research/new', $slipped + ['project' => 'two']);
    self::assertResponseStatusCodeSame(404);
    self::assertSame($before, $this->everything());

    // A removed project's are there for nobody, an admin included.
    // The requests above left the entities this test held behind.
    $admin = $this->cockpit->unit->em->find(User::class, $admin->id);
    self::assertNotNull($admin);
    $this->cockpit->projects->remove('two', $admin, 'Closed.');
    self::assertSame($missing, self::refusal(fn () => $research->get($ofTwo, $admin)));
    self::assertSame(['Of all', 'Of one'], $titles($research->latest($admin)));
    self::assertSame('Of one.', $research->get($ofOne, $admin)['body']);
  }

  /**
   * A person removes one: it is hidden and kept; a seat is refused.
   */
  public function testPersonRemovesPieceAndSeatIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $research = $this->cockpit->research;
    $older = self::whole($research->write($project, ['title' => 'Older', 'question' => 'Q?'], $agent)['id']);
    $id = self::whole($research->write($project, self::WHOLE, $agent)['id']);

    $before = $this->everything();
    foreach ([$agent, $desk] as $seat) {
      self::assertSame([403, Removals::A_PERSONS], self::refusal(fn () => $research->remove($id, $seat)), $seat->role . ' removing');
    }
    self::assertSame($before, $this->everything());
    self::assertSame(0, $this->rows('removals'));

    // The page asks once more, and the form on it removes.
    $this->browser->loginUser($rae);
    $crawler = $this->browser->request('GET', '/research/' . $id);
    self::assertCount(1, $crawler->filter(sprintf('.page-actions a[href="/research/%d/remove"]', $id)));
    self::assertCount(0, $crawler->filter('form'), 'the piece\'s page holds no form that removes');
    $crawler = $this->browser->request('GET', '/research/' . $id . '/remove');
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Every part of it as it stands, and who wrote it, are kept.', $crawler->filter('main')->text());
    self::assertSame($before, $this->everything(), 'asking removes nothing');
    $this->browser->submit($crawler->filter('form#remove button[type=submit]')->form(['reason' => 'Asked twice.']));
    self::assertResponseRedirects('/research');

    self::assertSame([$older], array_column($research->latest($agent), 'id'));
    $missing = [404, sprintf('no research %d.', $id)];
    self::assertSame($missing, self::refusal(fn () => $research->get($id, $rae)));
    self::assertSame($missing, self::refusal(fn () => $research->rewrite($id, 1, ['body' => 'After.'], $agent)));
    self::assertSame($missing, self::refusal(fn () => $research->remove($id, $rae)), 'it is removed once');
    $row = $this->row($id);
    self::assertSame([self::WHOLE['title'], self::WHOLE['body'], 'Rae'], self::pick($row, 'title', 'body', 'removed_by'), 'the row is kept');
    self::assertNotNull($row['removed_at']);
    $line = $this->cockpit->unit->em->getConnection()->fetchAssociative('SELECT kind, name, title, project_slug, actor, reason, note FROM removals');
    self::assertSame(['research', (string) $id, self::WHOLE['title'], 'demo', 'Rae', 'Asked twice.', 'at revision 1'], array_values((array) $line));

    $gone = $this->tool($agent, 'research_get', ['id' => $id]);
    self::assertSame([TRUE, $missing[1]], [$gone['error'], $gone['text']]);
    self::assertSame([$older], array_column((array) $this->tool($agent, 'research_list')['data']['research'], 'id'));
    foreach (['', '/edit', '/remove'] as $page) {
      $this->browser->request('GET', '/research/' . $id . $page);
      self::assertResponseStatusCodeSame(404);
    }
    $crawler = $this->browser->request('GET', '/research');
    self::assertSame(['Older'], $crawler->filter('#research tbody td:first-child a')->each(static fn ($link): string => $link->text()));
    $crawler = $this->browser->request('GET', '/activity?log=removed');
    self::assertStringContainsString(sprintf('removed the piece of research %d %s', $id, self::WHOLE['title']), $crawler->filter('#removed .timeline__item')->text());
    self::assertStringContainsString('Asked twice.', $crawler->filter('#removed .timeline__item')->text());
  }

  /**
   * Research is in the cockpit's bar, and marked on each of its pages.
   */
  public function testResearchIsInTheBarAndMarkedOnItsPages(): void {
    $project = $this->project();
    $this->cockpit->research->write($project, self::WHOLE, $this->agent($project));
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/');
    $links = $crawler->filter('.masthead > .topbar .nav__label')->each(static fn ($label): string => $label->text());
    self::assertSame(['Dashboard', 'Questions', 'Agents', 'Activity', 'Scratchpad', 'Research', 'Pages', 'To-do'], array_slice($links, 0, 8));
    $link = $crawler->filter('.topbar .nav__link')->eq(5);
    self::assertSame('/research', $link->attr('href'));
    self::assertCount(1, $link->filter('svg.icon--research'), 'its icon is its own');
    self::assertCount(1, $crawler->filter('.masthead svg.icon--research'), 'and no other entry has it');
    self::assertCount(0, $crawler->filter('.masthead svg.icon--default'), 'the template has a drawing for it');
    self::assertSame(['Dashboard'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())));
    foreach (self::PAGES as $path) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      self::assertSame(['Research'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())), $path);
    }
  }

  /**
   * The list, and one piece under its seven headings, missing parts said.
   */
  public function testListAndPieceUnderItsSevenHeadings(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/research');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('#research .empty', 'No research yet.');
    self::assertCount(1, $crawler->filter('.page-actions a[href="/research/new"]'));

    $this->cockpit->research->write($project, self::WHOLE, $agent);
    $this->cockpit->research->write(NULL, [
      'title' => 'Is the <b>pager</b> reachable',
      'question' => "Can the pager be reached\nwith the keyboard? <script>alert(1)</script>",
      'verified' => '<img src=x onerror=alert(2)> [a link](javascript:alert(3))',
    ], $agent);

    $crawler = $this->browser->request('GET', '/research');
    $rows = $crawler->filter('#research tbody tr');
    self::assertSame(['Is the <b>pager</b> reachable', self::WHOLE['title']], $rows->each(static fn ($row): string => $row->filter('td:first-child a')->text()), 'the newest written first');
    self::assertSame(['/research/2', '/research/1'], $rows->each(static fn ($row): ?string => $row->filter('td:first-child a')->attr('href')));
    $first = $rows->eq(1)->filter('td')->each(static fn ($cell): string => $cell->text());
    self::assertStringContainsString(self::WHOLE['question'], $first[0], 'each with its question');
    self::assertStringContainsString('Data: ' . self::WHOLE['age'], $first[0]);
    self::assertSame(['demo', 'agent'], [$first[1], $first[2]], 'its project and who wrote it');
    self::assertSame('every project', $rows->eq(0)->filter('td')->eq(1)->text());

    // One with every part: seven headings, in order, and nothing missing.
    $headings = [
      'The question asked',
      'Sources checked',
      'Verified',
      'Only inferred',
      'How old the data is',
      'Decisions left open',
      'Findings',
    ];
    $crawler = $this->browser->request('GET', '/research/1');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('h1', self::WHOLE['title']);
    self::assertSelectorTextContains('.page-subtitle', 'by agent');
    self::assertSelectorTextContains('.page-subtitle', 'about demo');
    self::assertSame($headings, $crawler->filter('#research section > .card__header h2')->each(static fn ($heading): string => $heading->text()));
    self::assertCount(0, $crawler->filter('#research section[data-missing]'));
    self::assertSame(self::WHOLE['question'], $crawler->filter('#research-question .card__body')->text());
    self::assertSame('news_card', $crawler->filter('#research-verified strong')->text(), 'a part is Markdown');
    self::assertCount(2, $crawler->filter('#research-sources li'));
    self::assertSame(self::WHOLE['age'], $crawler->filter('#research-age .card__body')->text());
    self::assertSame('What was found', $crawler->filter('#research-body .prose h2')->text());
    foreach (['/research', '/research/new', '/research/1/edit', '/research/1/remove'] as $link) {
      self::assertCount(1, $crawler->filter(sprintf('.page-actions a[href="%s"]', $link)), $link);
    }

    // One with a title, a question and one part: the same seven headings,
    // and each part nobody wrote says that it is missing.
    $crawler = $this->browser->request('GET', '/research/2');
    $html = (string) $this->browser->getResponse()->getContent();
    self::assertSame($headings, $crawler->filter('#research section > .card__header h2')->each(static fn ($heading): string => $heading->text()));
    self::assertSame(
      ['research-sources', 'research-inferred', 'research-age', 'research-decisions', 'research-body'],
      $crawler->filter('#research section[data-missing]')->each(static fn ($section): ?string => $section->attr('id')),
    );
    foreach ($crawler->filter('#research section[data-missing] .card__body')->each(static fn ($body): string => $body->text()) as $says) {
      self::assertStringStartsWith('Missing. ', $says);
      self::assertGreaterThan(strlen('Missing. '), strlen($says), 'and says what is missing');
    }
    self::assertStringContainsString('No source is written down', $crawler->filter('#research-sources')->text());
    self::assertStringContainsString('Nothing says how old the data is.', $crawler->filter('#research-age')->text());
    self::assertStringNotContainsString('Missing.', $crawler->filter('#research-question')->text() . $crawler->filter('#research-verified')->text());
    self::assertSelectorTextContains('.page-subtitle', 'about every project');
    foreach (['<img src=x', '<script>alert', 'href="javascript:', '<b>pager'] as $markup) {
      self::assertStringNotContainsString($markup, $html, 'what was written as markup is not markup: ' . $markup);
    }
    self::assertCount(1, $crawler->filter('#research-question br'), 'the question keeps its lines');

    foreach (['/research/99', '/research/99/edit', '/research/99/remove', '/research/nothing'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseStatusCodeSame(404, $path);
    }
  }

  /**
   * A person writes a piece and edits one; a stale form saves nothing.
   */
  public function testPersonWritesAndEditsAndFormOpenedBeforeRewriteIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/research/new');
    self::assertResponseIsSuccessful();
    $html = (string) $this->browser->getResponse()->getContent();
    self::assertSame(['title', 'question', 'age'], $crawler->filter('#research-form [name][maxlength]')->each(static fn ($field): ?string => $field->attr('name')));
    self::assertSame(
      ['question', 'sources', 'verified', 'inferred', 'decisions', 'body'],
      $crawler->filter('#research-form textarea')->each(static fn ($box): ?string => $box->attr('name')),
      'every part is a plain box of text',
    );
    self::assertSame(['body'], $crawler->filter('textarea[data-scratchpad-editor]')->each(static fn ($box): ?string => $box->attr('name')), 'the findings are the box the Scratchpad\'s editor takes');
    self::assertStringContainsString('scratchpad-editor.js', $html, 'started by the Scratchpad\'s script');
    self::assertStringContainsString('toastui-editor/toastui-editor-all.min.js', $html);
    self::assertDoesNotMatchRegularExpression('#(src|href)="https?://#', $html, 'and the page loads nothing from another site');
    self::assertSame(['demo', 'Every project'], $crawler->filter('#project option')->each(static fn ($option): string => $option->text()));
    $token = (string) $crawler->filter('#research-form input[name=_token]')->attr('value');

    // The form as a browser with no script sends it: line ends and all.
    $this->browser->submitForm('Write it', [
      'project' => 'demo',
      'title' => 'Which crop',
      'question' => 'Which crop did the old site use?',
      'verified' => "- 4:3\r\n- in the theme",
      'body' => '',
    ]);
    self::assertResponseRedirects('/research/1');
    $row = $this->row(1);
    self::assertSame(['Which crop', 'Which crop did the old site use?', "- 4:3\n- in the theme", '', '', 'Rae', 'Rae'], self::pick($row, 'title', 'question', 'verified', 'sources', 'body', 'author', 'updated_by'));
    self::assertEquals([$project, 1, 1], self::pick($row, 'project_id', 'by_person', 'revision'));
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Written.');
    self::assertCount(2, $crawler->filter('#research-verified li'));

    // A refusal shows the form again as it was typed, and saves nothing.
    $before = $this->everything();
    $typed = [
      'project' => '',
      'title' => 'Typed',
      'question' => '  ',
      'sources' => "Kept,\nand not lost.",
      'age' => 'So is this',
    ];
    $crawler = $this->browser->request('POST', '/research/new', $typed + ['_token' => $token]);
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.flash--error', 'A piece of research needs the question that was asked. Nothing was saved.');
    self::assertSame("Kept,\nand not lost.", $crawler->filter('textarea[name="sources"]')->text(NULL, FALSE));
    self::assertSame('Typed', $crawler->filter('input[name="title"]')->attr('value'));
    self::assertSame('So is this', $crawler->filter('input[name="age"]')->attr('value'));
    self::assertSame('Every project', $crawler->filter('#project option[selected]')->text());
    self::assertSame($before, $this->everything());

    // The Edit form holds every part as it was written, at its revision.
    $crawler = $this->browser->request('GET', '/research/1/edit');
    self::assertResponseIsSuccessful();
    self::assertSame("- 4:3\n- in the theme", $crawler->filter('textarea[name="verified"]')->text(NULL, FALSE));
    self::assertSame('1', $crawler->filter('#research-form input[name=revision]')->attr('value'));
    self::assertCount(0, $crawler->filter('#project'), 'its project is not changed here');
    self::assertCount(1, $crawler->filter('textarea[name="body"][data-scratchpad-editor]'));
    $form = $crawler->selectButton('Save')->form(['title' => 'Which crop, says Rae', 'body' => 'Rae\'s findings.']);

    // The agent rewrites it while the form is open.
    $this->cockpit->research->rewrite(1, 1, ['body' => 'The agent\'s findings.'], $agent);
    $before = $this->everything();
    $crawler = $this->browser->submit($form);
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.flash--error', 'Research 1 was rewritten since you read it: it is at revision 2, last written by agent, and you read revision 1. Nothing was saved.');
    self::assertSame($before, $this->everything(), 'nothing was saved');
    self::assertSame('Rae\'s findings.', $crawler->filter('textarea[name="body"]')->text(NULL, FALSE), 'what was typed is still on the form');
    self::assertSame('Which crop, says Rae', $crawler->filter('input[name="title"]')->attr('value'));
    self::assertSame('1', $crawler->filter('input[name=revision]')->attr('value'), 'the form stays at the revision it was opened at');
    self::assertSelectorTextContains('.flash--notice', 'now at revision 2');
    $this->browser->submit($crawler->selectButton('Save')->form());
    self::assertResponseIsSuccessful();
    self::assertSame($before, $this->everything(), 'sent again as it stands, it is refused again');

    // Opened again, it saves.
    $crawler = $this->browser->request('GET', '/research/1/edit');
    self::assertSame('The agent\'s findings.', $crawler->filter('textarea[name="body"]')->text(NULL, FALSE));
    $this->browser->submit($crawler->selectButton('Save')->form(['age' => 'Read today', 'body' => "Both.\r\nTogether."]));
    self::assertResponseRedirects('/research/1');
    $row = $this->row(1);
    self::assertSame(['Which crop', "- 4:3\n- in the theme", 'Read today', "Both.\nTogether.", 'Rae', 'Rae'], self::pick($row, 'title', 'verified', 'age', 'body', 'author', 'updated_by'));
    self::assertEquals([3, 1], self::pick($row, 'revision', 'by_person'));
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.page-subtitle', 'rewritten by Rae');
    self::assertSelectorTextContains('.page-subtitle', 'revision 3');
  }

  /**
   * A form without its page's token changes nothing; a stranger signs in.
   */
  public function testFormsNeedTheirTokenAndPagesNeedPerson(): void {
    $project = $this->project();
    $this->cockpit->research->write($project, self::WHOLE, $this->agent($project));
    $rae = $this->member('rae', 'Rae');
    $text = ['project' => 'demo', 'revision' => '1', 'reason' => 'x', 'title' => 'Slipped in'] + self::WHOLE;

    $before = $this->everything();
    foreach (self::PAGES as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseRedirects('/login', NULL, $path . ' for a stranger');
    }
    foreach (['/research/new', '/research/1/edit', '/research/1/remove'] as $path) {
      $this->browser->request('POST', $path, $text);
      self::assertResponseRedirects('/login', NULL, 'POST ' . $path . ' for a stranger');
    }
    self::assertSame($before, $this->everything());

    $this->browser->loginUser($rae);
    $tokens = [
      'research' => (string) $this->browser->request('GET', '/research/1/edit')->filter('#research-form input[name=_token]')->attr('value'),
      'remove' => (string) $this->browser->request('GET', '/research/1/remove')->filter('form#remove input[name=_token]')->attr('value'),
    ];
    self::assertNotSame('', $tokens['research']);
    self::assertNotSame($tokens['research'], $tokens['remove']);
    $forged = bin2hex(random_bytes(8));
    $refused = [
      '/research/new' => ['none' => NULL, 'forged' => $forged, 'the remove form\'s' => $tokens['remove']],
      '/research/1/edit' => ['none' => NULL, 'forged' => $forged, 'the remove form\'s' => $tokens['remove']],
      '/research/1/remove' => ['none' => NULL, 'forged' => $forged, 'the edit form\'s' => $tokens['research']],
    ];
    foreach ($refused as $path => $with) {
      foreach ($with as $what => $token) {
        $this->browser->request('POST', $path, $token === NULL ? $text : $text + ['_token' => $token]);
        self::assertResponseStatusCodeSame(403, sprintf('%s with %s token', $path, $what));
        self::assertSame($before, $this->everything(), sprintf('%s with %s token changes nothing', $path, $what));
      }
    }

    // With its own token each does its work: the refusals are the token's.
    $this->browser->request('POST', '/research/1/edit', $text + ['_token' => $tokens['research']]);
    self::assertResponseRedirects('/research/1');
    self::assertSame('Slipped in', $this->row(1)['title']);
    $this->browser->request('POST', '/research/1/remove', $text + ['_token' => $tokens['remove']]);
    self::assertResponseRedirects('/research');
    self::assertNotNull($this->row(1)['removed_at']);
  }

  /**
   * Every seat has the four tools: list, read, write, rewrite.
   */
  public function testEachSeatListsReadsWritesAndRewrites(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();

    foreach ([$desk, $agent] as $seat) {
      $tools = $this->tools($seat);
      $ours = array_values(array_filter(array_keys($tools), static fn (int|string $name): bool => str_starts_with((string) $name, 'research')));
      self::assertSame(['research_list', 'research_get', 'research_write', 'research_rewrite'], $ours, $seat->role);
      self::assertSame([TRUE, TRUE, FALSE, FALSE], array_map(static fn (string $name): mixed => self::dig($tools[$name], 'annotations', 'readOnlyHint'), $ours));
      self::assertSame(['title', 'question'], self::dig($tools['research_write'], 'inputSchema', 'required'));
      self::assertSame(['id', 'revision'], self::dig($tools['research_rewrite'], 'inputSchema', 'required'));
      self::assertSame(['id'], self::dig($tools['research_get'], 'inputSchema', 'required'));
      self::assertSame(
        ['title', 'question', 'sources', 'verified', 'inferred', 'age', 'decisions', 'body', 'project'],
        array_keys((array) self::dig($tools['research_write'], 'inputSchema', 'properties')),
      );
    }
    self::assertSame(['research' => []], $this->tool($agent, 'research_list')['data']);

    $first = $this->tool($agent, 'research_write', self::WHOLE);
    self::assertFalse($first['error'], $first['text']);
    self::assertSame([1, 'demo', 1, 'agent', FALSE, []], self::pick($first['data'], 'id', 'project', 'revision', 'author', 'by_person', 'missing'));
    $wide = $this->tool($desk, 'research_write', ['title' => 'For all', 'question' => 'Is it so?']);
    self::assertSame([2, NULL, 'desk'], self::pick($wide['data'], 'id', 'project', 'author'), 'a manager of every project writes one for every project');
    self::assertSame(['sources', 'verified', 'inferred', 'age', 'decisions', 'body'], $wide['data']['missing']);

    $list = (array) $this->tool($agent, 'research_list')['data']['research'];
    self::assertSame([
      [2, 'For all', 'Is it so?', NULL, 1],
      [1, self::WHOLE['title'], self::WHOLE['question'], 'demo', 1],
    ], array_map(static fn (mixed $piece): array => self::pick($piece, 'id', 'title', 'question', 'project', 'revision'), $list));
    foreach (['body', 'sources', 'verified', 'inferred', 'decisions'] as $long) {
      self::assertArrayNotHasKey($long, (array) $list[0], 'a list holds no long part');
    }
    self::assertSame([2], array_column((array) $this->tool($agent, 'research_list', ['limit' => 1])['data']['research'], 'id'));
    self::assertCount(2, (array) $this->tool($desk, 'research_list', ['project' => 'demo'])['data']['research']);

    $read = $this->tool($agent, 'research_get', ['id' => 1])['data'];
    self::assertSame(array_values(self::WHOLE), self::pick($read, ...array_keys(self::WHOLE)));
    self::assertSame(1, $read['revision']);

    $rewritten = $this->tool($desk, 'research_rewrite', [
      'id' => 1,
      'revision' => $read['revision'],
      'inferred' => '',
      'age' => 'Read again today',
    ]);
    self::assertFalse($rewritten['error'], $rewritten['text']);
    $kept = self::pick(self::WHOLE, 'title', 'verified', 'body');
    self::assertSame(
      [2, '', 'Read again today', 'agent', 'desk', ['inferred'], ...$kept],
      self::pick($rewritten['data'], 'revision', 'inferred', 'age', 'author', 'updated_by', 'missing', 'title', 'verified', 'body'),
      'what is named changes, and what is left out stays',
    );
    self::assertSame(['', 'Read again today', 'desk'], self::pick($this->row(1), 'inferred', 'age', 'updated_by'));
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
    $research = $this->cockpit->research;
    $ok = ['title' => 'T', 'question' => 'Q?'];
    $id = self::whole($research->write($one, self::WHOLE, $agent)['id']);
    $theirs = self::whole($research->write($two, $ok, $other)['id']);
    $research->rewrite($id, 1, ['body' => 'Rae\'s words.'], $rae);

    $stale = ['id' => $id, 'revision' => 1, 'body' => 'The agent\'s words.'];
    $slipped = ['id' => $theirs, 'revision' => 1, 'body' => 'Slipped in.'];
    $asks = [
      'a revision that was rewritten since' => ['research_rewrite', $stale],
      'an empty title' => ['research_rewrite', ['id' => $id, 'revision' => 2, 'title' => ' ']],
      'an empty question' => ['research_rewrite', ['id' => $id, 'revision' => 2, 'question' => ' ']],
      'a title too long' => ['research_write', ['title' => str_repeat('t', 121)] + $ok],
      'sources too long' => ['research_write', $ok + ['sources' => str_repeat('s', 100001)]],
      'reading another project\'s' => ['research_get', ['id' => $theirs]],
      'rewriting another project\'s' => ['research_rewrite', $slipped],
      'writing into another project' => ['research_write', ['project' => 'two'] + $ok],
      'listing another project\'s' => ['research_list', ['project' => 'two']],
      'one that is not there' => ['research_get', ['id' => 999]],
    ];
    $rules = [
      'a revision that was rewritten since' => fn () => $research->rewrite($id, 1, ['body' => 'The agent\'s words.'], $agent),
      'an empty title' => fn () => $research->rewrite($id, 2, ['title' => ' '], $agent),
      'an empty question' => fn () => $research->rewrite($id, 2, ['question' => ' '], $agent),
      'a title too long' => fn () => $research->write($one, ['title' => str_repeat('t', 121)] + $ok, $agent),
      'sources too long' => fn () => $research->write($one, $ok + ['sources' => str_repeat('s', 100001)], $agent),
      'reading another project\'s' => fn () => $research->get($theirs, $agent),
      'rewriting another project\'s' => fn () => $research->rewrite($theirs, 1, ['body' => 'Slipped in.'], $agent),
      'writing into another project' => NULL,
      'listing another project\'s' => NULL,
      'one that is not there' => fn () => $research->get(999, $agent),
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
    $refusal = $this->tool($agent, 'research_rewrite', $stale);
    self::assertStringContainsString('it is at revision 2, last written by Rae, and you read revision 1. Nothing was saved.', $refusal['text']);
    self::assertSame('this needs "question".', $this->tool($agent, 'research_write', ['title' => 'T'])['text']);
    self::assertSame('this needs "title".', $this->tool($agent, 'research_write', ['question' => 'Q?'])['text']);
    $unread = $this->tool($agent, 'research_rewrite', ['id' => $id, 'body' => 'B']);
    self::assertSame('this needs "revision", a whole number.', $unread['text']);
    self::assertSame('this needs "id", a whole number.', $this->tool($agent, 'research_get')['text']);
    self::assertSame($before, $this->everything(), 'a refused tool changes nothing');
    self::assertSame('Rae\'s words.', $this->row($id)['body']);
    self::assertSame([$id], array_column((array) $this->tool($agent, 'research_list')['data']['research'], 'id'), 'another project\'s is not listed');
    self::assertSame([$theirs, $id], array_column((array) $this->tool($desk, 'research_list')['data']['research'], 'id'));

    // No tool removes one, in either seat.
    foreach ([$desk, $agent] as $seat) {
      foreach (array_keys($this->tools($seat)) as $name) {
        self::assertDoesNotMatchRegularExpression('/research_(remove|delete|erase|hide)/', (string) $name);
      }
      $called = self::service(Server::class)->handle([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'research_remove', 'arguments' => ['id' => $id]],
      ], $seat);
      self::assertSame(-32602, self::dig($called, 'error', 'code'), 'there is no such tool');
    }
    self::assertSame($before, $this->everything());
  }

  /**
   * Turned off, there is no page, no link and no tool; the rows are kept.
   */
  public function testTurnedOffThereIsNoPageLinkOrToolAndRowsAreKept(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $this->cockpit->research->write($project, self::WHOLE, $agent);
    self::assertTrue($this->cockpit->research->on(), 'it is on unless it is turned off');
    $before = $this->everything();

    $was = [$_SERVER['COCKPIT_RESEARCH'] ?? NULL, $_ENV['COCKPIT_RESEARCH'] ?? NULL];
    try {
      self::ensureKernelShutdown();
      $_SERVER['COCKPIT_RESEARCH'] = $_ENV['COCKPIT_RESEARCH'] = '0';
      $browser = static::createClient();
      $browser->loginUser($rae);
      self::assertFalse(self::service(Research::class)->on());
      foreach ([...self::PAGES, '/research/99'] as $path) {
        $browser->request('GET', $path);
        self::assertSame(404, $browser->getResponse()->getStatusCode(), $path . ' is not found');
      }
      $token = (string) $browser->request('GET', '/scratchpad/new')->filter('input[name=_token]')->attr('value');
      foreach (['/research/new', '/research/1/edit', '/research/1/remove'] as $path) {
        $browser->request('POST', $path, ['_token' => $token, 'revision' => '1', 'reason' => 'x'] + self::WHOLE);
        self::assertSame(404, $browser->getResponse()->getStatusCode(), 'POST ' . $path . ' is not found');
      }
      $crawler = $browser->request('GET', '/');
      self::assertSame(200, $browser->getResponse()->getStatusCode());
      $links = $crawler->filter('.masthead > .topbar .nav__label')->each(static fn ($label): string => $label->text());
      self::assertSame(['Dashboard', 'Questions', 'Agents', 'Activity', 'Scratchpad', 'Pages', 'To-do'], array_slice($links, 0, 7), 'the bar has no Research link');
      self::assertCount(0, $crawler->filter('a[href^="/research"]'));
      foreach ([$desk, $agent] as $seat) {
        $names = array_keys($this->tools($seat));
        self::assertContains('scratchpad_write', $names);
        self::assertSame([], array_values(array_filter($names, static fn (int|string $name): bool => str_contains((string) $name, 'research'))), $seat->role . ' is listed no research tool');
        foreach (['research_list', 'research_get', 'research_write', 'research_rewrite'] as $tool) {
          $called = self::service(Server::class)->handle([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => ['id' => 1, 'revision' => 1] + self::WHOLE],
          ], $seat);
          $unknown = self::service(Server::class)->handle([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'no_such_tool', 'arguments' => []],
          ], $seat);
          self::assertSame(-32602, self::dig($called, 'error', 'code'), $tool);
          self::assertSame(
            str_replace('no_such_tool', $tool, self::words(self::dig($unknown, 'error', 'message'))),
            self::dig($called, 'error', 'message'),
            $tool . ' is answered as a tool that is not there is',
          );
        }
      }

      // On again, what was written is read.
      self::ensureKernelShutdown();
      $_SERVER['COCKPIT_RESEARCH'] = $_ENV['COCKPIT_RESEARCH'] = '1';
      $browser = static::createClient();
      $browser->loginUser($rae);
      $crawler = $browser->request('GET', '/research/1');
      self::assertSame(200, $browser->getResponse()->getStatusCode());
      self::assertSame(self::WHOLE['title'], $crawler->filter('h1')->text());
      self::assertSame(self::WHOLE['question'], $crawler->filter('#research-question .card__body')->text());
      self::assertContains('Research', $crawler->filter('.masthead > .topbar .nav__label')->each(static fn ($label): string => $label->text()));
      self::assertContains('research_write', array_keys($this->tools($agent)));
      $this->cockpit = self::service(Cockpit::class);
      self::assertSame($before, $this->everything(), 'the rows are as they were, through off and on');
    }
    finally {
      unset($_SERVER['COCKPIT_RESEARCH'], $_ENV['COCKPIT_RESEARCH']);
      if ($was[0] !== NULL) {
        $_SERVER['COCKPIT_RESEARCH'] = $was[0];
      }
      if ($was[1] !== NULL) {
        $_ENV['COCKPIT_RESEARCH'] = $was[1];
      }
    }
  }

  /**
   * A piece's row, as the database has it.
   *
   * @return array<string, mixed>
   *   Each column.
   */
  private function row(int $id): array {
    $row = $this->cockpit->unit->em->getConnection()->fetchAssociative('SELECT * FROM research WHERE id = ?', [$id]);
    self::assertIsArray($row, sprintf('research %d has a row', $id));
    return $row;
  }

  /**
   * The tools a seat is listed, by name.
   *
   * @return array<array-key, mixed>
   *   Each tool as tools/list answers it.
   */
  private function tools(Seat $seat): array {
    $listed = self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $seat);
    return array_column((array) self::dig($listed, 'result', 'tools'), NULL, 'name');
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
