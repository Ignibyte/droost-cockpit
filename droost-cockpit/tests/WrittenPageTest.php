<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\PageContent;
use Droost\Cockpit\Domain\Pages;
use Droost\Cockpit\Domain\Removals;
use Droost\Cockpit\Entity\Removal;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Http\PageHeaders;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Mcp\Tools;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Pages a seat writes through a tool.
 *
 * The rules, what a page may hold, the charts, the addresses, the tools and
 * the switch.
 */
final class WrittenPageTest extends CockpitTestCase {

  /**
   * The addresses of a page whose number is 1.
   */
  private const ADDRESSES = [
    '/pages',
    '/pages?kind=note',
    '/pages/new',
    '/pages/1',
    '/pages/1/edit',
    '/pages/1/versions/1',
    '/pages/1/remove',
  ];

  /**
   * The addresses scratchpads and research had.
   */
  private const OLD_ADDRESSES = [
    '/scratchpad',
    '/scratchpad/all',
    '/scratchpad/1',
    '/research',
    '/research/1',
  ];

  /**
   * What a new piece of research starts with: the headings of its parts.
   */
  private const HEADINGS = "## The question asked\n\n## Sources checked\n\n## Verified\n\n## Only inferred\n\n## Decisions left open\n\n## Findings\n";

  /**
   * A report: a heading, some words, a table of figures.
   */
  private const REPORT = "## Summary\n\nSixteen articles went out, **four** more than last month.\n\n| Week | Published |\n|---|---|\n| Week 1 | 4 |\n| Week 2 | 7 |\n| Week 3 | 5 |\n";

  /**
   * A bar chart's figures.
   */
  private const BARS = [
    'type' => 'bar',
    'title' => 'News published each week',
    'unit' => 'articles',
    'labels' => ['Week 1', 'Week 2', 'Week 3'],
    'series' => [
      ['name' => 'Published', 'values' => [4, 7, 5]],
      ['name' => 'Held back', 'values' => [1, 0, 2.5]],
    ],
  ];

  /**
   * What every refusal of content ends with.
   */
  private const EXTENSION = 'Nothing was saved. A page that needs more (markup, script, an image, behaviour of its own) is an extension: docs/extending.md says how.';

  /**
   * A tool writes a page, and the next request shows it: nothing is rebuilt.
   */
  public function testToolWritesPageAndTheNextRequestShowsIt(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $written = $this->tool($agent, 'page_write', [
      'kind' => 'report',
      'title' => "  News\n this month ",
      'content' => self::REPORT,
    ]);
    self::assertFalse($written['error'], $written['text']);
    self::assertSame([1, 'demo', 'News this month', '/pages/1', 1, 'agent', FALSE], self::pick($written['data'], 'id', 'project', 'title', 'path', 'revision', 'author', 'by_person'));
    self::assertArrayNotHasKey('content', $written['data'], 'the answer does not say the content back');

    $row = $this->row(1);
    $columns = array_keys($row);
    sort($columns);
    self::assertSame([
      'author',
      'by_person',
      'carried_from',
      'content',
      'created_at',
      'id',
      'kind',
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
    self::assertSame(['report', '', '', NULL], self::pick($row, 'kind', 'summary', 'source', 'carried_from'));
    self::assertSame(['News this month', self::REPORT, 'agent', 'agent'], self::pick($row, 'title', 'content', 'author', 'updated_by'));
    self::assertEquals([$project, 1, 0, NULL], self::pick($row, 'project_id', 'revision', 'by_person', 'removed_at'));
    self::assertEquals(
      [[1, 1, 'News this month', self::REPORT, 'agent', 0]],
      array_map(static fn (array $version): array => self::pick($version, 'page_id', 'revision', 'title', 'content', 'author', 'by_person'), $this->versions(1)),
      'and its first version is kept beside it',
    );

    // The very next request, with no cache cleared and no kernel made anew.
    $crawler = $this->browser->request('GET', '/pages/1');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('h1', 'News this month');
    self::assertSelectorTextContains('.page-subtitle', 'by agent');
    self::assertSelectorTextContains('.page-subtitle', 'about demo');
    self::assertSame('Summary', $crawler->filter('#page-content h2')->text(), 'a heading is a heading');
    self::assertSame('four', $crawler->filter('#page-content strong')->text());
    self::assertSame(['Week', 'Published'], $crawler->filter('#page-content table thead th')->each(static fn (Crawler $cell): string => $cell->text()), 'a Markdown table is a table');
    self::assertSame(
      [['Week 1', '4'], ['Week 2', '7'], ['Week 3', '5']],
      $crawler->filter('#page-content table tbody tr')->each(static fn (Crawler $line): array => $line->filter('td')->each(static fn (Crawler $cell): string => $cell->text())),
    );

    // A second page, of every project, is there at once as well.
    $wide = $this->tool($this->manager(), 'page_write', [
      'kind' => 'report',
      'title' => 'For all',
      'content' => 'Words.',
    ]);
    self::assertSame([2, NULL, '/pages/2', 'desk'], self::pick($wide['data'], 'id', 'project', 'path', 'author'));
    self::assertNull($this->row(2)['project_id']);
    $this->browser->request('GET', '/pages/2');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.page-subtitle', 'about every project');
  }

  /**
   * The list: the pages a person reaches, newest first, each a link.
   */
  public function testListHasEachPageWithItsAddress(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $pages = $this->cockpit->pages;
    $this->browser->loginUser($this->member('rae', 'Rae', 'one'));

    $crawler = $this->browser->request('GET', '/pages');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('#pages .empty', 'No page yet.');
    self::assertCount(0, $crawler->filter('main form'), 'the list holds no form');
    self::assertSame('/pages/new', $crawler->filter('a.btn--primary')->attr('href'), 'and leads to the form a person writes one on');

    $agent = $this->agent($one, 'agent-one');
    $first = self::whole($pages->write($one, 'report', 'Of <b>one</b>', '', '', 'One.', $agent)['id']);
    $pages->write($two, 'report', 'Of two', '', '', 'Two.', $this->agent($two, 'agent-two'));
    $third = self::whole($pages->write(NULL, 'report', 'Of all', '', '', 'All.', $this->manager())['id']);
    $pages->rewrite($first, 1, ['content' => 'One, again.'], $agent);

    $crawler = $this->browser->request('GET', '/pages');
    $html = (string) $this->browser->getResponse()->getContent();
    $lines = $crawler->filter('#pages tbody tr');
    self::assertSame(
      [
        ['Of all', '/pages/' . $third, 'Report', 'every project', 'desk', '1'],
        ['Of <b>one</b>', '/pages/' . $first, 'Report', 'one', 'agent-one', '2'],
      ],
      $lines->each(static fn (Crawler $line): array => [
        $line->filter('td')->eq(0)->text(),
        $line->filter('td a')->attr('href'),
        $line->filter('td')->eq(1)->text(),
        $line->filter('td')->eq(2)->text(),
        $line->filter('td')->eq(3)->text(),
        $line->filter('td')->eq(4)->text(),
      ]),
      'the newest written first, each with its address, its kind, its project, its writer and its revision; another project\'s is not there',
    );
    self::assertStringNotContainsString('<b>one', $html, 'a title is text');
    $this->browser->request('GET', (string) $lines->eq(1)->filter('td a')->attr('href'));
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('#page-content', 'One, again.');
  }

  /**
   * What is empty, too long or not UTF-8 is refused, and nothing is kept.
   */
  public function testEmptyTooLongOrNotUtf8IsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $pages = $this->cockpit->pages;
    // Characters are counted, and not bytes: each of these is two bytes.
    $most = static fn (int $characters): string => str_repeat('é', $characters);

    $id = self::whole($pages->write($project, 'report', $most(120), '', '', $most(500000), $agent)['id']);
    self::assertSame(500000, mb_strlen(self::words($this->row($id)['content'])), 'what is exactly as long as it may be is kept whole');
    // A line's end sent as two characters counts, and is kept, as one.
    $pages->rewrite($id, 1, ['content' => str_repeat("é\r\n", 250000)], $agent);
    self::assertSame(500000, mb_strlen(self::words($this->row($id)['content'])));

    $refused = [
      'no title' => ['', 'Words.', 'a page needs a title. Nothing was saved.'],
      'a title of spaces' => [" \n ", 'Words.', 'a page needs a title. Nothing was saved.'],
      'no content' => ['T', '', 'a page needs content. Nothing was saved.'],
      'content of spaces' => ['T', " \n\t ", 'a page needs content. Nothing was saved.'],
      'a long title' => [
        $most(121),
        'Words.',
        'the title is 121 characters, and a page\'s title is at most 120. Nothing was saved.',
      ],
      'long content' => [
        'T',
        $most(500001),
        'the content is 500,001 characters, and a page\'s content is at most 500,000. Nothing was saved.',
      ],
      'a title that is not UTF-8' => ["caf\xE9", 'Words.', 'the title is not valid UTF-8. Nothing was saved.'],
      'content that is not UTF-8' => ['T', "caf\xE9", 'the content is not valid UTF-8. Nothing was saved.'],
    ];
    $before = $this->everything();
    foreach ($refused as $what => [$title, $content, $says]) {
      self::assertSame([400, $says], self::refusal(fn () => $pages->write($project, 'report', $title, '', '', $content, $agent)), $what . ', written');
      self::assertSame([400, $says], self::refusal(fn () => $pages->rewrite($id, 2, [
        'title' => $title,
        'content' => $content,
      ], $agent)), $what . ', rewritten');
    }
    self::assertSame([404, 'no such project.'], self::refusal(fn () => $pages->write(999, 'report', 'T', '', '', 'Words.', $desk)));
    self::assertSame($before, $this->everything(), 'a refusal keeps nothing');
  }

  /**
   * A rewrite names the revision read; a stale or an empty one is refused.
   */
  public function testRewriteNamesTheRevisionReadAndStaleOneIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $pages = $this->cockpit->pages;
    $id = self::whole($pages->write($project, 'report', 'News this month', '', '', self::REPORT, $agent)['id']);

    $rewritten = $pages->rewrite($id, 1, ['content' => 'The desk\'s words.'], $desk);
    self::assertSame([2, 'News this month', 'agent', 'desk'], self::pick($rewritten, 'revision', 'title', 'author', 'updated_by'));
    self::assertSame(['News this month', 'The desk\'s words.'], self::pick($this->row($id), 'title', 'content'), 'the content changes, and the title that was not named stays');
    $retitled = $pages->rewrite($id, 2, ['title' => 'News, retitled'], $agent);
    self::assertSame([3, 'News, retitled', 'agent'], self::pick($retitled, 'revision', 'title', 'updated_by'));
    self::assertSame('The desk\'s words.', $this->row($id)['content'], 'the title changes, and the content that was not named stays');

    // The desk read revision 2, and the agent has rewritten the page since.
    $before = $this->everything();
    $says = sprintf('page %d was rewritten since you read it: it is at revision 3, last written by agent, and you read revision 2. Nothing was saved. Read it again and make your change to what it says now.', $id);
    self::assertSame([409, $says], self::refusal(fn () => $pages->rewrite($id, 2, ['content' => 'Late words.'], $desk)));
    self::assertSame(409, self::refusal(fn () => $pages->rewrite($id, 4, ['content' => 'Ahead of it.'], $desk))[0], 'nor at a revision it has not reached');
    self::assertSame(
      [
        400,
        'a rewrite says what changes: any of the title, the kind, the summary, the source and the content. Nothing was saved.',
      ],
      self::refusal(fn () => $pages->rewrite($id, 3, [], $desk)),
      'one that names neither is refused',
    );
    self::assertSame($before, $this->everything(), 'the rows are as they were');
    self::assertSame('The desk\'s words.', $pages->get($id, $agent)['content'], 'and so is the page in memory');

    // Through the tools: read again, it saves.
    $stale = $this->tool($desk, 'page_rewrite', ['id' => $id, 'revision' => 2, 'content' => 'Late words.']);
    self::assertSame([TRUE, $says], [$stale['error'], $stale['text']]);
    $neither = $this->tool($desk, 'page_rewrite', ['id' => $id, 'revision' => 3]);
    self::assertTrue($neither['error']);
    self::assertSame('a rewrite says what changes: any of the title, the kind, the summary, the source and the content. Nothing was saved.', $neither['text']);
    self::assertSame($before, $this->everything());
    $read = self::whole($this->tool($desk, 'page_get', ['id' => $id])['data']['revision']);
    $both = ['id' => $id, 'revision' => $read, 'title' => 'Both', 'content' => 'Both changed.'];
    $saved = $this->tool($desk, 'page_rewrite', $both);
    self::assertFalse($saved['error'], $saved['text']);
    self::assertSame([4, 'Both', 'desk'], self::pick($saved['data'], 'revision', 'title', 'updated_by'));
    self::assertSame(['Both', 'Both changed.'], self::pick($this->row($id), 'title', 'content'));
    self::assertEquals(4, $this->row($id)['revision']);
  }

  /**
   * Every version is kept, and each is read by a tool and at an address.
   */
  public function testEveryEarlierVersionIsKeptAndRead(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $pages = $this->cockpit->pages;
    $id = self::whole($pages->write($project, 'report', 'First title', '', '', "## First\n\nThe first words.", $agent)['id']);
    $pages->rewrite($id, 1, ['title' => 'Second title', 'content' => "## Second\n\nThe second words."], $desk);
    $pages->rewrite($id, 2, ['content' => "## Third\n\nThe third words."], $agent);

    self::assertEquals(
      [
        [1, 'First title', "## First\n\nThe first words.", 'agent'],
        [2, 'Second title', "## Second\n\nThe second words.", 'desk'],
        [3, 'Second title', "## Third\n\nThe third words.", 'agent'],
      ],
      array_map(static fn (array $version): array => self::pick($version, 'revision', 'title', 'content', 'author'), $this->versions($id)),
      'each version is a row, and none was rewritten',
    );

    $current = $this->tool($agent, 'page_get', ['id' => $id])['data'];
    self::assertSame(['Second title', "## Third\n\nThe third words.", 3, 3, '/pages/' . $id], self::pick($current, 'title', 'content', 'revision', 'current_revision', 'path'));
    self::assertSame(
      [[3, 'Second title', 'agent'], [2, 'Second title', 'desk'], [1, 'First title', 'agent']],
      array_map(static fn (mixed $version): array => self::pick($version, 'revision', 'title', 'written_by'), (array) $current['versions']),
      'every version is listed with who wrote it, the newest first',
    );
    foreach ((array) $current['versions'] as $version) {
      self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d/', self::words(self::dig($version, 'written_at')), 'and when');
      self::assertArrayNotHasKey('content', (array) $version);
    }
    $first = $this->tool($agent, 'page_get', ['id' => $id, 'revision' => 1])['data'];
    self::assertSame(['First title', "## First\n\nThe first words.", 1, 3, 'agent'], self::pick($first, 'title', 'content', 'revision', 'current_revision', 'updated_by'));
    $second = $this->tool($agent, 'page_get', ['id' => $id, 'revision' => 2])['data'];
    self::assertSame(['Second title', "## Second\n\nThe second words.", 2, 'desk'], self::pick($second, 'title', 'content', 'revision', 'updated_by'));
    self::assertSame($current, $this->tool($agent, 'page_get', ['id' => $id, 'revision' => 3])['data'], 'the revision it is at is the page as it stands');
    $never = $this->tool($agent, 'page_get', ['id' => $id, 'revision' => 9]);
    self::assertTrue($never['error']);
    self::assertSame(sprintf('page %d has no revision 9: it is at revision 3.', $id), $never['text']);

    // At an address: the earlier version, said to be one, with the way back.
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', sprintf('/pages/%d/versions/1', $id));
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('h1', 'First title');
    self::assertSame('First', $crawler->filter('#page-content h2')->text());
    self::assertStringContainsString('This is revision 1, an earlier version: the page is at revision 3 now.', $crawler->filter('#page-earlier')->text());
    self::assertSame('/pages/' . $id, $crawler->filter('#page-earlier a')->attr('href'));
    self::assertSame('Read the current one', $crawler->filter('#page-earlier a')->text());

    $crawler = $this->browser->request('GET', '/pages/' . $id);
    self::assertSelectorTextContains('h1', 'Second title');
    self::assertSame('Third', $crawler->filter('#page-content h2')->text());
    self::assertCount(0, $crawler->filter('#page-earlier'));
    self::assertSelectorTextContains('.page-subtitle', 'rewritten by agent');
    self::assertSame(
      ['/pages/' . $id, sprintf('/pages/%d/versions/2', $id), sprintf('/pages/%d/versions/1', $id)],
      $crawler->filter('#page-versions tbody td:first-child a')->each(static fn (Crawler $link): ?string => $link->attr('href')),
      'the page lists its versions, each a link',
    );
    self::assertSame(['agent', 'desk', 'agent'], $crawler->filter('#page-versions tbody tr')->each(static fn (Crawler $line): string => $line->filter('td')->eq(2)->text()));
    foreach ([sprintf('/pages/%d/versions/9', $id), sprintf('/pages/%d/versions/0', $id), '/pages/99/versions/1'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseStatusCodeSame(404, $path);
    }
  }

  /**
   * Markup, script, an image and an unsafe link are refused; code is text.
   */
  public function testContentThatAsksForMoreIsRefusedAndSaysExtensionIsTheWay(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $pages = $this->cockpit->pages;
    $id = self::whole($pages->write($project, 'report', 'Report', '', '', self::REPORT, $agent)['id']);

    $refused = [
      'a script' => ["Words.\n\n<script>alert(1)</script>", 'HTML: "<script>alert(1)</script>"'],
      'a script in a line' => [
        'Words <script src="//x.test/x.js"></script> here.',
        'HTML: "<script src="//x.test/x.js">"',
      ],
      'an attribute that runs' => ['<div onclick="alert(1)">Press</div>', 'HTML: "<div onclick="alert(1)">Press</div>"'],
      'an image tag that runs' => ['Look: <img src=x onerror=alert(2)>', 'HTML: "<img src=x onerror=alert(2)>"'],
      'a frame' => ['<iframe src="https://x.test"></iframe>', 'HTML: "<iframe src="https://x.test"></iframe>"'],
      'a style' => ["<style>body { display: none }</style>\n", 'HTML: "<style>body { display: none }</style>"'],
      'a harmless tag' => ['Some <b>bold</b> words.', 'HTML: "<b>"'],
      'a line break' => ['One<br>two', 'HTML: "<br>"'],
      'a comment' => ['Words <!-- hidden --> here.', 'HTML: "<!-- hidden -->"'],
      'markup in a table' => ["| A |\n|---|\n| <span>x</span> |", 'HTML: "<span>"'],
      'an image' => ['![A chart](https://x.test/chart.png)', 'an image: "https://x.test/chart.png"'],
      'an image of the cockpit' => ['![Out](/logout)', 'an image: "/logout"'],
      'a link that runs' => [
        '[Press](javascript:alert(3))',
        'a link to "javascript:alert(3)", and a link goes to an http, an https or a mailto address, or to one inside the cockpit',
      ],
      'a link that runs, in capitals and entities' => [
        '[Press](JaVaScRiPt&colon;alert(3))',
        'a link to "JaVaScRiPt:alert(3)", and a link goes to an http, an https or a mailto address, or to one inside the cockpit',
      ],
      'a link of data' => [
        '[Open](data:text/html;base64,PHNjcmlwdD4=)',
        'a link to "data:text/html;base64,PHNjcmlwdD4=", and a link goes to an http, an https or a mailto address, or to one inside the cockpit',
      ],
      'a link to a file' => [
        '[Open](file:///etc/passwd)',
        'a link to "file:///etc/passwd", and a link goes to an http, an https or a mailto address, or to one inside the cockpit',
      ],
    ];
    $before = $this->everything();
    foreach ($refused as $what => [$content, $found]) {
      $says = sprintf('a page holds text, tables and charts, and this one holds %s. %s', $found, self::EXTENSION);
      self::assertSame([400, $says], self::refusal(fn () => $pages->write($project, 'report', 'T', '', '', $content, $agent)), $what . ', written');
      self::assertSame([400, $says], self::refusal(fn () => $pages->rewrite($id, 1, ['content' => $content], $agent)), $what . ', rewritten');
      $written = $this->tool($agent, 'page_write', ['kind' => 'report', 'title' => 'T', 'content' => $content]);
      self::assertSame([TRUE, $says], [$written['error'], $written['text']], $what . ', through page_write');
      $rewritten = $this->tool($agent, 'page_rewrite', ['id' => $id, 'revision' => 1, 'content' => $content]);
      self::assertSame([TRUE, $says], [$rewritten['error'], $rewritten['text']], $what . ', through page_rewrite');
      self::assertStringContainsString('is an extension: docs/extending.md', $says);
    }
    self::assertSame($before, $this->everything(), 'a refusal saves nothing');
    self::assertFalse(PageContent::safe("java\tscript:alert(1)"), 'a scheme is not hidden behind a character a browser drops');
    self::assertFalse(PageContent::safe(' vbscript:x'));
    foreach (['https://x.test/a', 'http://x.test', 'mailto:a@x.test', '/p/demo/tickets', '#summary'] as $address) {
      self::assertTrue(PageContent::safe($address), $address);
    }

    // The same characters inside code are text: kept, and shown as text.
    $code = "The tag `<script>alert(1)</script>` runs, and so does `<b onclick=\"x()\">`.\n\n```html\n<script>alert(1)</script>\n<img src=x onerror=alert(2)>\n<a href=\"javascript:alert(3)\">Press</a>\n```\n\n[The site](https://x.test/a), [a ticket](/p/demo/tickets), [mail](mailto:a@x.test).";
    $kept = $this->tool($agent, 'page_write', ['kind' => 'report', 'title' => 'How markup reads', 'content' => $code]);
    self::assertFalse($kept['error'], $kept['text']);
    $kept = self::whole($kept['data']['id']);
    self::assertSame($code, $this->row($kept)['content']);
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', '/pages/' . $kept);
    self::assertResponseIsSuccessful();
    $content = $crawler->filter('#page-content');
    self::assertSame('<script>alert(1)</script>', $content->filter('p code')->eq(0)->text(), 'shown as the text it is');
    self::assertStringContainsString('<img src=x onerror=alert(2)>', $content->filter('pre code')->text());
    self::assertCount(0, $content->filter('script, img, [onclick], [onerror], a[href^="javascript:"]'), 'and nothing of it is an element');
    self::assertSame(['https://x.test/a', '/p/demo/tickets', 'mailto:a@x.test'], $content->filter('a')->each(static fn (Crawler $link): ?string => $link->attr('href')));
  }

  /**
   * A row that holds markup all the same is drawn with nothing live.
   */
  public function testRowThatHoldsMarkupAllTheSameDrawsNothingLive(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $id = self::whole($this->cockpit->pages->write($project, 'report', 'Report', '', '', 'Words.', $agent)['id']);
    // Past the rules: straight into the row, as no tool and no page can.
    $slipped = implode("\n\n", [
      '<script>alert(1)</script>',
      'Words <script>alert(2)</script> and <img src=x onerror=alert(3)> here.',
      '<div onclick="alert(4)" onmouseover="alert(5)">Press</div>',
      '<iframe src="javascript:alert(6)"></iframe>',
      '[Press](javascript:alert(7)) and [again](JAVASCRIPT:alert(8)) and [data](data:text/html,<script>alert(9)</script>)',
      '![An image](https://x.test/track.png) and ![one of the cockpit](/logout)',
      "```chart\n{\"type\": \"bar\", \"title\": \"<script>alert(10)</script>\", \"labels\": [\"<img src=x onerror=alert(11)>\"], \"series\": [{\"name\": \"\\\"><script>alert(12)</script>\", \"values\": [1]}]}\n```",
      "```chart\n{\"type\": \"pie\", \"title\": \"<script>alert(13)</script>\"}\n```",
    ]);
    $connection = $this->cockpit->unit->em->getConnection();
    $held = [$slipped, '<script>alert(0)</script>', $id];
    $connection->executeStatement('UPDATE pages SET content = ?, title = ? WHERE id = ?', $held);
    $connection->executeStatement('UPDATE page_versions SET content = ?, title = ? WHERE page_id = ?', $held);
    $this->cockpit->unit->em->clear();

    $this->browser->loginUser($this->member('rae', 'Rae'));
    foreach (['/pages/' . $id, sprintf('/pages/%d/versions/1', $id)] as $path) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      $response = $this->browser->getResponse();
      $html = (string) $response->getContent();
      $content = $crawler->filter('#page-content');
      self::assertCount(1, $content, $path);
      self::assertCount(0, $content->filter('script'), 'no script element');
      self::assertCount(0, $content->filter('iframe, object, embed, style, link, form'));
      self::assertCount(0, $content->filter('img'), 'no image');
      self::assertStringContainsString('An image and one of the cockpit', $content->text(), 'an image is the words that describe it');
      $live = [];
      $content->filter('*')->each(static function (Crawler $element) use (&$live): void {
        $node = $element->getNode(0);
        if (!$node instanceof \DOMElement) {
          return;
        }
        foreach ($node->attributes as $attribute) {
          if (stripos($attribute->name, 'on') === 0 || preg_match('/^\s*(javascript|data|vbscript):/i', $attribute->value) === 1) {
            $live[] = $node->nodeName . ' ' . $attribute->name . '=' . $attribute->value;
          }
        }
      });
      self::assertSame([], $live, 'no element has an on… attribute, and none an address that runs');
      self::assertCount(0, $content->filter('a[href^="javascript:"], a[href^="JAVASCRIPT:"], a[href^="data:"]'), 'no link to a javascript: address');
      self::assertSame(0, preg_match_all('/alert\(\d+\)<\/script>/', $html), 'no script of the content\'s is written out as a script');
      self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html, 'it is shown as the text it is');
      self::assertStringContainsString('&lt;script&gt;alert(10)&lt;/script&gt;', $html, 'a chart\'s words are text too');
      self::assertCount(1, $content->filter('figure.chart'), 'the chart that reads is drawn');
      self::assertStringContainsString('"type": "pie"', $content->filter('pre code')->text(), 'the one that does not is shown as the code it is');
      self::assertCount(0, $crawler->filter('h1 script'));
      self::assertSame('<script>alert(0)</script>', $crawler->filter('h1')->text(), 'a title is text');

      self::assertSame(PageHeaders::policy(), $response->headers->get('Content-Security-Policy'), 'sent with the cockpit\'s policy');
      self::assertStringContainsString("script-src 'self' 'sha256-", (string) $response->headers->get('Content-Security-Policy'));
      self::assertStringNotContainsString("'unsafe-inline' 'sha256", (string) $response->headers->get('Content-Security-Policy'));
      self::assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", (string) $response->headers->get('Content-Security-Policy'), 'which runs no script written into a page');
    }
  }

  /**
   * A chart is drawn from its figures, with the same figures as a table.
   */
  public function testChartIsDrawnFromItsFiguresWithTheFiguresAsTable(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $line = [
      'type' => 'line',
      'title' => 'Open tickets, 2024 to 2026',
      'labels' => [2024, 2025, 2026],
      'series' => [['name' => 'Open', 'values' => [12, -3, 30]]],
    ];
    $content = "## Figures\n\nBefore the chart.\n\n```chart\n" . json_encode(self::BARS) . "\n```\n\nBetween the two.\n\n```chart\n" . json_encode($line, JSON_PRETTY_PRINT) . "\n```\n\nAfter them.";
    $written = $this->tool($agent, 'page_write', [
      'kind' => 'report',
      'title' => 'News in figures',
      'content' => $content,
    ]);
    self::assertFalse($written['error'], $written['text']);

    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', '/pages/1');
    self::assertResponseIsSuccessful();
    $content = $crawler->filter('#page-content');
    self::assertSame(
      ['h2', 'p', 'figure', 'p', 'figure', 'p'],
      $content->children()->each(static fn (Crawler $child): string => $child->nodeName()),
      'each chart is drawn where it stands',
    );
    self::assertCount(0, $content->filter('pre'), 'and its figures are not shown as code');
    $charts = $content->filter('figure.chart');
    self::assertSame(['chart chart--bar', 'chart chart--line'], $charts->each(static fn (Crawler $chart): ?string => $chart->attr('class')));

    // The bar chart: its title, a drawing, and every figure in a table.
    $bars = $charts->eq(0);
    self::assertSame('News published each week', $bars->filter('figcaption')->text());
    $drawing = $bars->filter('svg.chart__drawing');
    self::assertCount(1, $drawing);
    self::assertSame('img', $drawing->attr('role'));
    self::assertSame('News published each week: a bar chart of 2 series over 3 labels. Its figures are in the table under it.', $drawing->attr('aria-label'));
    self::assertCount(6, $drawing->filter('rect.chart__bar'), 'a bar for each figure');
    self::assertCount(3, $drawing->filter('rect.chart__bar.chart__s1'));
    self::assertCount(3, $drawing->filter('rect.chart__bar.chart__s2'));
    self::assertSame(
      ['Published, Week 1: 4 articles', 'Published, Week 2: 7 articles', 'Published, Week 3: 5 articles'],
      $drawing->filter('rect.chart__s1 title')->each(static fn (Crawler $said): string => $said->text()),
    );
    $heights = $drawing->filter('rect.chart__s1')->each(static fn (Crawler $bar): float => (float) $bar->attr('height'));
    self::assertEqualsWithDelta(7 / 4, $heights[1] / $heights[0], 0.01, 'a bar is as tall as its figure');
    self::assertEqualsWithDelta(5 / 4, $heights[2] / $heights[0], 0.01);
    self::assertSame('0', $drawing->filter('rect.chart__s2')->eq(1)->attr('height'), 'and nought has no height');
    self::assertSame(['Week 1', 'Week 2', 'Week 3'], $drawing->filter('text.chart__label')->each(static fn (Crawler $label): string => $label->text()));
    self::assertSame(['0', '2', '4', '6', '8'], $drawing->filter('text.chart__tick')->each(static fn (Crawler $tick): string => $tick->text()));
    self::assertSame(['Published', 'Held back'], $bars->filter('.chart__key li')->each(static fn (Crawler $name): string => $name->text()));
    self::assertSame(['chart__swatch chart__s1', 'chart__swatch chart__s2'], $bars->filter('.chart__key span')->each(static fn (Crawler $swatch): ?string => $swatch->attr('class')));

    $table = $bars->filter('table.chart__figures');
    self::assertCount(1, $table);
    self::assertSame('The figures, in articles', $table->filter('caption')->text());
    self::assertSame(['Published', 'Held back'], $table->filter('thead th[scope=col]')->each(static fn (Crawler $cell): string => $cell->text()), 'a column for each series');
    self::assertSame(
      [['Week 1', '4', '1'], ['Week 2', '7', '0'], ['Week 3', '5', '2.5']],
      $table->filter('tbody tr')->each(static fn (Crawler $row): array => $row->children()->each(static fn (Crawler $cell): string => $cell->text())),
      'a row for each label, with every figure as it was given',
    );
    self::assertSame(['th', 'td', 'td'], $table->filter('tbody tr')->eq(0)->children()->each(static fn (Crawler $cell): string => $cell->nodeName()));

    // The line chart: a line, a dot for each figure, nought on its scale.
    $lines = $charts->eq(1);
    self::assertSame('Open tickets, 2024 to 2026', $lines->filter('figcaption')->text());
    self::assertCount(1, $lines->filter('svg polyline.chart__line.chart__s1'));
    self::assertCount(3, explode(' ', (string) $lines->filter('svg polyline')->attr('points')));
    self::assertCount(3, $lines->filter('svg circle.chart__dot.chart__s1'));
    self::assertSame(['-10', '0', '10', '20', '30'], $lines->filter('svg text.chart__tick')->each(static fn (Crawler $tick): string => $tick->text()));
    self::assertCount(1, $lines->filter('svg line.chart__axis'), 'nought is a line of its own');
    self::assertSame('The figures', $lines->filter('table caption')->text());
    self::assertSame(
      [['2024', '12'], ['2025', '-3'], ['2026', '30']],
      $lines->filter('table tbody tr')->each(static fn (Crawler $row): array => $row->children()->each(static fn (Crawler $cell): string => $cell->text())),
    );

    // A drawing, and nothing that runs.
    self::assertCount(0, $content->filter('script, foreignObject, a, image, use, style, animate, set'));
    foreach ($charts->filter('svg')->each(static fn (Crawler $svg): string => $svg->outerHtml()) as $svg) {
      self::assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=|href\s*=|javascript:/i', $svg);
    }
  }

  /**
   * A block marked `component chart` is drawn as one marked `chart` alone.
   */
  public function testBlockMarkedComponentChartIsDrawnAsOneMarkedChartAlone(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $figures = json_encode(self::BARS);
    $content = "As pages hold it today.\n\n```chart\n" . $figures . "\n```\n\nAnd by the component's name.\n\n```component chart\n" . $figures . "\n```";
    $written = $this->tool($agent, 'page_write', ['kind' => 'report', 'title' => 'Twice', 'content' => $content]);
    self::assertFalse($written['error'], $written['text']);
    self::assertSame($content, $this->row(1)['content'], 'each block is kept as it was written');

    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', '/pages/1');
    self::assertResponseIsSuccessful();
    $drawn = $crawler->filter('#page-content');
    self::assertSame(['p', 'figure', 'p', 'figure'], $drawn->children()->each(static fn (Crawler $child): string => $child->nodeName()));
    $charts = $drawn->filter('figure.chart.chart--bar')->each(static fn (Crawler $chart): string => $chart->outerHtml());
    self::assertCount(2, $charts);
    self::assertSame($charts[0], $charts[1], 'the same figure, drawing and table of figures');
    self::assertCount(6, $drawn->filter('figure')->eq(1)->filter('svg.chart__drawing rect.chart__bar'));
    self::assertCount(3, $drawn->filter('figure')->eq(1)->filter('table.chart__figures tbody tr'));

    // And it is refused in the words a chart is, by its number among them.
    $bad = "```chart\n" . $figures . "\n```\n\n```component chart\n{\"type\": \"pie\"}\n```";
    $refused = $this->tool($agent, 'page_write', ['kind' => 'report', 'title' => 'T', 'content' => $bad]);
    $says = 'chart 2 of the page cannot be drawn: its "type" is "pie", and the cockpit draws "bar" and "line". A page that needs another kind of chart is an extension: docs/extending.md says how. Nothing was saved.';
    self::assertSame([TRUE, $says], [$refused['error'], $refused['text']]);
  }

  /**
   * A drawing names no colour: its classes take the design system's.
   */
  public function testDrawingNamesNoColourAndItsClassesTakeTheDesignSystems(): void {
    $six = self::BARS;
    $six['series'] = [];
    foreach (['One', 'Two', 'Three', 'Four', 'Five', 'Six'] as $at => $name) {
      $six['series'][] = ['name' => $name, 'values' => [$at + 1, $at + 2, $at + 3]];
    }
    $content = self::service(PageContent::class);
    $both = $content->html("```chart\n" . json_encode($six) . "\n```\n\n```chart\n" . json_encode(['type' => 'line'] + $six) . "\n```");
    $crawler = new Crawler('<div id="drawn">' . $both . '</div>');
    self::assertCount(2, $crawler->filter('svg.chart__drawing'));

    // Nothing in a drawing says a colour, a fill, a stroke or a style.
    self::assertSame(0, preg_match('/#[0-9a-f]{3,8}\b|rgb\(|hsl\(|\b(fill|stroke|style|color)\s*=|<style/i', $both), 'the drawing names no colour of its own');
    $classes = [];
    $crawler->filter('svg [class]')->each(static function (Crawler $element) use (&$classes): void {
      foreach (explode(' ', (string) $element->attr('class')) as $class) {
        $classes[$class] = TRUE;
      }
    });
    $series = array_values(array_filter(array_keys($classes), static fn (string $class): bool => str_starts_with($class, 'chart__s')));
    sort($series);
    self::assertSame(['chart__s1', 'chart__s2', 'chart__s3', 'chart__s4', 'chart__s5', 'chart__s6'], $series, 'each series is drawn in a class of its own');
    self::assertCount(0, $crawler->filter('svg rect:not([class*="chart__s"]), svg polyline:not([class*="chart__s"]), svg circle:not([class*="chart__s"])'));

    // The chart's stylesheet, in the chart's folder, gives each class one of
    // the design system's variables, and each of those has a value for the
    // light theme and one for the dark in the cockpit's own stylesheet.
    $own = (string) file_get_contents(dirname(__DIR__) . '/public/cockpit.css');
    self::assertStringNotContainsString('.chart__', $own, 'the chart\'s styles are in the chart\'s folder and nowhere else');
    $css = $own . (string) file_get_contents(dirname(__DIR__) . '/src/Component/Chart/chart.css');
    $variables = [];
    foreach ($series as $class) {
      self::assertSame(1, preg_match('/^\.' . $class . ' \{ --chart-colour: var\((--ck-[a-z-]+)\); \}$/m', $css, $found), $class . ' takes its colour from a variable');
      $variables[$class] = $found[1];
      self::assertSame(
        1,
        preg_match('/^\s*' . preg_quote($found[1], '/') . ': light-dark\(#[0-9a-f]{3,8}, #[0-9a-f]{3,8}\);$/m', $css),
        $found[1] . ' has a light value and a dark one',
      );
    }
    self::assertCount(6, array_unique($variables), 'six series, six colours');
    $rules = [
      '.chart__bar, .chart__dot { fill: var(--chart-colour); }',
      '.chart__line { fill: none; stroke: var(--chart-colour);',
      '.chart__swatch {',
    ];
    foreach ($rules as $rule) {
      self::assertStringContainsString($rule, $css);
    }
    // Its lines and its words take the page's own colours, by variable too.
    foreach (['chart__grid', 'chart__axis', 'chart__tick'] as $class) {
      self::assertArrayHasKey($class, $classes);
      self::assertSame(1, preg_match('/^\.' . $class . '\b[^{]*\{[^}]*\b(stroke|fill): var\(--ck-[a-z-]+\)/m', $css), $class);
    }
    foreach (['--ck-border-table', '--ck-border-table-header', '--ck-text-light'] as $variable) {
      self::assertSame(1, preg_match('/^\s*' . $variable . ': light-dark\(/m', $css), $variable);
    }
  }

  /**
   * A chart that cannot be drawn is refused, by its number, with the reason.
   */
  public function testChartThatCannotBeDrawnIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $pages = $this->cockpit->pages;
    $id = self::whole($pages->write($project, 'report', 'Report', '', '', self::REPORT, $agent)['id']);
    $chart = static fn (mixed $figures): string => "```chart\n" . (is_string($figures) ? $figures : json_encode($figures)) . "\n```";
    $good = $chart(self::BARS);
    $with = static fn (array $change): array => $change + self::BARS;
    $long = array_map(static fn (int $n): string => 'L' . $n, range(1, 61));
    $seven = array_map(static fn (int $n): array => ['name' => 'S' . $n, 'values' => [1, 2, 3]], range(1, 7));

    $notJson = 'its figures are not JSON: an object with "type", "title", "labels" and "series".';
    $noTitle = 'it needs a "title", one line of at most 120 characters.';
    $noSeries = 'it needs "series": a list of 1 to 6, each a "name" and its "values".';
    $refused = [
      'figures that are not JSON' => [$chart('type: bar'), 1, $notJson],
      'a list of figures' => [$chart([1, 2, 3]), 1, $notJson],
      'a kind the cockpit does not draw' => [
        $good . "\n\n" . $chart($with(['type' => 'pie'])),
        2,
        'its "type" is "pie", and the cockpit draws "bar" and "line". A page that needs another kind of chart is an extension: docs/extending.md says how.',
      ],
      'no kind' => [
        $chart(array_diff_key(self::BARS, ['type' => 1])),
        1,
        'its "type" is null, and the cockpit draws "bar" and "line". A page that needs another kind of chart is an extension: docs/extending.md says how.',
      ],
      'no title' => [$chart(array_diff_key(self::BARS, ['title' => 1])), 1, $noTitle],
      'a title of spaces' => [$chart($with(['title' => '  '])), 1, $noTitle],
      'no label' => [$chart($with(['labels' => []])), 1, 'it needs "labels": a list of 1 to 60.'],
      'too many labels' => [$chart($with(['labels' => $long])), 1, 'it needs "labels": a list of 1 to 60.'],
      'no series' => [$good . "\n\n" . $good . "\n\n" . $chart($with(['series' => []])), 3, $noSeries],
      'too many series' => [$chart($with(['series' => $seven])), 1, $noSeries],
      'a series with no name' => [
        $chart($with(['series' => [['values' => [1, 2, 3]]]])),
        1,
        'series 1 is not a "name" of at most 60 characters and its "values", and nothing else.',
      ],
      'a series that asks for a colour' => [
        $chart($with(['series' => [['name' => 'A', 'values' => [1, 2, 3], 'color' => 'red']]])),
        1,
        'series 1 is not a "name" of at most 60 characters and its "values", and nothing else.',
      ],
      'too few numbers' => [
        $chart($with(['series' => [['name' => 'Short', 'values' => [1, 2]]]])),
        1,
        'the series "Short" has 2 values for 3 labels: it needs one number for each label.',
      ],
      'too many numbers' => [
        $chart($with(['series' => [['name' => 'Long', 'values' => [1, 2, 3, 4]]]])),
        1,
        'the series "Long" has 4 values for 3 labels: it needs one number for each label.',
      ],
      'a figure that is words' => [
        $chart($with(['series' => [['name' => 'Words', 'values' => [1, 'two', 3]]]])),
        1,
        'the series "Words" holds "two", which is not a number the cockpit draws: every figure is a number.',
      ],
      'a figure that is a number in words' => [
        $chart($with(['series' => [['name' => 'Typed', 'values' => [1, '2', 3]]]])),
        1,
        'the series "Typed" holds "2", which is not a number the cockpit draws: every figure is a number.',
      ],
      'a figure that is missing' => [
        $chart($with(['series' => [['name' => 'Gap', 'values' => [1, NULL, 3]]]])),
        1,
        'the series "Gap" holds null, which is not a number the cockpit draws: every figure is a number.',
      ],
      'something a chart does not take' => [
        $chart($with(['onclick' => 'alert(1)'])),
        1,
        'it has "onclick", which a chart does not take: "type", "title", "labels", "series" and "unit" are all.',
      ],
    ];
    $before = $this->everything();
    foreach ($refused as $what => [$content, $number, $why]) {
      $says = sprintf('chart %d of the page cannot be drawn: %s Nothing was saved.', $number, $why);
      $written = $this->tool($agent, 'page_write', [
        'kind' => 'report',
        'title' => 'T',
        'content' => "Words.\n\n" . $content,
      ]);
      self::assertSame([TRUE, $says], [$written['error'], $written['text']], $what . ', through page_write');
      $again = ['id' => $id, 'revision' => 1, 'content' => "Words.\n\n" . $content];
      $rewritten = $this->tool($agent, 'page_rewrite', $again);
      self::assertSame([TRUE, $says], [$rewritten['error'], $rewritten['text']], $what . ', through page_rewrite');
    }
    $many = implode("\n\n", array_fill(0, 21, $good));
    $says = 'component block 21 of the page is one too many: a page has at most 20 components, charts among them. Nothing was saved.';
    self::assertSame([400, $says], self::refusal(fn () => $pages->write($project, 'report', 'T', '', '', $many, $agent)));
    self::assertSame([400, $says], self::refusal(fn () => $pages->rewrite($id, 1, ['content' => $many], $agent)));
    self::assertSame($before, $this->everything(), 'a refusal saves nothing');

    // As many as a page may have, and as many labels and series, are kept.
    $six = array_map(static fn (array $line): array => ['values' => range(1, 60)] + $line, array_slice($seven, 0, 6));
    $sixty = $with(['labels' => array_slice($long, 0, 60), 'series' => $six]);
    $full = implode("\n\n", array_fill(0, 19, $good)) . "\n\n" . $chart($sixty);
    $kept = $this->tool($agent, 'page_write', ['kind' => 'report', 'title' => 'Full', 'content' => $full]);
    self::assertFalse($kept['error'], $kept['text']);
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', '/pages/' . self::whole($kept['data']['id']));
    self::assertCount(20, $crawler->filter('#page-content figure.chart'));
    self::assertCount(360, $crawler->filter('#page-content figure.chart')->eq(19)->filter('rect.chart__bar'));
    self::assertCount(60, $crawler->filter('#page-content figure.chart')->eq(19)->filter('tbody tr'));
  }

  /**
   * A page is its project's and no other's; one of none is all's.
   */
  public function testPageIsReachedByItsProjectAndNoOther(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $inOne = $this->agent($one, 'agent-one');
    $inTwo = $this->agent($two, 'agent-two');
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae', 'one');
    $admin = $this->person('chad', 'Chad', TRUE);
    $nobody = $this->person('ann', 'Ann');
    $pages = $this->cockpit->pages;
    $ofOne = self::whole($pages->write($one, 'report', 'Of one', '', '', 'Of one.', $inOne)['id']);
    $ofTwo = self::whole($pages->write($two, 'report', 'Of two', '', '', 'Of two.', $inTwo)['id']);
    $ofAll = self::whole($pages->write(NULL, 'report', 'Of all', '', '', 'Of all.', $desk)['id']);

    $titles = static fn (array $latest): array => array_column($latest, 'title');
    self::assertSame(['Of all', 'Of one'], $titles($pages->latest($inOne)));
    self::assertSame(['Of all', 'Of one'], $titles($pages->latest($rae)));
    self::assertSame(['Of all', 'Of two'], $titles($pages->latest($inTwo)));
    self::assertSame(['Of all', 'Of two', 'Of one'], $titles($pages->latest($desk)), 'the newest written first');
    self::assertSame(['Of all', 'Of two', 'Of one'], $titles($pages->latest($admin)));
    self::assertSame(['Of all', 'Of two'], $titles($pages->latest($admin, $two)));
    self::assertSame(['Of all'], $titles($pages->latest($nobody)), 'someone in no project reaches those of every project');
    self::assertSame([404, 'no such project.'], self::refusal(fn () => $pages->latest($rae, $two)));
    self::assertSame('Of all.', $pages->get($ofAll, $inOne)['content']);
    self::assertSame('Of two.', $pages->get($ofTwo, $desk)['content']);
    self::assertSame(2, $pages->rewrite($ofAll, 1, ['content' => 'Of all, by one.'], $inOne)['revision'], 'one of no project is rewritten by everyone');
    self::assertSame(2, $pages->rewrite($ofOne, 1, ['content' => 'Of one, by the desk.'], $desk)['revision']);

    // Another project's reads as one that is not there does.
    $before = $this->everything();
    self::assertSame([404, 'no page 999.'], self::refusal(fn () => $pages->get(999, $rae)));
    $missing = [404, sprintf('no page %d.', $ofTwo)];
    foreach (['an agent' => $inOne, 'a person' => $rae, 'someone in no project' => $nobody] as $who => $by) {
      self::assertSame($missing, self::refusal(fn () => $pages->get($ofTwo, $by)), $who . ' reading');
      self::assertSame($missing, self::refusal(fn () => $pages->get($ofTwo, $by, 1)), $who . ' reading a version');
      self::assertSame($missing, self::refusal(fn () => $pages->rewrite($ofTwo, 1, ['content' => 'Slipped in.'], $by)), $who . ' rewriting');
    }
    self::assertSame($missing, self::refusal(fn () => $pages->remove($ofTwo, $rae)));
    self::assertSame(404, self::refusal(fn () => $pages->write($two, 'report', 'Slipped in', '', '', 'Words.', $rae))[0], 'nor is one written into it');
    $slipped = ['id' => $ofTwo, 'revision' => 1, 'content' => 'Slipped in.'];
    foreach (['page_get' => ['id' => $ofTwo], 'page_rewrite' => $slipped] as $tool => $arguments) {
      $answer = $this->tool($inOne, $tool, $arguments);
      self::assertSame([TRUE, $missing[1]], [$answer['error'], $answer['text']], $tool);
    }
    self::assertSame([$ofAll, $ofOne], array_column((array) $this->tool($inOne, 'page_list')['data']['pages'], 'id'));
    self::assertSame($before, $this->everything());

    // At the cockpit's addresses too: Rae is in one, and not in two.
    $this->browser->loginUser($rae);
    $crawler = $this->browser->request('GET', '/pages');
    self::assertSame(['Of all', 'Of one'], $crawler->filter('#pages tbody td:first-child a')->each(static fn (Crawler $link): string => $link->text()));
    foreach (['', '/versions/1', '/remove'] as $under) {
      $this->browser->request('GET', '/pages/' . $ofTwo . $under);
      self::assertResponseStatusCodeSame(404, 'another project\'s' . $under);
    }
    $token = (string) $this->browser->request('GET', '/pages/' . $ofOne . '/remove')->filter('form#remove input[name=_token]')->attr('value');
    $this->browser->request('POST', '/pages/' . $ofTwo . '/remove', ['_token' => $token, 'reason' => 'From outside.']);
    self::assertResponseStatusCodeSame(404);
    self::assertSame($before, $this->everything());

    // A removed page is there for nobody.
    // The requests above left the entities this test held behind.
    $rae = $this->cockpit->unit->em->find(User::class, $rae->id);
    $admin = $this->cockpit->unit->em->find(User::class, $admin->id);
    self::assertNotNull($rae);
    self::assertNotNull($admin);
    $pages->remove($ofOne, $rae, 'Done with.');
    $gone = [404, sprintf('no page %d.', $ofOne)];
    self::assertSame($gone, self::refusal(fn () => $pages->get($ofOne, $admin)));
    self::assertSame($gone, self::refusal(fn () => $pages->rewrite($ofOne, 2, ['content' => 'After.'], $desk)));
    $before = $this->everything();
    foreach (['', '/versions/1', '/remove'] as $under) {
      $this->browser->request('GET', '/pages/' . $ofOne . $under);
      self::assertResponseStatusCodeSame(404, 'a removed page\'s' . $under);
    }
    self::assertSame($before, $this->everything());

    // A removed project's are there for nobody, an admin included.
    $admin = $this->cockpit->unit->em->find(User::class, $admin->id);
    self::assertNotNull($admin);
    $this->cockpit->projects->remove('two', $admin, 'Closed.');
    self::assertSame($missing, self::refusal(fn () => $pages->get($ofTwo, $admin)));
    self::assertSame(['Of all'], $titles($pages->latest($admin)));
    $this->browser->loginUser($admin);
    $this->browser->request('GET', '/pages/' . $ofTwo);
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * Every seat has the page tools: list, read, components, write, rewrite.
   */
  public function testEachSeatListsReadsWritesAndRewrites(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();

    foreach ([$desk, $agent] as $seat) {
      $tools = $this->tools($seat);
      $ours = array_values(array_filter(array_keys($tools), static fn (int|string $name): bool => str_starts_with((string) $name, 'page_')));
      self::assertSame(['page_list', 'page_get', 'page_components', 'page_write', 'page_rewrite'], $ours, $seat->role);
      self::assertSame([TRUE, TRUE, TRUE, FALSE, FALSE], array_map(static fn (string $name): mixed => self::dig($tools[$name], 'annotations', 'readOnlyHint'), $ours));
      self::assertSame(['kind', 'title', 'content'], self::dig($tools['page_write'], 'inputSchema', 'required'));
      self::assertSame(['id', 'revision'], self::dig($tools['page_rewrite'], 'inputSchema', 'required'));
      self::assertSame(['id'], self::dig($tools['page_get'], 'inputSchema', 'required'));
      self::assertSame(['kind', 'title', 'summary', 'source', 'content', 'project'], array_keys((array) self::dig($tools['page_write'], 'inputSchema', 'properties')));
      self::assertSame(['id', 'revision', 'title', 'kind', 'summary', 'source', 'content'], array_keys((array) self::dig($tools['page_rewrite'], 'inputSchema', 'properties')));
      self::assertSame(['project', 'kind', 'limit'], array_keys((array) self::dig($tools['page_list'], 'inputSchema', 'properties')));
      foreach (['page_write', 'page_rewrite'] as $writes) {
        self::assertStringContainsString('Never put a secret or a token in one.', self::words(self::dig($tools[$writes], 'description')));
      }
      self::assertStringContainsString('docs/extending.md', self::words(self::dig($tools['page_write'], 'description')));
    }
    self::assertSame(['pages' => []], $this->tool($agent, 'page_list')['data']);

    $first = $this->tool($agent, 'page_write', [
      'kind' => 'report',
      'title' => 'News this month',
      'content' => self::REPORT,
    ]);
    self::assertFalse($first['error'], $first['text']);
    $wide = $this->tool($desk, 'page_write', ['kind' => 'report', 'title' => 'For all', 'content' => 'Words.']);
    self::assertSame([2, NULL, 'desk'], self::pick($wide['data'], 'id', 'project', 'author'), 'a manager of every project writes one for every project');

    $list = (array) $this->tool($agent, 'page_list')['data']['pages'];
    self::assertSame([
      [2, 'For all', NULL, '/pages/2', 1],
      [1, 'News this month', 'demo', '/pages/1', 1],
    ], array_map(static fn (mixed $page): array => self::pick($page, 'id', 'title', 'project', 'path', 'revision'), $list));
    foreach ($list as $page) {
      self::assertArrayNotHasKey('content', (array) $page, 'a list holds no content');
    }
    self::assertSame([2], array_column((array) $this->tool($agent, 'page_list', ['limit' => 1])['data']['pages'], 'id'));
    self::assertCount(2, (array) $this->tool($desk, 'page_list', ['project' => 'demo'])['data']['pages']);

    $read = $this->tool($agent, 'page_get', ['id' => 1])['data'];
    self::assertSame(['News this month', self::REPORT, 1, '/pages/1'], self::pick($read, 'title', 'content', 'revision', 'path'));
    $shorter = ['id' => 1, 'revision' => $read['revision'], 'content' => 'Shorter.'];
    $rewritten = $this->tool($desk, 'page_rewrite', $shorter);
    self::assertFalse($rewritten['error'], $rewritten['text']);
    self::assertSame([2, 'News this month', 'agent', 'desk'], self::pick($rewritten['data'], 'revision', 'title', 'author', 'updated_by'));
    self::assertSame(['Shorter.', 'desk'], self::pick($this->row(1), 'content', 'updated_by'));
  }

  /**
   * A tool is refused in the rule's own words, and no tool removes one.
   */
  public function testToolsRefuseAsTheRulesDoAndNoToolRemoves(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $agent = $this->agent($one, 'agent-one');
    $other = $this->agent($two, 'agent-two');
    $desk = $this->manager();
    $pages = $this->cockpit->pages;
    $id = self::whole($pages->write($one, 'report', 'Report', '', '', self::REPORT, $agent)['id']);
    $theirs = self::whole($pages->write($two, 'report', 'Theirs', '', '', 'Words.', $other)['id']);
    $pages->rewrite($id, 1, ['content' => 'The desk\'s words.'], $desk);

    $stale = ['id' => $id, 'revision' => 1, 'content' => 'The agent\'s words.'];
    $asks = [
      'a revision that was rewritten since' => ['page_rewrite', $stale],
      'an empty title' => ['page_rewrite', ['id' => $id, 'revision' => 2, 'title' => ' ']],
      'empty content' => ['page_rewrite', ['id' => $id, 'revision' => 2, 'content' => ' ']],
      'a title too long' => ['page_write', ['kind' => 'report', 'title' => str_repeat('t', 121), 'content' => 'Words.']],
      'markup' => ['page_write', ['kind' => 'report', 'title' => 'T', 'content' => '<script>alert(1)</script>']],
      'a version it never had' => ['page_get', ['id' => $id, 'revision' => 7]],
      'reading another project\'s' => ['page_get', ['id' => $theirs]],
      'rewriting another project\'s' => ['page_rewrite', ['id' => $theirs, 'revision' => 1, 'content' => 'Slipped in.']],
      'writing into another project' => [
        'page_write',
        ['kind' => 'report', 'project' => 'two', 'title' => 'T', 'content' => 'Words.'],
      ],
      'listing another project\'s' => ['page_list', ['project' => 'two']],
      'one that is not there' => ['page_get', ['id' => 999]],
    ];
    $rules = [
      'a revision that was rewritten since' => fn () => $pages->rewrite($id, 1, ['content' => 'The agent\'s words.'], $agent),
      'an empty title' => fn () => $pages->rewrite($id, 2, ['title' => ' '], $agent),
      'empty content' => fn () => $pages->rewrite($id, 2, ['content' => ' '], $agent),
      'a title too long' => fn () => $pages->write($one, 'report', str_repeat('t', 121), '', '', 'Words.', $agent),
      'markup' => fn () => $pages->write($one, 'report', 'T', '', '', '<script>alert(1)</script>', $agent),
      'a version it never had' => fn () => $pages->get($id, $agent, 7),
      'reading another project\'s' => fn () => $pages->get($theirs, $agent),
      'rewriting another project\'s' => fn () => $pages->rewrite($theirs, 1, ['content' => 'Slipped in.'], $agent),
      'writing into another project' => NULL,
      'listing another project\'s' => NULL,
      'one that is not there' => fn () => $pages->get(999, $agent),
    ];
    $before = $this->everything();
    foreach ($asks as $what => [$tool, $arguments]) {
      $answer = $this->tool($agent, $tool, $arguments);
      self::assertTrue($answer['error'], $what . ' is refused');
      $rule = $rules[$what];
      if ($rule !== NULL) {
        $says = self::refusal($rule)[1];
        self::assertNotSame('', $says, $what);
        self::assertSame($says, $answer['text'], $what . ' is refused in the rule\'s own words');
      }
      else {
        self::assertStringContainsString('is not in the project two', $answer['text'], $what);
      }
    }
    self::assertSame('this needs "content".', $this->tool($agent, 'page_write', ['kind' => 'report', 'title' => 'T'])['text']);
    self::assertSame('this needs "title".', $this->tool($agent, 'page_write', [
      'kind' => 'report',
      'content' => 'Words.',
    ])['text']);
    $unread = $this->tool($agent, 'page_rewrite', ['id' => $id, 'content' => 'B']);
    self::assertSame('this needs "revision", a whole number.', $unread['text']);
    self::assertSame('this needs "id", a whole number.', $this->tool($agent, 'page_get')['text']);
    self::assertSame($before, $this->everything(), 'a refused tool changes nothing');

    // No tool removes one, in either seat.
    foreach ([$desk, $agent] as $seat) {
      foreach (array_keys($this->tools($seat)) as $name) {
        self::assertDoesNotMatchRegularExpression('/page_(remove|delete|erase|hide|drop)/', (string) $name);
      }
      $called = self::service(Server::class)->handle([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'page_remove', 'arguments' => ['id' => $id]],
      ], $seat);
      self::assertSame(-32602, self::dig($called, 'error', 'code'), 'there is no such tool');
    }
    self::assertSame($before, $this->everything());
  }

  /**
   * A person removes one: it is hidden and kept; a seat is refused.
   */
  public function testPersonRemovesPageAndSeatIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $pages = $this->cockpit->pages;
    $older = self::whole($pages->write($project, 'report', 'Older', '', '', 'Words.', $agent)['id']);
    $id = self::whole($pages->write($project, 'report', 'News this month', '', '', self::REPORT, $agent)['id']);
    $pages->rewrite($id, 1, ['content' => 'Rewritten.'], $agent);

    $before = $this->everything();
    foreach ([$agent, $desk] as $seat) {
      self::assertSame([403, Removals::A_PERSONS], self::refusal(fn () => $pages->remove($id, $seat)), $seat->role . ' removing');
    }
    self::assertSame($before, $this->everything());
    self::assertSame(0, $this->rows('removals'));

    // The page asks once more, and the form on it removes.
    $this->browser->loginUser($rae);
    $crawler = $this->browser->request('GET', '/pages/' . $id);
    self::assertCount(1, $crawler->filter(sprintf('.page-actions a[href="/pages/%d/remove"]', $id)));
    self::assertCount(0, $crawler->filter('main form'), 'the page holds no form that removes');
    $crawler = $this->browser->request('GET', '/pages/' . $id . '/remove');
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('The page as it stands, every earlier version of it, and who wrote each, are kept.', $crawler->filter('main')->text());
    self::assertSame($before, $this->everything(), 'asking removes nothing');
    $this->browser->submit($crawler->filter('form#remove button[type=submit]')->form(['reason' => 'Asked twice.']));
    self::assertResponseRedirects('/pages');

    self::assertSame([$older], array_column($pages->latest($agent), 'id'));
    $missing = [404, sprintf('no page %d.', $id)];
    self::assertSame($missing, self::refusal(fn () => $pages->get($id, $rae)));
    self::assertSame($missing, self::refusal(fn () => $pages->rewrite($id, 2, ['content' => 'After.'], $agent)));
    self::assertSame($missing, self::refusal(fn () => $pages->remove($id, $rae)), 'it is removed once');
    $row = $this->row($id);
    self::assertSame(['News this month', 'Rewritten.', 'Rae'], self::pick($row, 'title', 'content', 'removed_by'), 'the row is kept');
    self::assertNotNull($row['removed_at']);
    self::assertEquals([[1, self::REPORT], [2, 'Rewritten.']], array_map(static fn (array $version): array => self::pick($version, 'revision', 'content'), $this->versions($id)), 'and so are its versions');
    $line = $this->cockpit->unit->em->getConnection()->fetchAssociative('SELECT kind, name, title, project_slug, actor, reason, note FROM removals');
    self::assertSame(['page', (string) $id, 'News this month', 'demo', 'Rae', 'Asked twice.', 'at revision 2'], array_values((array) $line));

    $gone = $this->tool($agent, 'page_get', ['id' => $id]);
    self::assertSame([TRUE, $missing[1]], [$gone['error'], $gone['text']]);
    $gone = $this->tool($agent, 'page_get', ['id' => $id, 'revision' => 1]);
    self::assertSame([TRUE, $missing[1]], [$gone['error'], $gone['text']]);
    self::assertSame([$older], array_column((array) $this->tool($agent, 'page_list')['data']['pages'], 'id'));
    foreach (['', '/versions/1', '/remove'] as $under) {
      $this->browser->request('GET', '/pages/' . $id . $under);
      self::assertResponseStatusCodeSame(404);
    }
    $crawler = $this->browser->request('GET', '/pages');
    self::assertSame(['Older'], $crawler->filter('#pages tbody td:first-child a')->each(static fn (Crawler $link): string => $link->text()));
    $crawler = $this->browser->request('GET', '/activity?log=removed');
    self::assertStringContainsString(sprintf('removed the page %d News this month', $id), $crawler->filter('#removed .timeline__item')->text());
    self::assertStringContainsString('Asked twice.', $crawler->filter('#removed .timeline__item')->text());
  }

  /**
   * Turned off, there is no address, no link and no tool; the rows are kept.
   */
  public function testTurnedOffThereIsNoAddressLinkOrToolAndRowsAreKept(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $this->cockpit->pages->write($project, 'report', 'News this month', '', '', self::REPORT, $agent);
    self::assertTrue($this->cockpit->pages->on(), 'they are on unless they are turned off');
    $before = $this->everything();

    $was = [$_SERVER['COCKPIT_PAGES'] ?? NULL, $_ENV['COCKPIT_PAGES'] ?? NULL];
    try {
      self::ensureKernelShutdown();
      $_SERVER['COCKPIT_PAGES'] = $_ENV['COCKPIT_PAGES'] = '0';
      $browser = static::createClient();
      $browser->loginUser($rae);
      self::assertFalse(self::service(Pages::class)->on());
      // The addresses scratchpads and research had are gone with them.
      foreach ([...self::ADDRESSES, '/pages/99', ...self::OLD_ADDRESSES] as $path) {
        $browser->request('GET', $path);
        self::assertSame(404, $browser->getResponse()->getStatusCode(), $path . ' is not found');
      }
      foreach (['/pages/new', '/pages/1/edit'] as $path) {
        $browser->request('POST', $path, ['title' => 'T', 'kind' => 'note', 'content' => 'Words.', 'revision' => '1']);
        self::assertSame(404, $browser->getResponse()->getStatusCode(), 'POST ' . $path . ' is not found');
      }
      $token = (string) $browser->request('GET', '/todo/new')->filter('input[name=_token]')->attr('value');
      $browser->request('POST', '/pages/1/remove', ['_token' => $token, 'reason' => 'x']);
      self::assertSame(404, $browser->getResponse()->getStatusCode(), 'POST /pages/1/remove is not found');
      $crawler = $browser->request('GET', '/');
      self::assertSame(200, $browser->getResponse()->getStatusCode());
      $links = $crawler->filter('.masthead > .topbar .nav__label')->each(static fn (Crawler $label): string => $label->text());
      self::assertSame(['Dashboard', 'Questions', 'Agents', 'Activity', 'To-do', 'Vault'], array_slice($links, 0, 6), 'the bar has no Pages link');
      self::assertCount(0, $crawler->filter('a[href^="/pages"]'));
      foreach ([$desk, $agent] as $seat) {
        $names = array_keys($this->tools($seat));
        self::assertContains('todo_add', $names, 'the other tools are there');
        self::assertSame([], array_values(array_filter($names, static fn (int|string $name): bool => str_starts_with((string) $name, 'page_'))), $seat->role . ' is listed no page tool');
        foreach (['page_list', 'page_get', 'page_components', 'page_write', 'page_rewrite'] as $tool) {
          $called = self::service(Server::class)->handle([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
              'name' => $tool,
              'arguments' => ['id' => 1, 'revision' => 1, 'title' => 'T', 'content' => 'Words.'],
            ],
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
      $_SERVER['COCKPIT_PAGES'] = $_ENV['COCKPIT_PAGES'] = '1';
      $browser = static::createClient();
      $browser->loginUser($rae);
      $crawler = $browser->request('GET', '/pages/1');
      self::assertSame(200, $browser->getResponse()->getStatusCode());
      self::assertSame('News this month', $crawler->filter('h1')->text());
      self::assertSame('Summary', $crawler->filter('#page-content h2')->text());
      self::assertContains('Pages', $crawler->filter('.masthead > .topbar .nav__label')->each(static fn (Crawler $label): string => $label->text()));
      self::assertContains('page_write', array_keys($this->tools($agent)));
      $this->cockpit = self::service(Cockpit::class);
      self::assertSame($before, $this->everything(), 'the rows are as they were, through off and on');
    }
    finally {
      unset($_SERVER['COCKPIT_PAGES'], $_ENV['COCKPIT_PAGES']);
      if ($was[0] !== NULL) {
        $_SERVER['COCKPIT_PAGES'] = $was[0];
      }
      if ($was[1] !== NULL) {
        $_ENV['COCKPIT_PAGES'] = $was[1];
      }
    }
  }

  /**
   * Pages is in the cockpit's bar, and marked at each of its addresses.
   */
  public function testPagesIsInTheBarAndMarkedAtItsAddresses(): void {
    $project = $this->project();
    $this->cockpit->pages->write($project, 'report', 'News this month', '', '', self::REPORT, $this->agent($project));
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/');
    $links = $crawler->filter('.masthead > .topbar .nav__label')->each(static fn (Crawler $label): string => $label->text());
    self::assertSame(['Dashboard', 'Questions', 'Agents', 'Activity', 'Pages', 'To-do'], array_slice($links, 0, 6));
    $link = $crawler->filter('.topbar .nav__link')->eq(4);
    self::assertSame('/pages', $link->attr('href'));
    self::assertCount(1, $link->filter('svg.icon--pages'), 'its icon is its own');
    self::assertCount(1, $crawler->filter('.masthead svg.icon--pages'), 'and no other entry has it');
    self::assertCount(0, $crawler->filter('.masthead svg.icon--default'), 'the template has a drawing for it');
    self::assertSame(['Dashboard'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn (Crawler $link): string => trim($link->text())));
    foreach (self::ADDRESSES as $path) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      self::assertSame(['Pages'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn (Crawler $link): string => trim($link->text())), $path);
    }
  }

  /**
   * The remove form without its token changes nothing; a stranger signs in.
   */
  public function testRemoveFormNeedsItsTokenAndAddressesNeedPerson(): void {
    $project = $this->project();
    $this->cockpit->pages->write($project, 'report', 'News this month', '', '', self::REPORT, $this->agent($project));
    $rae = $this->member('rae', 'Rae');

    $before = $this->everything();
    foreach ([...self::ADDRESSES, '/pages/99'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseRedirects('/login', NULL, $path . ' for a stranger');
    }
    $this->browser->request('POST', '/pages/1/remove', ['reason' => 'x']);
    self::assertResponseRedirects('/login', NULL, 'POST /pages/1/remove for a stranger');
    self::assertSame($before, $this->everything());

    $this->browser->loginUser($rae);
    $token = (string) $this->browser->request('GET', '/pages/1/remove')->filter('form#remove input[name=_token]')->attr('value');
    $other = (string) $this->browser->request('GET', '/todo/new')->filter('input[name=_token]')->attr('value');
    self::assertNotSame('', $token);
    self::assertNotSame($token, $other);
    foreach (['none' => NULL, 'forged' => bin2hex(random_bytes(8)), 'another form\'s' => $other] as $what => $sent) {
      $fields = $sent === NULL ? ['reason' => 'x'] : ['reason' => 'x', '_token' => $sent];
      $this->browser->request('POST', '/pages/1/remove', $fields);
      self::assertResponseStatusCodeSame(403, sprintf('with %s token', $what));
      self::assertSame($before, $this->everything(), sprintf('with %s token nothing changes', $what));
    }
    foreach (['/pages', '/pages/1', '/pages/1/versions/1'] as $path) {
      $this->browser->request('POST', $path, ['_token' => $token, 'title' => 'T', 'content' => 'Words.']);
      self::assertResponseStatusCodeSame(405, $path . ' takes no form');
    }
    self::assertSame($before, $this->everything());

    // With its own token it does its work: the refusals are the token's.
    $this->browser->request('POST', '/pages/1/remove', ['reason' => 'x', '_token' => $token]);
    self::assertResponseRedirects('/pages');
    self::assertNotNull($this->row(1)['removed_at']);
  }

  /**
   * The list shows every kind, is narrowed to one, and knows no other kind.
   */
  public function testListIsOfEveryKindAndIsNarrowedToOne(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $pages = $this->cockpit->pages;
    $pages->write($project, 'note', 'Where the pager stands', 'One check of the pager fails.', 'The run of TICKET-1', 'Words.', $agent);
    $pages->write($project, 'research', 'Which crop', '', 'Read today', "## The question asked\n\n4:3 or 16:9?", $agent);
    $pages->write(NULL, 'report', 'News this month', 'Sixteen articles.', '', self::REPORT, $this->manager());
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $lines = static fn (Crawler $page): array => $page->filter('#pages tbody tr')->each(static fn (Crawler $line): array => [
      $line->filter('td a')->text(),
      $line->filter('td')->eq(1)->text(),
      $line->filter('.page__summary')->count() === 1 ? $line->filter('.page__summary')->text() : '',
    ]);

    $crawler = $this->browser->request('GET', '/pages');
    self::assertResponseIsSuccessful();
    self::assertSame([
      ['News this month', 'Report', 'Sixteen articles.'],
      ['Which crop', 'Research', ''],
      ['Where the pager stands', 'Note', 'One check of the pager fails.'],
    ], $lines($crawler), 'every kind, the newest written first, each with its kind and its summary');
    $tabs = $crawler->filter('#page-kinds a')->each(static fn (Crawler $tab): array => [
      $tab->text(),
      $tab->attr('href'),
    ]);
    self::assertSame([
      ['All', '/pages'],
      ['Note', '/pages?kind=note'],
      ['Research', '/pages?kind=research'],
      ['Report', '/pages?kind=report'],
    ], $tabs);
    self::assertSame('All', $crawler->filter('#page-kinds [aria-current="page"]')->text());

    $only = [
      'note' => [['Where the pager stands', 'Note', 'One check of the pager fails.']],
      'research' => [['Which crop', 'Research', '']],
      'report' => [['News this month', 'Report', 'Sixteen articles.']],
    ];
    foreach ($only as $kind => $shown) {
      $crawler = $this->browser->request('GET', '/pages?kind=' . $kind);
      self::assertResponseIsSuccessful();
      self::assertSame($shown, $lines($crawler), $kind);
      self::assertSame(Pages::KINDS[$kind], $crawler->filter('#page-kinds [aria-current="page"]')->text());
      self::assertSame('/pages/new?kind=' . $kind, $crawler->filter('a.btn--primary')->attr('href'), 'a new one starts as that kind');
    }
    foreach (['scratchpad', 'Note', 'page', 'x'] as $none) {
      $this->browser->request('GET', '/pages?kind=' . $none);
      self::assertResponseStatusCodeSame(404, $none . ' is no kind of page');
      $this->browser->request('GET', '/pages/new?kind=' . $none);
      self::assertResponseStatusCodeSame(404, 'nor is a new one of kind ' . $none);
    }
    self::assertSame(['Where the pager stands'], array_column($pages->latest($agent, NULL, 100, 'note'), 'title'), 'the rule narrows as the page does');
    self::assertSame(400, self::refusal(fn () => $pages->latest($agent, NULL, 100, 'scratchpad'))[0]);
  }

  /**
   * A person writes a page on a form; research starts with its headings.
   */
  public function testPersonWritesPageOnFormAndResearchStartsWithItsHeadings(): void {
    $project = $this->project();
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $box = static fn (Crawler $page): string => (string) $page->filter('#content')->getNode(0)?->textContent;

    $crawler = $this->browser->request('GET', '/pages/new');
    self::assertResponseIsSuccessful();
    self::assertSame(['note', 'research', 'report'], $crawler->filter('#kind option')->each(static fn (Crawler $option): ?string => $option->attr('value')));
    self::assertSame('note', $crawler->filter('#kind option[selected]')->attr('value'), 'a new page is a note unless the address says another kind');
    self::assertSame(['demo', ''], $crawler->filter('#project option')->each(static fn (Crawler $option): ?string => $option->attr('value')));
    self::assertSame('', $box($crawler));
    self::assertCount(1, $crawler->filter('textarea#content[data-page-editor]'), 'the content is the box the editor takes');

    $this->browser->submitForm('Write it', [
      'title' => " Where the\n pager stands ",
      'kind' => 'note',
      'project' => 'demo',
      'summary' => "The listing is built.\r\nOne check fails.",
      'source' => ' The run of TICKET-1 ',
      'content' => "## Built\r\n\r\n- twelve to a page",
    ]);
    self::assertResponseRedirects('/pages/1');
    $row = $this->row(1);
    self::assertSame(
      [
        'note',
        'Where the pager stands',
        "The listing is built.\nOne check fails.",
        'The run of TICKET-1',
        "## Built\n\n- twelve to a page",
        'Rae',
        'Rae',
      ],
      self::pick($row, 'kind', 'title', 'summary', 'source', 'content', 'author', 'updated_by'),
    );
    self::assertEquals([$project, 1, 1, NULL], self::pick($row, 'project_id', 'revision', 'by_person', 'carried_from'));
    self::assertEquals(
      [
        [
          1,
          'Where the pager stands',
          "The listing is built.\nOne check fails.",
          'The run of TICKET-1',
          "## Built\n\n- twelve to a page",
          'Rae',
          1,
        ],
      ],
      array_map(static fn (array $version): array => self::pick($version, 'revision', 'title', 'summary', 'source', 'content', 'author', 'by_person'), $this->versions(1)),
      'it is at revision 1 and has one version',
    );
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Written.');
    self::assertSelectorTextContains('.page-subtitle', 'Note');
    self::assertSelectorTextContains('#page-about', 'One check fails.');
    self::assertSelectorTextContains('#page-about', 'Source: The run of TICKET-1');
    self::assertSame('Built', $crawler->filter('#page-content h2')->text());

    // A piece of research starts with the headings its parts had.
    $crawler = $this->browser->request('GET', '/pages/new?kind=research');
    self::assertSame('research', $crawler->filter('#kind option[selected]')->attr('value'));
    self::assertSame(self::HEADINGS, $box($crawler));
    self::assertSame(self::HEADINGS, Pages::template('research'));
    $this->browser->submitForm('Write it', ['title' => 'Which crop', 'project' => '']);
    self::assertResponseRedirects('/pages/2');
    self::assertSame(['research', self::HEADINGS, NULL], self::pick($this->row(2), 'kind', 'content', 'project_id'));
    $crawler = $this->browser->followRedirect();
    self::assertSame(
      ['The question asked', 'Sources checked', 'Verified', 'Only inferred', 'Decisions left open', 'Findings'],
      $crawler->filter('#page-content h2')->each(static fn (Crawler $heading): string => $heading->text()),
    );
    foreach (['note', 'report'] as $kind) {
      $crawler = $this->browser->request('GET', '/pages/new?kind=' . $kind);
      self::assertSame([$kind, ''], [$crawler->filter('#kind option[selected]')->attr('value'), $box($crawler)], 'no other kind starts with words');
    }

    // What is refused is not saved, and the form keeps what was typed.
    $before = $this->everything();
    $crawler = $this->browser->request('GET', '/pages/new');
    $crawler = $this->browser->submitForm('Write it', [
      'title' => ' ',
      'kind' => 'report',
      'summary' => 'Kept.',
      'content' => 'Typed words.',
    ]);
    self::assertSelectorTextContains('.flash--error', 'A page needs a title. Nothing was saved.');
    self::assertSame(['report', 'Typed words.'], [
      $crawler->filter('#kind option[selected]')->attr('value'),
      $box($crawler),
    ]);
    self::assertSame('Kept.', (string) $crawler->filter('#summary')->getNode(0)?->textContent);
    $this->browser->request('POST', '/pages/new', [
      'title' => 'T',
      'kind' => 'note',
      'project' => '',
      'content' => 'Words.',
    ]);
    self::assertResponseStatusCodeSame(403, 'a form sent without its token writes nothing');
    self::assertSame($before, $this->everything());
  }

  /**
   * A person edits a page of any kind; a save of what was not read is refused.
   */
  public function testPersonEditsPageKeepsVersionAndStaleSaveIsRefused(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $pages = $this->cockpit->pages;
    $ids = [];
    foreach (array_keys(Pages::KINDS) as $kind) {
      $ids[$kind] = self::whole($pages->write($project, $kind, 'The ' . $kind, 'As written.', 'Then', 'The agent\'s words.', $agent)['id']);
    }
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $box = static fn (Crawler $page): string => (string) $page->filter('#content')->getNode(0)?->textContent;

    foreach ($ids as $kind => $id) {
      $crawler = $this->browser->request('GET', '/pages/' . $id);
      self::assertCount(1, $crawler->filter(sprintf('.page-actions a[href="/pages/%d/edit"]', $id)), $kind . ' has an Edit link');
      $crawler = $this->browser->request('GET', sprintf('/pages/%d/edit', $id));
      self::assertResponseIsSuccessful();
      self::assertSame([$kind, 'The agent\'s words.', '1'], [
        $crawler->filter('#kind option[selected]')->attr('value'),
        $box($crawler),
        $crawler->filter('input[name=revision]')->attr('value'),
      ]);
      self::assertCount(0, $crawler->filter('#project'), 'the project a page is about is not changed on the form');
      $this->browser->submitForm('Save', [
        'title' => 'Retitled',
        'summary' => 'As Rae has it.',
        'source' => 'Now',
        'content' => "Rae's words.",
      ]);
      self::assertResponseRedirects('/pages/' . $id);
      $row = $this->row($id);
      self::assertSame([$kind, 'Retitled', 'As Rae has it.', 'Now', "Rae's words.", 'agent', 'Rae'], self::pick($row, 'kind', 'title', 'summary', 'source', 'content', 'author', 'updated_by'));
      self::assertEquals([2, 1], self::pick($row, 'revision', 'by_person'), 'it is at the next revision, a person\'s');
      self::assertEquals(
        [
          [1, 'The ' . $kind, 'As written.', 'Then', 'The agent\'s words.', 'agent', 0],
          [2, 'Retitled', 'As Rae has it.', 'Now', "Rae's words.", 'Rae', 1],
        ],
        array_map(static fn (array $version): array => self::pick($version, 'revision', 'title', 'summary', 'source', 'content', 'author', 'by_person'), $this->versions($id)),
        'the version before is kept',
      );
      $crawler = $this->browser->followRedirect();
      self::assertSelectorTextContains('.flash--success', 'Saved. The version before is kept, under Versions.');
      self::assertSelectorTextContains('#page-content', "Rae's words.");
      $crawler = $this->browser->request('GET', sprintf('/pages/%d/versions/1', $id));
      self::assertResponseIsSuccessful();
      self::assertSelectorTextContains('h1', 'The ' . $kind);
      self::assertSelectorTextContains('#page-content', 'The agent\'s words.');
      self::assertSelectorTextContains('#page-about', 'As written.');
      self::assertSelectorTextContains('#page-about', 'Source: Then');
      self::assertSelectorTextContains('#page-earlier', 'This is revision 1, an earlier version: the page is at revision 2 now.');
    }

    // A person changes the kind as well: it is a label.
    $id = $ids['note'];
    $this->browser->request('GET', sprintf('/pages/%d/edit', $id));
    $this->browser->submitForm('Save', ['kind' => 'report']);
    self::assertSame('report', $this->row($id)['kind']);

    // Rae opens the form at revision 3; the agent rewrites the page; Rae
    // saves what was typed over what was never read.
    $this->browser->request('GET', sprintf('/pages/%d/edit', $id));
    $pages->rewrite($id, 3, ['content' => 'The agent, since.'], $agent);
    $before = $this->everything();
    $crawler = $this->browser->submitForm('Save', [
      'title' => 'Rae\'s title',
      'summary' => 'Rae\'s summary.',
      'content' => 'What Rae typed.',
    ]);
    self::assertSame($before, $this->everything(), 'nothing is saved');
    $says = sprintf('Page %d was rewritten since you read it: it is at revision 4, last written by agent, and you read revision 3. Nothing was saved.', $id);
    self::assertSelectorTextContains('.flash--error', $says);
    self::assertSelectorTextContains('#page-form-stale', 'This form was opened at revision 3, and the page is now at revision 4, last written by agent.');
    self::assertSame(['What Rae typed.', 'Rae\'s title', '3'], [
      $box($crawler),
      $crawler->filter('#title')->attr('value'),
      $crawler->filter('input[name=revision]')->attr('value'),
    ], 'the person\'s words are still in the form, at the revision it was opened at');
    self::assertSame('Rae\'s summary.', (string) $crawler->filter('#summary')->getNode(0)?->textContent);
    // Sent again as it is, it is refused again.
    $this->browser->submitForm('Save');
    self::assertSame($before, $this->everything());
    self::assertSame('The agent, since.', $this->row($id)['content']);
    // Opened again, it saves.
    $this->browser->request('GET', sprintf('/pages/%d/edit', $id));
    $this->browser->submitForm('Save', ['content' => 'What Rae typed.']);
    self::assertResponseRedirects('/pages/' . $id);
    self::assertEquals(['What Rae typed.', 5], self::pick($this->row($id), 'content', 'revision'));

    // A form sent without its token, or with a revision that is no number.
    $before = $this->everything();
    $this->browser->request('POST', sprintf('/pages/%d/edit', $id), [
      'title' => 'T',
      'kind' => 'note',
      'content' => 'Words.',
      'revision' => '5',
    ]);
    self::assertResponseStatusCodeSame(403);
    self::assertSame($before, $this->everything());
  }

  /**
   * What a page may hold is the rule for every kind, on the form and a tool.
   */
  public function testContentRuleHoldsForEveryKindFromFormAndTool(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $pages = $this->cockpit->pages;
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $refused = [
      'HTML' => ['Words <b>bold</b>.', 'HTML: "<b>"'],
      'an image' => ['![A chart](https://x.test/chart.png)', 'an image: "https://x.test/chart.png"'],
      'a link that is not safe to follow' => [
        '[Press](javascript:alert(3))',
        'a link to "javascript:alert(3)", and a link goes to an http, an https or a mailto address, or to one inside the cockpit',
      ],
    ];
    $chart = "```chart\n{\"type\": \"pie\"}\n```";
    foreach (array_keys(Pages::KINDS) as $kind) {
      $id = self::whole($pages->write($project, $kind, 'The ' . $kind, '', '', 'Words.', $agent)['id']);
      $before = $this->everything();
      foreach ($refused as $what => [$content, $found]) {
        $says = sprintf('a page holds text, tables and charts, and this one holds %s. %s', $found, self::EXTENSION);
        $written = $this->tool($agent, 'page_write', ['kind' => $kind, 'title' => 'T', 'content' => $content]);
        self::assertSame([TRUE, $says], [$written['error'], $written['text']], sprintf('%s in a %s, through page_write', $what, $kind));
        $rewritten = $this->tool($agent, 'page_rewrite', ['id' => $id, 'revision' => 1, 'content' => $content]);
        self::assertSame([TRUE, $says], [$rewritten['error'], $rewritten['text']], sprintf('%s in a %s, through page_rewrite', $what, $kind));
        $this->browser->request('GET', '/pages/new?kind=' . $kind);
        $this->browser->submitForm('Write it', ['title' => 'T', 'project' => 'demo', 'content' => $content]);
        self::assertSelectorTextContains('.flash--error', ucfirst($says), sprintf('%s in a %s, on the new form', $what, $kind));
        $this->browser->request('GET', sprintf('/pages/%d/edit', $id));
        $this->browser->submitForm('Save', ['content' => $content]);
        self::assertSelectorTextContains('.flash--error', ucfirst($says), sprintf('%s in a %s, on the edit form', $what, $kind));
      }
      $says = 'chart 1 of the page cannot be drawn: ';
      $written = $this->tool($agent, 'page_write', ['kind' => $kind, 'title' => 'T', 'content' => $chart]);
      self::assertTrue($written['error']);
      self::assertStringStartsWith($says, $written['text'], 'a chart that cannot be drawn, in a ' . $kind);
      self::assertStringEndsWith('Nothing was saved.', $written['text']);
      $this->browser->request('GET', sprintf('/pages/%d/edit', $id));
      $this->browser->submitForm('Save', ['content' => $chart]);
      self::assertSelectorTextContains('.flash--error', ucfirst($says));
      self::assertSame($before, $this->everything(), 'a refusal saves nothing, in a ' . $kind);

      // And a chart that reads is drawn in a page of every kind.
      $good = "```chart\n" . json_encode(self::BARS) . "\n```";
      $this->browser->request('GET', sprintf('/pages/%d/edit', $id));
      $this->browser->submitForm('Save', ['content' => "| A | B |\n|---|---|\n| 1 | 2 |\n\n" . $good]);
      self::assertResponseRedirects('/pages/' . $id);
      $crawler = $this->browser->followRedirect();
      self::assertCount(1, $crawler->filter('#page-content figure.chart'), 'a chart draws in a ' . $kind);
      self::assertGreaterThanOrEqual(1, $crawler->filter('#page-content table')->count());
    }
  }

  /**
   * The tools name the kind, take a summary and a source, and narrow by kind.
   */
  public function testToolsNameTheKindAndTakeSummaryAndSource(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $before = $this->everything();

    self::assertSame('this needs "kind".', $this->tool($agent, 'page_write', ['title' => 'T', 'content' => 'Words.'])['text']);
    foreach (['scratchpad', 'page', 'Notes'] as $other) {
      $refused = $this->tool($agent, 'page_write', ['kind' => $other, 'title' => 'T', 'content' => 'Words.']);
      self::assertTrue($refused['error'], $other);
      self::assertStringStartsWith('a page\'s kind is one of note, research, report, and not ', $refused['text'], 'the refusal names the three');
      self::assertStringEndsWith('Nothing was saved.', $refused['text']);
    }
    self::assertSame($before, $this->everything());

    $written = [];
    foreach (array_keys(Pages::KINDS) as $kind) {
      $made = $this->tool($agent, 'page_write', [
        'kind' => $kind,
        'title' => 'The ' . $kind,
        'summary' => " What the\n" . $kind . ' holds. ',
        'source' => " Read\n today ",
        'content' => 'Words.',
      ]);
      self::assertFalse($made['error'], $made['text']);
      self::assertSame([$kind, "What the\n" . $kind . ' holds.', 'Read today'], self::pick($made['data'], 'kind', 'summary', 'source'));
      $written[$kind] = self::whole($made['data']['id']);
      self::assertSame([$kind, "What the\n" . $kind . ' holds.', 'Read today'], self::pick($this->row($written[$kind]), 'kind', 'summary', 'source'));
    }
    $bare = $this->tool($agent, 'page_write', ['kind' => 'note', 'title' => 'Bare', 'content' => 'Words.']);
    self::assertSame(['', ''], self::pick($bare['data'], 'summary', 'source'), 'a summary and a source may be left out');

    $all = (array) $this->tool($agent, 'page_list')['data']['pages'];
    self::assertSame(
      [
        ['note', '', ''],
        ['report', "What the\nreport holds.", 'Read today'],
        ['research', "What the\nresearch holds.", 'Read today'],
        ['note', "What the\nnote holds.", 'Read today'],
      ],
      array_map(static fn (mixed $page): array => self::pick($page, 'kind', 'summary', 'source'), $all),
      'the list answers each page\'s kind, summary and source',
    );
    foreach ($written as $kind => $id) {
      $listed = (array) $this->tool($agent, 'page_list', ['kind' => $kind])['data']['pages'];
      self::assertSame($kind === 'note' ? [4, $id] : [$id], array_column($listed, 'id'), 'narrowed to ' . $kind);
      $read = $this->tool($agent, 'page_get', ['id' => $id])['data'];
      self::assertSame([$kind, "What the\n" . $kind . ' holds.', 'Read today', 'Words.'], self::pick($read, 'kind', 'summary', 'source', 'content'));
    }
    $none = $this->tool($agent, 'page_list', ['kind' => 'scratchpad']);
    self::assertTrue($none['error']);
    self::assertStringStartsWith('a page\'s kind is one of note, research, report', $none['text']);

    // A rewrite changes any of the five, at the revision that was read.
    $id = $written['note'];
    $changes = [
      'title' => ['Retitled', 'title'],
      'kind' => ['research', 'kind'],
      'summary' => ['Another summary.', 'summary'],
      'source' => ['Read again', 'source'],
      'content' => ['Other words.', 'content'],
    ];
    $revision = 1;
    foreach ($changes as $part => [$to, $column]) {
      $was = $this->row($id);
      $saved = $this->tool($agent, 'page_rewrite', ['id' => $id, 'revision' => $revision, $part => $to]);
      self::assertFalse($saved['error'], $saved['text']);
      $revision++;
      $now = $this->row($id);
      self::assertEquals([$to, $revision], self::pick($now, $column, 'revision'), $part . ' changes');
      foreach (array_diff(['title', 'kind', 'summary', 'source', 'content'], [$column]) as $other) {
        self::assertSame($was[$other], $now[$other], sprintf('and the %s that was not named stays', $other));
      }
    }
    $stale = $this->tool($agent, 'page_rewrite', ['id' => $id, 'revision' => 1, 'kind' => 'report']);
    self::assertTrue($stale['error']);
    self::assertStringContainsString('it is at revision 6', $stale['text']);
    $wrong = $this->tool($agent, 'page_rewrite', ['id' => $id, 'revision' => 6, 'kind' => 'scratchpad']);
    self::assertTrue($wrong['error']);
    self::assertStringStartsWith('a page\'s kind is one of note, research, report', $wrong['text']);
    self::assertEquals(['research', 6], self::pick($this->row($id), 'kind', 'revision'));
    $versions = $this->versions($id);
    self::assertCount(6, $versions);
    self::assertSame(['Another summary.', 'Read again'], self::pick($versions[4], 'summary', 'source'), 'a version keeps the summary and the source it had');
    self::assertSame(["What the\nnote holds.", 'Read today'], self::pick($versions[0], 'summary', 'source'));
    $earlier = $this->tool($agent, 'page_get', ['id' => $id, 'revision' => 1])['data'];
    self::assertSame(['The note', "What the\nnote holds.", 'Read today', 'Words.'], self::pick($earlier, 'title', 'summary', 'source', 'content'));

    // Too long, or not UTF-8.
    $refusals = [
      'summary' => [
        str_repeat('s', 401),
        'the summary is 401 characters, and a page\'s summary is at most 400. Nothing was saved.',
      ],
      'source' => [
        str_repeat('s', 256),
        'the source is 256 characters, and a page\'s source is at most 255. Nothing was saved.',
      ],
    ];
    foreach ($refusals as $part => [$long, $says]) {
      $refused = $this->tool($agent, 'page_write', [
        'kind' => 'note',
        'title' => 'T',
        'content' => 'Words.',
        $part => $long,
      ]);
      self::assertSame([TRUE, $says], [$refused['error'], $refused['text']]);
    }
  }

  /**
   * No scratchpad tool and no research tool is there, for any seat.
   */
  public function testNoScratchpadAndNoResearchToolIsThere(): void {
    $project = $this->project();
    $server = self::service(Server::class);
    foreach ([$this->manager(), $this->agent($project)] as $seat) {
      $names = array_keys($this->tools($seat));
      $old = array_filter($names, static fn (int|string $name): bool => preg_match('/^(scratchpad|research)_/', (string) $name) === 1);
      self::assertSame([], array_values($old), $seat->role . ' is listed no scratchpad tool and no research tool');
      $unknown = $server->handle([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'no_such_tool', 'arguments' => []],
      ], $seat);
      $gone = [
        'scratchpad_list',
        'scratchpad_get',
        'scratchpad_write',
        'scratchpad_rewrite',
        'research_list',
        'research_get',
        'research_write',
        'research_rewrite',
      ];
      foreach ($gone as $tool) {
        $before = $this->everything();
        $called = $server->handle([
          'jsonrpc' => '2.0',
          'id' => 1,
          'method' => 'tools/call',
          'params' => [
            'name' => $tool,
            'arguments' => ['id' => 1, 'revision' => 1, 'title' => 'T', 'question' => 'Q?', 'body' => 'Words.'],
          ],
        ], $seat);
        self::assertSame(-32602, self::dig($called, 'error', 'code'), $tool);
        self::assertSame(
          str_replace('no_such_tool', $tool, self::words(self::dig($unknown, 'error', 'message'))),
          self::dig($called, 'error', 'message'),
          $tool . ' is answered as a tool that is not there is',
        );
        self::assertSame($before, $this->everything());
      }
    }
    self::assertCount(53, self::service(Tools::class)->definitions($this->manager('desk-two')));
  }

  /**
   * The addresses scratchpads and research had lead to the pages.
   */
  public function testAddressesOfScratchpadsAndResearchLeadToThePages(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $pages = $this->cockpit->pages;
    $pad = self::whole($pages->write($one, 'note', 'Was scratchpad 14', '', '', 'Words.', $this->agent($one, 'agent-one'))['id']);
    $piece = self::whole($pages->write(NULL, 'research', 'Was research 3', '', '', 'Words.', $this->manager())['id']);
    $theirs = self::whole($pages->write($two, 'note', 'Was scratchpad 15', '', '', 'Words.', $this->agent($two, 'agent-two'))['id']);
    $gone = self::whole($pages->write($one, 'note', 'Was scratchpad 16', '', '', 'Words.', $this->agent($one, 'agent-three'))['id']);
    $connection = $this->cockpit->unit->em->getConnection();
    foreach ([$pad => 'scratchpad:14', $piece => 'research:3', $theirs => 'scratchpad:15', $gone => 'scratchpad:16'] as $id => $from) {
      $connection->executeStatement('UPDATE pages SET carried_from = ? WHERE id = ?', [$from, $id]);
    }
    $this->cockpit->unit->em->clear();
    $rae = $this->member('rae', 'Rae', 'one');
    $pages->remove($gone, $rae);
    $this->browser->loginUser($rae);

    $leads = [
      '/scratchpad' => '/pages?kind=note',
      '/scratchpad/all' => '/pages?kind=note',
      '/research' => '/pages?kind=research',
      '/scratchpad/14' => '/pages/' . $pad,
      '/research/3' => '/pages/' . $piece,
    ];
    foreach ($leads as $old => $new) {
      $this->browser->request('GET', $old);
      self::assertResponseStatusCodeSame(301, $old);
      self::assertResponseRedirects($new, 301, $old . ' leads to ' . $new);
      $this->browser->followRedirect();
      self::assertResponseIsSuccessful($new);
    }
    $this->browser->request('GET', '/scratchpad/14');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('h1', 'Was scratchpad 14');

    $none = [
      '/scratchpad/99' => 'there was none',
      '/research/14' => 'a scratchpad\'s number is not a piece of research\'s',
      '/scratchpad/3' => 'nor the other way round',
      '/scratchpad/15' => 'another project\'s is not there',
      '/scratchpad/16' => 'nor is one that was removed',
      '/scratchpad/' . $pad => 'a page\'s own number is not a scratchpad\'s',
    ];
    foreach ($none as $old => $why) {
      $this->browser->request('GET', $old);
      self::assertResponseStatusCodeSame(404, $old . ': ' . $why);
    }
    self::assertSame([404, 'no scratchpad 15.'], self::refusal(fn () => $pages->carried('scratchpad', 15, $rae)));
    self::assertSame([404, 'no piece of research 99.'], self::refusal(fn () => $pages->carried('research', 99, $rae)));
    self::assertSame([404, 'no scratchpad 1.'], self::refusal(fn () => $pages->carried('page', 1, $rae)));
    self::assertSame($pad, $pages->carried('scratchpad', 14, $rae)->id);
    foreach (['/scratchpad/new', '/research/new', '/scratchpad/14/edit', '/research/3/remove'] as $old) {
      $this->browser->request('GET', $old);
      self::assertResponseStatusCodeSame(404, $old . ' is no address: a page is written and edited under /pages');
    }
    // Someone of the other project is led to theirs, and not to this one.
    $this->browser->loginUser($this->member('kit', 'Kit', 'two'));
    $this->browser->request('GET', '/scratchpad/15');
    self::assertResponseRedirects('/pages/' . $theirs, 301);
    $this->browser->request('GET', '/scratchpad/14');
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * COCKPIT_RESEARCH is no longer read: Pages are there whatever it says.
   */
  public function testResearchSwitchIsNoLongerRead(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $rae = $this->member('rae', 'Rae');
    $this->cockpit->pages->write($project, 'research', 'Which crop', '', '', 'Words.', $agent);
    $was = [$_SERVER['COCKPIT_RESEARCH'] ?? NULL, $_ENV['COCKPIT_RESEARCH'] ?? NULL];
    try {
      self::ensureKernelShutdown();
      $_SERVER['COCKPIT_RESEARCH'] = $_ENV['COCKPIT_RESEARCH'] = '0';
      $browser = static::createClient();
      $browser->loginUser($rae);
      foreach (['/pages', '/pages?kind=research', '/pages/1', '/pages/new?kind=research'] as $path) {
        $browser->request('GET', $path);
        self::assertSame(200, $browser->getResponse()->getStatusCode(), $path);
      }
      $browser->request('GET', '/research');
      self::assertSame(301, $browser->getResponse()->getStatusCode());
      $crawler = $browser->request('GET', '/');
      $links = $crawler->filter('.masthead > .topbar .nav__label')->each(static fn (Crawler $label): string => $label->text());
      self::assertContains('Pages', $links);
      self::assertNotContains('Research', $links);
      self::assertNotContains('Scratchpad', $links);
      self::assertContains('page_write', array_keys($this->tools($agent)));
    }
    finally {
      unset($_SERVER['COCKPIT_RESEARCH'], $_ENV['COCKPIT_RESEARCH']);
      if ($was[0] !== NULL) {
        $_SERVER['COCKPIT_RESEARCH'] = $was[0];
      }
      if ($was[1] !== NULL) {
        $_ENV['COCKPIT_RESEARCH'] = $was[1];
      }
      self::ensureKernelShutdown();
    }
    $root = dirname(__DIR__);
    foreach (['.env', 'config/services.yaml'] as $file) {
      self::assertStringNotContainsString('COCKPIT_RESEARCH', (string) file_get_contents($root . '/' . $file), $file . ' no longer names it');
    }
  }

  /**
   * A page of any kind is removed by a person, and logged as a page.
   */
  public function testPageOfAnyKindIsRemovedAsPageAndOldRemovalsStillRead(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $pages = $this->cockpit->pages;
    $in = $this->cockpit->projects->entity($project);
    // What the log held before scratchpads and research were pages.
    $this->cockpit->unit->atomic(function () use ($in, $rae): void {
      $this->cockpit->removals->record(Removal::SCRATCHPAD, '14', 'Where the pager stood', $in, $rae, 'Out of date.', 'at revision 3');
      $this->cockpit->removals->record(Removal::RESEARCH, '3', 'Which crop it was', $in, $rae, 'Answered.', 'at revision 1');
    });
    $ids = [];
    foreach (array_keys(Pages::KINDS) as $kind) {
      $ids[$kind] = self::whole($pages->write($project, $kind, 'The ' . $kind, '', '', 'Words.', $agent)['id']);
    }

    $this->browser->loginUser($rae);
    foreach ($ids as $kind => $id) {
      $before = $this->everything();
      foreach ([$agent, $desk] as $seat) {
        self::assertSame([403, Removals::A_PERSONS], self::refusal(fn () => $pages->remove($id, $seat)), sprintf('%s removing a %s', $seat->role, $kind));
      }
      self::assertSame($before, $this->everything());
      $crawler = $this->browser->request('GET', sprintf('/pages/%d/remove', $id));
      self::assertResponseIsSuccessful();
      self::assertSame($before, $this->everything(), 'the page that asks removes nothing');
      self::assertStringContainsString(Pages::KINDS[$kind], $crawler->filter('main')->text());
      $this->browser->submit($crawler->filter('form#remove button[type=submit]')->form(['reason' => 'No longer so.']));
      self::assertResponseRedirects('/pages');
      self::assertNotNull($this->row($id)['removed_at']);
      $this->browser->request('GET', '/pages/' . $id);
      self::assertResponseStatusCodeSame(404);
    }
    $logged = $this->cockpit->unit->em->getConnection()->fetchAllAssociative('SELECT kind, name, title, note FROM removals ORDER BY id');
    self::assertSame([
      ['scratchpad', '14', 'Where the pager stood', 'at revision 3'],
      ['research', '3', 'Which crop it was', 'at revision 1'],
      ['page', (string) $ids['note'], 'The note', 'at revision 1'],
      ['page', (string) $ids['research'], 'The research', 'at revision 1'],
      ['page', (string) $ids['report'], 'The report', 'at revision 1'],
    ], array_map(array_values(...), $logged), 'each is in the removals log as a page, whatever its kind');

    $crawler = $this->browser->request('GET', '/activity?log=removed');
    self::assertResponseIsSuccessful();
    $lines = $crawler->filter('#removed .timeline__item .timeline__body')->each(static fn (Crawler $line): string => $line->text());
    self::assertCount(5, $lines);
    $read = implode("\n", $lines);
    foreach ($ids as $kind => $id) {
      self::assertStringContainsString(sprintf('removed the page %d The %s', $id, $kind), $read);
    }
    self::assertStringContainsString('removed the scratchpad 14 Where the pager stood', $read, 'a scratchpad\'s removal still reads');
    self::assertStringContainsString('removed the piece of research 3 Which crop it was', $read, 'and so does a piece of research\'s');
    self::assertStringContainsString('Out of date.', $read);
    self::assertContains(Removal::SCRATCHPAD, Removal::KINDS);
    self::assertContains(Removal::RESEARCH, Removal::KINDS);
  }

  /**
   * A carried page that holds HTML or an image is drawn with nothing live.
   */
  public function testCarriedPageThatHoldsMarkupOrImageDrawsNothingLive(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $id = self::whole($this->cockpit->pages->write($project, 'note', 'Was a scratchpad', '', '', 'Words.', $agent)['id']);
    // As the migration carries one: a scratchpad's body was never held to
    // what a page may hold.
    $carried = implode("\n\n", [
      'Words with <b onclick="alert(1)">markup</b> in them.',
      '<script>alert(2)</script>',
      '<details><summary>More</summary>Hidden.</details>',
      '![The board](https://x.test/board.png) and ![one of the cockpit](/logout)',
      '[Press](javascript:alert(3))',
    ]);
    $connection = $this->cockpit->unit->em->getConnection();
    $connection->executeStatement('UPDATE pages SET content = ?, carried_from = ? WHERE id = ?', [
      $carried,
      'scratchpad:14',
      $id,
    ]);
    $connection->executeStatement('UPDATE page_versions SET content = ? WHERE page_id = ?', [$carried, $id]);
    $this->cockpit->unit->em->clear();

    $this->browser->loginUser($this->member('rae', 'Rae'));
    foreach (['/pages/' . $id, sprintf('/pages/%d/versions/1', $id), '/scratchpad/14'] as $path) {
      $crawler = $this->browser->request('GET', $path);
      if ($this->browser->getResponse()->isRedirection()) {
        $crawler = $this->browser->followRedirect();
      }
      self::assertResponseIsSuccessful($path);
      $html = (string) $this->browser->getResponse()->getContent();
      $content = $crawler->filter('#page-content');
      self::assertCount(1, $content, $path);
      self::assertCount(0, $content->filter('script, img, b, details, summary, iframe, object, embed, style, link, form'), 'no element of the content\'s own');
      self::assertCount(0, $content->filter('[onclick]'));
      self::assertCount(0, $content->filter('a[href^="javascript:"]'), 'no link that runs');
      self::assertStringContainsString('<b onclick="alert(1)">markup</b>', $content->text(), 'HTML is shown as the text it is');
      self::assertStringContainsString('&lt;script&gt;alert(2)&lt;/script&gt;', $html);
      self::assertStringContainsString('The board and one of the cockpit', $content->text(), 'an image is the words that describe it');
      self::assertStringNotContainsString('https://x.test/board.png', $html, 'and its address is not written out');
      self::assertSame(0, preg_match_all('/alert\(\d+\)<\/script>/', $html));
      self::assertSame(PageHeaders::policy(), $this->browser->getResponse()->headers->get('Content-Security-Policy'));
    }
    // Its form shows what it holds, and a save of it as it is is refused
    // as any page's is: the rule is one for all.
    $before = $this->everything();
    $crawler = $this->browser->request('GET', sprintf('/pages/%d/edit', $id));
    self::assertSame($carried, (string) $crawler->filter('#content')->getNode(0)?->textContent);
    $this->browser->submitForm('Save');
    self::assertSelectorTextContains('.flash--error', 'A page holds text, tables and charts, and this one holds HTML');
    self::assertSame($before, $this->everything());
  }

  /**
   * A page's row, as the database has it.
   *
   * @return array<string, mixed>
   *   Each column.
   */
  private function row(int $id): array {
    $row = $this->cockpit->unit->em->getConnection()->fetchAssociative('SELECT * FROM pages WHERE id = ?', [$id]);
    self::assertIsArray($row, sprintf('page %d has a row', $id));
    return $row;
  }

  /**
   * A page's versions, as the database has them, the first written first.
   *
   * @return list<array<string, mixed>>
   *   Each version's columns.
   */
  private function versions(int $id): array {
    return $this->cockpit->unit->em->getConnection()->fetchAllAssociative('SELECT * FROM page_versions WHERE page_id = ? ORDER BY revision', [$id]);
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
