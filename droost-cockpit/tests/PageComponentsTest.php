<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\PageComponents;
use Droost\Cockpit\Domain\PageContent;
use Droost\Cockpit\Domain\Pages;
use Droost\Cockpit\Entity\Page;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Tests\Support\Lines;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The components of a page: a named block drawn by the code behind it.
 *
 * The block and where it is drawn, the refusals, a chart from a source,
 * the ticket and the tickets for a reader who may see them and one who may
 * not, the stylesheet, the tool, and what is drawn when a component is
 * gone or fails.
 */
final class PageComponentsTest extends CockpitTestCase {

  /**
   * The line a component's place holds when there is nothing to show.
   */
  private const NOTHING = 'There is nothing to show here.';

  /**
   * What the ticket component takes, as a refusal says it.
   */
  private const TICKET_TAKES = 'It takes "project" (the slug of the ticket\'s project; needed), "key" (the ticket\'s key, as TICKET-12; needed). Nothing was saved.';

  /**
   * A chart's figures.
   */
  private const BARS = [
    'type' => 'bar',
    'title' => 'News published each week',
    'labels' => ['Week 1', 'Week 2'],
    'series' => [['name' => 'Published', 'values' => [4, 7]]],
  ];

  /**
   * A block names a component, and the component is drawn in its place.
   */
  public function testNamedBlockIsDrawnInItsPlaceAndTheWordsAroundItAsBefore(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug');
    $content = "## Work\n\nBefore the ticket.\n\n" . self::block('ticket', ['project' => 'demo', 'key' => 'TICKET-1'])
      . "\n\nBetween **the two**.\n\n```component stamp\n```\n\nAfter them.\n\n```json\n{\"project\": \"demo\"}\n```";
    $written = $this->tool($agent, 'page_write', ['kind' => 'note', 'title' => 'Where it stands', 'content' => $content]);
    self::assertFalse($written['error'], $written['text']);
    self::assertSame($content, $this->cockpit->unit->em->getConnection()->fetchOne('SELECT content FROM pages WHERE id = 1'), 'the page holds the block as it was written');

    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', '/pages/1');
    self::assertResponseIsSuccessful();
    $drawn = $crawler->filter('#page-content');
    $ours = ['page-ticket', 'stamp'];
    $named = static fn (Crawler $child): string => $child->nodeName() . (in_array($child->attr('class'), $ours, TRUE) ? '.' . $child->attr('class') : '');
    self::assertSame(
      ['h2', 'p', 'p.page-ticket', 'p', 'p.stamp', 'p', 'pre'],
      $drawn->children()->each($named),
      'each component is drawn where its block stands, and a block that names none is code as before',
    );
    self::assertSame('Work', $drawn->filter('h2')->text());
    self::assertSame('Before the ticket.', $drawn->children()->eq(1)->text());
    self::assertSame('the two', $drawn->children()->eq(3)->filter('strong')->text(), 'the words between are drawn as Markdown');
    self::assertSame('After them.', $drawn->children()->eq(5)->text());
    self::assertStringContainsString('Fix the footer', $drawn->filter('p.page-ticket')->text());
    // A block with nothing inside it gave the component no attributes.
    self::assertSame('Stamped', $drawn->filter('p.stamp')->text());
    self::assertStringNotContainsString('component', $drawn->text(), 'the block\'s first line is not shown');
  }

  /**
   * A component there is none of is refused, from the form and from a tool.
   */
  public function testComponentThereIsNoneOfIsRefusedAndTheRefusalNamesThoseThereAre(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $pages = $this->cockpit->pages;
    $id = self::whole($pages->write($project, 'note', 'A note', '', '', 'Words.', $agent)['id']);
    $names = array_keys(self::service(PageComponents::class)->all());
    self::assertSame(['chart', 'ticket', 'tickets'], array_slice($names, 0, 3), 'the cockpit\'s own are first');
    self::assertContains('stamp', $names, 'and an extension\'s is among them');
    $content = "Words.\n\n```chart\n" . json_encode(self::BARS) . "\n```\n\n" . self::block('ghost', ['a' => 1]);
    $says = sprintf('component block 2 of the page names "ghost", and there is no component of that name: the components are %s. Nothing was saved.', implode(', ', $names));
    self::assertStringContainsString(', stamp', $says);
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $before = $this->everything();

    $written = $this->tool($agent, 'page_write', ['kind' => 'note', 'title' => 'T', 'content' => $content]);
    self::assertSame([TRUE, $says], [$written['error'], $written['text']], 'through page_write');
    $rewritten = $this->tool($agent, 'page_rewrite', ['id' => $id, 'revision' => 1, 'content' => $content]);
    self::assertSame([TRUE, $says], [$rewritten['error'], $rewritten['text']], 'through page_rewrite');

    $this->browser->request('GET', '/pages/new');
    $this->browser->submitForm('Write it', ['title' => 'T', 'project' => 'demo', 'content' => $content]);
    self::assertSelectorTextContains('.flash--error', ucfirst($says), 'on the new form');
    $this->browser->request('GET', sprintf('/pages/%d/edit', $id));
    $this->browser->submitForm('Save', ['content' => $content]);
    self::assertSelectorTextContains('.flash--error', ucfirst($says), 'on the edit form');

    // `component` with no name after it names none.
    $nameless = self::refusal(fn () => $pages->write($project, 'note', 'T', '', '', "```component\n{}\n```", $agent));
    self::assertSame(400, $nameless[0]);
    self::assertStringStartsWith('component block 1 of the page names "", and there is no component of that name: the components are chart, ', $nameless[1]);
    self::assertSame($before, $this->everything(), 'a refusal saves nothing');
  }

  /**
   * What a block holds is held to what its component takes.
   */
  public function testBlockIsHeldToWhatItsComponentTakesAndPageToTwentyComponents(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $pages = $this->cockpit->pages;
    $id = self::whole($pages->write($project, 'note', 'A note', '', '', 'Words.', $agent)['id']);
    $chart = "```chart\n" . json_encode(self::BARS) . "\n```";
    $ticket = self::block('ticket', ['project' => 'demo', 'key' => 'TICKET-1']);
    $notObject = 'its block does not hold a JSON object: the attributes are written as {"name": "value"}, or the block is left empty.';
    $refused = [
      'words that are not JSON' => ["```component ticket\nproject: demo\n```", 1, $notObject],
      'a list' => ["```component ticket\n[\"demo\", \"TICKET-1\"]\n```", 1, $notObject],
      'a list with nothing in it' => ["```component ticket\n[]\n```", 1, $notObject],
      'a word' => ["```component ticket\n\"TICKET-1\"\n```", 1, $notObject],
      'an attribute the component does not take' => [
        $chart . "\n\n" . self::block('ticket', ['project' => 'demo', 'key' => 'TICKET-1', 'colour' => 'red']),
        2,
        'it has "colour", which it does not take.',
      ],
      'an attribute it needs and lacks' => [
        $ticket . "\n\n" . $chart . "\n\n" . self::block('ticket', ['project' => 'demo']),
        3,
        'it needs "key": one line of at most 60 characters.',
      ],
      'an attribute that is not words' => [
        self::block('ticket', ['project' => ['demo'], 'key' => 'TICKET-1']),
        1,
        'it needs "project": one line of at most 60 characters.',
      ],
      'no attribute at all' => ["```component ticket\n```", 1, 'it needs "project": one line of at most 60 characters.'],
    ];
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $before = $this->everything();
    foreach ($refused as $what => [$content, $number, $why]) {
      $says = sprintf('component block %d of the page, "ticket", cannot be drawn: %s %s', $number, $why, self::TICKET_TAKES);
      $content = "Words.\n\n" . $content;
      $written = $this->tool($agent, 'page_write', ['kind' => 'note', 'title' => 'T', 'content' => $content]);
      self::assertSame([TRUE, $says], [$written['error'], $written['text']], $what . ', through page_write');
      $rewritten = $this->tool($agent, 'page_rewrite', ['id' => $id, 'revision' => 1, 'content' => $content]);
      self::assertSame([TRUE, $says], [$rewritten['error'], $rewritten['text']], $what . ', through page_rewrite');
      $this->browser->request('GET', sprintf('/pages/%d/edit', $id));
      $this->browser->submitForm('Save', ['content' => $content]);
      self::assertSelectorTextContains('.flash--error', ucfirst($says), $what . ', on the form');
    }

    // Twenty components, charts among them, and not one more.
    $says = 'component block 21 of the page is one too many: a page has at most 20 components, charts among them. Nothing was saved.';
    $many = implode("\n\n", array_fill(0, 12, $chart)) . "\n\n" . implode("\n\n", array_fill(0, 9, $ticket));
    self::assertSame([400, $says], self::refusal(fn () => $pages->write($project, 'note', 'T', '', '', $many, $agent)));
    self::assertSame([400, $says], self::refusal(fn () => $pages->rewrite($id, 1, ['content' => $many], $agent)));
    $stamps = implode("\n\n", array_fill(0, 21, "```component stamp\n```"));
    self::assertSame([400, $says], self::refusal(fn () => $pages->write($project, 'note', 'T', '', '', $stamps, $agent)));
    self::assertSame($before, $this->everything(), 'a refusal saves nothing');

    $full = implode("\n\n", array_fill(0, 12, $chart)) . "\n\n" . implode("\n\n", array_fill(0, 8, $ticket));
    $kept = $pages->write($project, 'note', 'Full', '', '', $full, $agent);
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug');
    $crawler = $this->browser->request('GET', '/pages/' . self::whole($kept['id']));
    self::assertCount(12, $crawler->filter('#page-content figure.chart'));
    self::assertCount(8, $crawler->filter('#page-content p.page-ticket'));
  }

  /**
   * A chart is drawn from what its source answers when the page is read.
   */
  public function testChartIsDrawnFromItsSourceEachTimeThePageIsRead(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    foreach (['One', 'Two', 'Three'] as $title) {
      $this->cockpit->tickets->create($project, $title, 'feature');
    }
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $content = "## Tickets\n\n" . self::block('chart', [
      'type' => 'bar',
      'title' => 'Tickets of demo by state',
      'unit' => 'tickets',
      'source' => 'tickets-by-state',
      'project' => 'demo',
    ]);
    $written = $this->tool($agent, 'page_write', ['kind' => 'report', 'title' => 'The board', 'content' => $content]);
    self::assertFalse($written['error'], $written['text']);
    $row = fn (): mixed => $this->cockpit->unit->em->getConnection()->fetchAssociative('SELECT revision, content, updated_at FROM pages WHERE id = 1');
    $kept = $row();

    $this->browser->loginUser($this->member('rae', 'Rae'));
    $figures = function (): array {
      $crawler = $this->browser->request('GET', '/pages/1');
      self::assertResponseIsSuccessful();
      $chart = $crawler->filter('#page-content figure.chart.chart--bar');
      self::assertCount(1, $chart, 'the chart is drawn');
      self::assertSame('Tickets of demo by state', $chart->filter('figcaption')->text());
      self::assertCount(5, $chart->filter('svg rect.chart__bar'), 'a bar for each state');
      self::assertSame('The figures, in tickets', $chart->filter('table caption')->text());
      self::assertSame(['Tickets'], $chart->filter('thead th[scope=col]')->each(static fn (Crawler $cell): string => $cell->text()));
      return $chart->filter('tbody tr')->each(static fn (Crawler $line): array => $line->children()->each(static fn (Crawler $cell): string => $cell->text()));
    };
    self::assertSame(
      [['Backlog', '2'], ['Ready', '1'], ['In progress', '0'], ['Review', '0'], ['Done', '0']],
      $figures(),
      'how many tickets the project has in each state',
    );

    // A ticket moves, another is filed: the same page shows the new counts.
    $this->cockpit->tickets->move($project, 'TICKET-1', 'in_progress', $desk);
    $this->cockpit->tickets->move($project, 'TICKET-2', 'ready', $desk);
    $this->cockpit->tickets->create($project, 'Four', 'feature');
    self::assertSame(
      [['Backlog', '2'], ['Ready', '1'], ['In progress', '1'], ['Review', '0'], ['Done', '0']],
      $figures(),
      'the counts as they are now',
    );
    self::assertSame($kept, $row(), 'and the page was not rewritten');
    self::assertSame(1, $this->rows('page_versions'));

    // A block marked `chart` alone names a source as well.
    $sourced = ['type' => 'line', 'title' => 'T', 'source' => 'tickets-by-state', 'project' => 'demo'];
    $legacy = self::service(PageContent::class)->html("```chart\n" . json_encode($sourced) . "\n```", $desk);
    self::assertStringContainsString('<figure class="chart chart--line">', $legacy);
  }

  /**
   * A source is a name among those there are, and nothing else.
   */
  public function testSourceThereIsNoneOfIsRefusedAndWordsOfSqlOrPhpAreNeverRun(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $chart = static fn (array $figures): string => "```chart\n" . json_encode($figures) . "\n```";
    $own = ['type' => 'bar', 'title' => 'T'];
    $none = 'its "source" is %s, and there is no source of that name: a source is a name, and the sources are tickets-by-state.';
    $sql = 'SELECT COUNT(*) FROM tickets; DROP TABLE tickets; --';
    $php = '<?php system("id"); ?>';
    $takes = ' The source tickets-by-state takes "project" (the project\'s slug; needed).';
    $refused = [
      'a source there is none of' => [$own + ['source' => 'ghost'], sprintf($none, '"ghost"')],
      'a source that is SQL' => [$own + ['source' => $sql, 'project' => 'demo'], sprintf($none, json_encode($sql))],
      'a source that is PHP' => [$own + ['source' => $php], sprintf($none, '"<?php system(\"id\"); ?>"')],
      'a source that is not a name' => [
        $own + ['source' => ['tickets-by-state']],
        sprintf($none, '["tickets-by-state"]'),
      ],
      'a source and labels' => [
        $own + ['source' => 'tickets-by-state', 'project' => 'demo', 'labels' => ['A']],
        'it names a "source" and also gives "labels": a chart is drawn from a source or from figures of its own, and not from both.',
      ],
      'a source and series' => [
        $own + ['source' => 'tickets-by-state', 'project' => 'demo', 'series' => [['name' => 'A', 'values' => [1]]]],
        'it names a "source" and also gives "series": a chart is drawn from a source or from figures of its own, and not from both.',
      ],
      'a source without what it needs' => [
        $own + ['source' => 'tickets-by-state'],
        'it needs "project": one line of at most 60 characters.' . $takes,
      ],
      'a source with what it does not take' => [
        $own + ['source' => 'tickets-by-state', 'project' => 'demo', 'where' => '1=1'],
        'it has "where", which it does not take.' . $takes,
      ],
      'a chart of a source with no title' => [
        ['type' => 'bar', 'source' => 'tickets-by-state', 'project' => 'demo'],
        'it needs a "title", one line of at most 120 characters.',
      ],
    ];
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $before = $this->everything();
    foreach ($refused as $what => [$figures, $why]) {
      $says = sprintf('chart 1 of the page cannot be drawn: %s Nothing was saved.', $why);
      $written = $this->tool($agent, 'page_write', ['kind' => 'report', 'title' => 'T', 'content' => $chart($figures)]);
      self::assertSame([TRUE, $says], [$written['error'], $written['text']], $what . ', through page_write');
      $this->browser->request('GET', '/pages/new');
      $this->browser->submitForm('Write it', ['title' => 'T', 'project' => 'demo', 'content' => $chart($figures)]);
      self::assertSelectorTextContains('.flash--error', ucfirst($says), $what . ', on the form');
    }
    self::assertSame($before, $this->everything(), 'nothing was saved, and nothing the words said was done');
    self::assertSame(1, $this->rows('tickets'), 'the table the words named is as it was');

    // A row that holds such a source all the same is shown as the code it
    // is when the page is read: the words are looked up and never run.
    $id = self::whole($this->cockpit->pages->write($project, 'report', 'Report', '', '', 'Words.', $agent)['id']);
    $this->rowHolds($id, $chart($own + ['source' => $sql]));
    $before = $this->everything();
    $crawler = $this->browser->request('GET', '/pages/' . $id);
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('#page-content figure'));
    self::assertStringContainsString('DROP TABLE tickets', $crawler->filter('#page-content pre code')->text());
    self::assertSame($before, $this->everything());
    self::assertSame(1, $this->rows('tickets'));
  }

  /**
   * The ticket component draws for a reader of the project and no other.
   */
  public function testTicketIsDrawnForReaderOfItsProjectAndNothingForAnother(): void {
    $project = $this->project();
    $desk = $this->manager();
    $this->cockpit->tickets->create($project, 'Fix the overlapping footer', 'bug');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    $nowhere = ['project' => 'nowhere', 'key' => 'TICKET-1'];
    $content = "Here it is.\n\n" . self::block('ticket', ['project' => 'demo', 'key' => 'TICKET-1'])
      . "\n\nAnd one that is not there.\n\n" . self::block('ticket', ['project' => 'demo', 'key' => 'TICKET-99'])
      . "\n\nAnd one of a project that is not there.\n\n" . self::block('ticket', $nowhere);
    // A page about every project, which every person reads.
    $written = $this->cockpit->pages->write(NULL, 'note', 'For everyone', '', '', $content, $desk);
    $path = '/pages/' . self::whole($written['id']);

    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', $path);
    self::assertResponseIsSuccessful();
    $drawn = $crawler->filter('#page-content');
    $ticket = $drawn->filter('p.page-ticket');
    self::assertCount(1, $ticket);
    self::assertSame('TICKET-1', $ticket->filter('a')->text());
    self::assertSame('/p/demo/tickets/TICKET-1', $ticket->filter('a')->attr('href'), 'with a link to the ticket');
    self::assertSame('Fix the overlapping footer', $ticket->filter('.page-ticket__title')->text());
    self::assertSame('Ready', $ticket->filter('.badge')->text());
    self::assertSame('badge badge--ready', $ticket->filter('.badge')->attr('class'));
    $nothing = $drawn->filter('p.page-component--nothing');
    self::assertSame([self::NOTHING, self::NOTHING], $nothing->each(static fn (Crawler $line): string => $line->text()), 'a ticket that is not there, and a project that is not');
    $absent = $nothing->eq(0)->outerHtml();

    // The ticket moves: the page shows the state it is in now.
    $this->cockpit->tickets->move($project, 'TICKET-1', 'in_progress', $desk);
    self::assertSame('In progress', $this->browser->request('GET', $path)->filter('#page-content p.page-ticket .badge')->text());

    // A person who is not in the project reads the same page.
    $this->browser->loginUser($this->person('sam', 'Sam'));
    $crawler = $this->browser->request('GET', $path);
    self::assertResponseIsSuccessful();
    $drawn = $crawler->filter('#page-content');
    self::assertCount(0, $drawn->filter('p.page-ticket'));
    self::assertCount(0, $drawn->filter('a'));
    self::assertSame(
      ['p', 'p', 'p', 'p', 'p', 'p'],
      $drawn->children()->each(static fn (Crawler $child): string => $child->nodeName()),
    );
    self::assertSame('Here it is.', $drawn->children()->eq(0)->text(), 'the words of the page are theirs to read');
    $lines = $drawn->filter('p.page-component--nothing');
    self::assertCount(3, $lines, 'one line in each place');
    foreach ($lines->each(static fn (Crawler $line): string => $line->outerHtml()) as $line) {
      self::assertSame($absent, $line, 'the same line as for a ticket that is not there');
    }
    $html = $drawn->html();
    self::assertStringNotContainsString('overlapping footer', $html, 'neither the title');
    self::assertStringNotContainsStringIgnoringCase('in progress', $html, 'nor the state');
    self::assertStringNotContainsString('in_progress', $html);
    self::assertStringNotContainsString('TICKET-1', $html);

    // An admin may use every project.
    $this->browser->loginUser($this->person('ada', 'Ada', TRUE));
    self::assertCount(1, $this->browser->request('GET', $path)->filter('#page-content p.page-ticket'));

    // And with nobody known to be reading, nothing is shown.
    $nobody = self::service(PageContent::class)->html(self::block('ticket', ['project' => 'demo', 'key' => 'TICKET-1']));
    self::assertSame(trim(PageComponents::NOTHING), trim($nobody));
  }

  /**
   * The tickets component lists a project's tickets in one state.
   */
  public function testTicketsOfOneStateAreListedTheFirstFiftyAndHowManyMore(): void {
    $project = $this->project();
    $other = $this->project('other');
    $desk = $this->manager();
    $agent = $this->agent($project);
    for ($number = 1; $number <= 53; $number++) {
      $this->cockpit->tickets->create($project, 'Ticket number ' . $number, 'feature');
    }
    $this->cockpit->tickets->move($project, 'TICKET-53', 'ready', $desk);
    $this->cockpit->tickets->create($other, 'Another project\'s secret plan', 'feature');
    $byState = ['type' => 'bar', 'title' => 'By state', 'source' => 'tickets-by-state', 'project' => 'demo'];
    $content = self::block('tickets', ['project' => 'demo', 'state' => 'backlog'])
      . "\n\nThen those that are ready.\n\n" . self::block('tickets', ['project' => 'demo', 'state' => 'ready'])
      . "\n\nThen those in review.\n\n" . self::block('tickets', ['project' => 'demo', 'state' => 'review'])
      . "\n\nAnd a chart.\n\n" . self::block('chart', $byState);
    $path = '/pages/' . self::whole($this->cockpit->pages->write(NULL, 'report', 'The board', '', '', $content, $desk)['id']);

    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', $path);
    self::assertResponseIsSuccessful();
    $lists = $crawler->filter('#page-content div.page-tickets');
    self::assertCount(3, $lists);
    $backlog = $lists->eq(0);
    self::assertCount(50, $backlog->filter('li'), 'the first fifty');
    self::assertSame('TICKET-1 Ticket number 1', $backlog->filter('li')->eq(0)->text(), 'each with its key and title');
    self::assertSame('/p/demo/tickets/TICKET-1', $backlog->filter('li a')->eq(0)->attr('href'));
    self::assertSame('TICKET-50 Ticket number 50', $backlog->filter('li')->eq(49)->text());
    self::assertSame('And 2 more.', $backlog->filter('.page-tickets__more')->text(), 'and how many more there are');
    self::assertSame('Backlog', $backlog->filter('.badge')->text());
    $ready = $lists->eq(1);
    self::assertSame(['TICKET-53 Ticket number 53'], $ready->filter('li')->each(static fn (Crawler $line): string => $line->text()));
    self::assertCount(0, $ready->filter('.page-tickets__more'), 'no such line when all are listed');
    self::assertCount(0, $lists->eq(2)->filter('li'));
    self::assertSame('No ticket of demo is in review.', $lists->eq(2)->filter('.page-tickets__none')->text());
    self::assertCount(1, $crawler->filter('#page-content figure.chart'));
    self::assertStringNotContainsString('secret plan', $crawler->filter('#page-content')->text());

    // A reader who is not in the project is shown the line, for the
    // tickets and for the chart whose figures are the project's.
    $this->browser->loginUser($this->member('sam', 'Sam', 'other'));
    $crawler = $this->browser->request('GET', $path);
    self::assertResponseIsSuccessful();
    $drawn = $crawler->filter('#page-content');
    self::assertCount(0, $drawn->filter('div.page-tickets, figure, li, a, table, svg'));
    self::assertSame(
      [self::NOTHING, self::NOTHING, self::NOTHING, self::NOTHING],
      $drawn->filter('p.page-component--nothing')->each(static fn (Crawler $line): string => $line->text()),
    );
    self::assertStringNotContainsString('Ticket number', $drawn->text());
    self::assertDoesNotMatchRegularExpression('/\b5[0-3]\b/', $drawn->text(), 'nor a count of them');

    // A state that is not one of the ticket states is refused.
    $before = $this->everything();
    $says = 'component block 1 of the page, "tickets", cannot be drawn: its "state" is "open", and a ticket is in one of backlog, ready, in_progress, review, done. '
      . 'It takes "project" (the project\'s slug; needed), "state" (one of backlog, ready, in_progress, review, done; needed). Nothing was saved.';
    $written = $this->tool($agent, 'page_write', [
      'kind' => 'report',
      'title' => 'T',
      'content' => self::block('tickets', ['project' => 'demo', 'state' => 'open']),
    ]);
    self::assertSame([TRUE, $says], [$written['error'], $written['text']]);
    $missing = $this->tool($agent, 'page_write', [
      'kind' => 'report',
      'title' => 'T',
      'content' => self::block('tickets', ['project' => 'demo']),
    ]);
    self::assertTrue($missing['error']);
    self::assertStringContainsString('its "state" is null, and a ticket is in one of backlog, ready, in_progress, review, done.', $missing['text']);
    $this->browser->request('GET', '/pages/new');
    $open = self::block('tickets', ['project' => 'demo', 'state' => 'open']);
    $this->browser->submitForm('Write it', ['title' => 'T', 'content' => $open]);
    self::assertSelectorTextContains('.flash--error', ucfirst($says));
    self::assertSame($before, $this->everything());
  }

  /**
   * One stylesheet, served by the cockpit, holds every component's styles.
   */
  public function testPageLinksOneStylesheetThatHoldsEveryComponentsStyles(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $chart = "```chart\n" . json_encode(self::BARS) . "\n```";
    $this->cockpit->pages->write($project, 'report', 'Report', '', '', $chart, $agent);
    $this->cockpit->pages->rewrite(1, 1, ['content' => "More.\n\n" . $chart], $agent);

    $this->browser->loginUser($this->member('rae', 'Rae'));
    $addresses = [];
    foreach (['/pages/1', '/pages/1/versions/1'] as $path) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful();
      self::assertCount(1, $crawler->filter('#page-content figure.chart'), $path);
      $links = $crawler->filter('head link[rel=stylesheet]')->each(static fn (Crawler $link): string => (string) $link->attr('href'));
      $ours = array_values(array_filter($links, static fn (string $href): bool => str_starts_with($href, '/pages/components.css')));
      self::assertCount(1, $ours, $path . ' links the one stylesheet of the components');
      self::assertCount(2, $links, 'beside the cockpit\'s own, and no other');
      $addresses[] = $ours[0];
    }
    self::assertSame($addresses[0], $addresses[1]);
    self::assertMatchesRegularExpression('#^/pages/components\.css\?v=[0-9a-f]{12}$#', $addresses[0]);

    $this->browser->request('GET', $addresses[0]);
    self::assertResponseIsSuccessful();
    $response = $this->browser->getResponse();
    self::assertStringStartsWith('text/css', (string) $response->headers->get('Content-Type'));
    $css = (string) $response->getContent();
    self::assertSame(self::service(PageComponents::class)->stylesheet(), $css);

    // The chart's styles are the file in the chart's folder, whole, and
    // the cockpit's own stylesheet has none of them.
    $folder = dirname(__DIR__) . '/src/Component/Chart';
    self::assertFileExists($folder . '/ChartComponent.php');
    self::assertFileExists($folder . '/chart.html.twig');
    $chartCss = trim((string) file_get_contents($folder . '/chart.css'));
    self::assertStringContainsString($chartCss, $css);
    self::assertStringNotContainsString('.chart', (string) file_get_contents(dirname(__DIR__) . '/public/cockpit.css'));
    // The colours a chart had: each series' class and the variable it takes.
    $colours = [
      'chart__s1' => '--ck-primary',
      'chart__s2' => '--ck-ok',
      'chart__s3' => '--ck-warn',
      'chart__s4' => '--ck-danger',
      'chart__s5' => '--ck-review',
      'chart__s6' => '--ck-neutral',
    ];
    foreach ($colours as $class => $variable) {
      self::assertStringContainsString(sprintf('.%s { --chart-colour: var(%s); }', $class, $variable), $css);
    }
    $rules = [
      '.chart__bar, .chart__dot { fill: var(--chart-colour); }',
      '.chart__grid { stroke: var(--ck-border-table); stroke-width: 1; }',
      '.chart__swatch {',
    ];
    foreach ($rules as $rule) {
      self::assertStringContainsString($rule, $css);
    }

    // The other components' styles, an extension's included; and not
    // those of a component that is not used.
    self::assertStringContainsString('.page-ticket {', $css);
    self::assertStringContainsString('.page-tickets__more', $css);
    self::assertStringContainsString('.page-component--nothing', $css);
    self::assertStringContainsString('.stamp { border: 1px dashed var(--ck-border); }', $css, 'an extension\'s component\'s styles');
    self::assertStringNotContainsString('.other-chart', $css);

    // The policy every page is sent with lets the cockpit's own sheet in.
    $this->browser->request('GET', '/pages/1');
    self::assertStringContainsString("style-src 'self'", (string) $this->browser->getResponse()->headers->get('Content-Security-Policy'));
  }

  /**
   * The tool lists the components and the sources, and only reads.
   */
  public function testToolListsComponentsAndSourcesAndPageGetAnswersTheBlockAsWritten(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $desk = $this->manager();
    $rae = $this->member('rae', 'Rae');
    $before = $this->everything();

    foreach ([$desk, $agent] as $seat) {
      $listed = self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $seat);
      $tools = array_column((array) self::dig($listed, 'result', 'tools'), NULL, 'name');
      self::assertArrayHasKey('page_components', $tools, $seat->role);
      self::assertTrue(self::dig($tools['page_components'], 'annotations', 'readOnlyHint'), 'it only reads');
      self::assertSame([], self::dig($tools['page_components'], 'inputSchema', 'required'));

      $answer = $this->tool($seat, 'page_components');
      self::assertFalse($answer['error'], $answer['text']);
      self::assertSame(['components', 'sources'], array_keys($answer['data']));
      $components = array_column((array) $answer['data']['components'], NULL, 'name');
      self::assertSame(['chart', 'ticket', 'tickets'], array_slice(array_keys($components), 0, 3));
      foreach ($components as $name => $component) {
        self::assertSame(['name', 'draws', 'takes', 'example', 'own'], array_keys((array) $component), (string) $name);
        self::assertStringStartsWith(sprintf("```component %s\n", $name), self::words(self::dig($component, 'example')));
        self::assertStringEndsWith("\n```", self::words(self::dig($component, 'example')));
        self::assertNotSame('', self::dig($component, 'draws'));
      }
      self::assertSame(
        [
          'name' => 'ticket',
          'draws' => 'One ticket as it is when the page is read: its key, its title and its state, with a link to it. A reader who is not in the ticket\'s project is shown a line that says there is nothing to show.',
          'takes' => [
            'project' => 'the slug of the ticket\'s project; needed',
            'key' => 'the ticket\'s key, as TICKET-12; needed',
          ],
          'example' => "```component ticket\n{\"project\": \"demo\", \"key\": \"TICKET-12\"}\n```",
          'own' => TRUE,
        ],
        $components['ticket'],
      );
      self::assertSame(['project', 'state'], array_keys((array) self::dig($components, 'tickets', 'takes')));
      self::assertSame(['type', 'title', 'unit', 'labels', 'series', 'source'], array_keys((array) self::dig($components, 'chart', 'takes')));
      self::assertTrue(self::dig($components, 'chart', 'own'));
      self::assertArrayHasKey('stamp', $components, 'an extension\'s component is listed');
      self::assertFalse(self::dig($components, 'stamp', 'own'), 'and is not the cockpit\'s own');
      self::assertSame(['words' => 'what the stamp says, one line'], self::dig($components, 'stamp', 'takes'));
      self::assertSame(
        [
          [
            'name' => 'tickets-by-state',
            'gives' => 'How many tickets a project has in each state (backlog, ready, in_progress, review, done), counted when the page is read. A reader who is not in the project is shown a line that says there is nothing to show.',
            'takes' => ['project' => 'the project\'s slug; needed'],
            'own' => TRUE,
          ],
        ],
        $answer['data']['sources'],
      );

      // Every example is a block a page may hold.
      foreach ($components as $component) {
        self::service(PageContent::class)->check(self::words(self::dig($component, 'example')));
      }
    }
    self::assertSame($before, $this->everything(), 'the tool wrote nothing');

    // page_get answers the content as it was written, its blocks not drawn.
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug');
    $content = "Before.\n\n" . self::block('ticket', ['project' => 'demo', 'key' => 'TICKET-1']) . "\n\n```chart\n" . json_encode(self::BARS) . "\n```";
    $written = $this->tool($agent, 'page_write', ['kind' => 'note', 'title' => 'T', 'content' => $content]);
    self::assertFalse($written['error'], $written['text']);
    $read = $this->tool($agent, 'page_get', ['id' => self::whole($written['data']['id'])]);
    self::assertSame($content, self::dig($read['data'], 'content'));
    self::assertStringNotContainsString('Fix the footer', $read['text']);
    self::assertStringNotContainsString('<', self::words(self::dig($read['data'], 'content')));

    // With Pages turned off the tool is not listed, and a call to it is
    // answered as a call to a tool there is none of.
    $was = [$_SERVER['COCKPIT_PAGES'] ?? NULL, $_ENV['COCKPIT_PAGES'] ?? NULL];
    try {
      self::ensureKernelShutdown();
      $_SERVER['COCKPIT_PAGES'] = $_ENV['COCKPIT_PAGES'] = '0';
      $browser = static::createClient();
      $browser->loginUser($rae);
      self::assertFalse(self::service(Pages::class)->on());
      foreach ([$desk, $agent] as $seat) {
        $listed = self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $seat);
        $names = array_column((array) self::dig($listed, 'result', 'tools'), 'name');
        self::assertContains('ticket_list', $names);
        self::assertNotContains('page_components', $names, $seat->role);
        $ask = static fn (string $name): array => (array) self::service(Server::class)->handle([
          'jsonrpc' => '2.0',
          'id' => 1,
          'method' => 'tools/call',
          'params' => ['name' => $name, 'arguments' => []],
        ], $seat);
        $called = $ask('page_components');
        self::assertSame(-32602, self::dig($called, 'error', 'code'));
        self::assertSame(
          str_replace('no_such_tool', 'page_components', self::words(self::dig($ask('no_such_tool'), 'error', 'message'))),
          self::dig($called, 'error', 'message'),
          'as a tool that is not there is answered',
        );
      }
      $browser->request('GET', '/pages/components.css');
      self::assertSame(404, $browser->getResponse()->getStatusCode(), 'and the stylesheet has no address');
    }
    finally {
      unset($_SERVER['COCKPIT_PAGES'], $_ENV['COCKPIT_PAGES']);
      if ($was[0] !== NULL) {
        $_SERVER['COCKPIT_PAGES'] = $was[0];
      }
      if ($was[1] !== NULL) {
        $_ENV['COCKPIT_PAGES'] = $was[1];
      }
      self::ensureKernelShutdown();
      $this->browser = static::createClient();
      $this->cockpit = self::service(Cockpit::class);
    }
  }

  /**
   * A component that is gone is shown as code, and one that fails as a line.
   */
  public function testComponentThatIsGoneIsShownAsCodeAndOneThatFailsLeavesOneLine(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $pages = $this->cockpit->pages;
    $this->browser->loginUser($this->member('rae', 'Rae'));

    // A row that names a component there is no longer.
    $id = self::whole($pages->write($project, 'note', 'Old', '', '', 'Words.', $agent)['id']);
    $this->rowHolds($id, "Before it.\n\n" . self::block('calendar', ['month' => 'May']) . "\n\nAfter it.");
    $crawler = $this->browser->request('GET', '/pages/' . $id);
    self::assertResponseIsSuccessful();
    $drawn = $crawler->filter('#page-content');
    self::assertSame(['p', 'pre', 'p'], $drawn->children()->each(static fn (Crawler $child): string => $child->nodeName()));
    self::assertSame('{"month":"May"}', trim($drawn->filter('pre code')->text()), 'the block is shown as the code it is');
    self::assertSame('After it.', $drawn->children()->eq(2)->text());

    // So is a block whose attributes its component no longer takes.
    $this->rowHolds($id, self::block('ticket', ['project' => 'demo', 'number' => 1]));
    $crawler = $this->browser->request('GET', '/pages/' . $id);
    self::assertSame('{"project":"demo","number":1}', trim($crawler->filter('#page-content pre code')->text()));

    // A component that fails while it draws: the page saves, and is read.
    $logged = count(self::service(Lines::class)->lines);
    $failing = self::whole($pages->write($project, 'note', 'Faulty', '', '', "Before it.\n\n```component broken\n```\n\nAfter it.\n\n```component stamp\n```", $agent)['id']);
    $crawler = $this->browser->request('GET', '/pages/' . $failing);
    self::assertResponseIsSuccessful();
    $drawn = $crawler->filter('#page-content');
    self::assertSame(['p', 'p', 'p', 'p'], $drawn->children()->each(static fn (Crawler $child): string => $child->nodeName()));
    self::assertSame('page-component page-component--failed', $drawn->children()->eq(1)->attr('class'));
    self::assertSame('This part of the page could not be drawn.', $drawn->children()->eq(1)->text(), 'one line in its place');
    self::assertSame('Before it.', $drawn->children()->eq(0)->text());
    self::assertSame('After it.', $drawn->children()->eq(2)->text(), 'the rest of the page is drawn');
    self::assertSame('Stamped', $drawn->filter('p.stamp')->text(), 'the components after it too');
    self::assertStringNotContainsString('the stand-in fails', (string) $this->browser->getResponse()->getContent(), 'the reader is not told why');
    $lines = array_slice(self::service(Lines::class)->lines, $logged);
    self::assertCount(1, $lines, 'the failure is written to the cockpit\'s log, once: the page drew when it was read and not when it was saved');
    self::assertStringStartsWith('error ', $lines[0]);
    self::assertStringContainsString('"component":"broken"', $lines[0]);
    self::assertStringContainsString('the stand-in fails, as a component with a fault would', $lines[0]);
  }

  /**
   * Only a page draws a component: anywhere else the block is code.
   */
  public function testBlockInTicketCommentSpecOrKnowledgeEntryIsShownAsCode(): void {
    $project = $this->project();
    $desk = $this->manager();
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug');
    $block = self::block('ticket', ['project' => 'demo', 'key' => 'TICKET-1']);
    $byState = ['type' => 'bar', 'title' => 'By state', 'source' => 'tickets-by-state', 'project' => 'demo'];
    $chart = self::block('chart', $byState);
    $text = "Words.\n\n" . $block . "\n\n" . $chart;
    $this->cockpit->tickets->create($project, 'A ticket with a block', 'feature', $text);
    $this->cockpit->tickets->comment($project, 'TICKET-2', $text, $desk);
    $this->cockpit->specs->save($project, 'the-spec', 'The spec', $text, $desk);
    $entry = $this->cockpit->knowledge->add($project, 'decision', 'An entry', $text, '', 'desk');

    $this->browser->loginUser($this->member('rae', 'Rae'));
    $paths = [
      '/p/demo/tickets/TICKET-2' => 4,
      '/p/demo/specs/the-spec' => 2,
      '/p/demo/knowledge/' . self::whole($entry['id']) => 2,
    ];
    foreach ($paths as $path => $blocks) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful();
      $body = $crawler->filter('.page-body');
      self::assertCount(0, $body->filter('.page-ticket, figure.chart, svg.chart__drawing, .page-component'), $path . ' draws no component');
      $code = $body->filter('.prose pre code')->each(static fn (Crawler $shown): string => trim($shown->text()));
      self::assertCount($blocks, $code, $path . ' shows each block as code');
      self::assertContains('{"project":"demo","key":"TICKET-1"}', $code);
      self::assertStringNotContainsString('Fix the footer', $body->filter('.prose')->text());
      self::assertCount(0, $crawler->filter('head link[href*="components.css"]'));
    }
  }

  /**
   * A person saves a page that holds a block on the form: it is kept whole.
   *
   * What the editor does with the block between its two modes is the
   * editor's, in a browser, and no test here runs it. This is the rest:
   * the form shows the block in its box, and the box, posted back with the
   * line ends a browser sends, is saved with the same first line and the
   * same attributes, and drawn.
   */
  public function testFormShowsBlockInItsBoxAndSavesItWithTheSameFirstLineAndAttributes(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug');
    $ticket = "```component ticket\n{\"project\": \"demo\", \"key\": \"TICKET-1\"}\n```";
    $chart = "```component chart\n{\"type\": \"bar\", \"title\": \"By state\", \"source\": \"tickets-by-state\", \"project\": \"demo\"}\n```";
    $content = "Before.\n\n" . $ticket . "\n\nBetween.\n\n" . $chart;
    $this->cockpit->pages->write($project, 'note', 'A note', '', '', $content, $agent);

    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', '/pages/1/edit');
    self::assertResponseIsSuccessful();
    $box = (string) $crawler->filter('textarea#content[data-page-editor]')->getNode(0)?->textContent;
    self::assertSame($content, $box, 'the box the editor takes holds the blocks as they were written');

    $this->browser->submitForm('Save', ['content' => str_replace("\n", "\r\n", $box) . "\r\n\r\nAfter."]);
    self::assertResponseRedirects('/pages/1');
    $saved = $this->cockpit->unit->em->getConnection()->fetchOne('SELECT content FROM pages WHERE id = 1');
    self::assertSame($content . "\n\nAfter.", $saved);
    self::assertStringContainsString($ticket, self::words($saved), 'the same first line and the same attributes');
    self::assertStringContainsString($chart, self::words($saved));
    $crawler = $this->browser->followRedirect();
    self::assertSame(
      ['p', 'p', 'p', 'figure', 'p'],
      $crawler->filter('#page-content')->children()->each(static fn (Crawler $child): string => $child->nodeName()),
      'and the page draws the components as before',
    );
    self::assertSame('TICKET-1', $crawler->filter('#page-content p.page-ticket a')->text());
    self::assertSame('By state', $crawler->filter('#page-content figure.chart figcaption')->text());
  }

  /**
   * Puts content in a page's row past the rule that checks it.
   *
   * As a row is that was written before a component was taken away.
   */
  private function rowHolds(int $id, string $content): void {
    $em = $this->cockpit->unit->em;
    $em->getConnection()->executeStatement('UPDATE pages SET content = ? WHERE id = ?', [$content, $id]);
    $page = $em->find(Page::class, $id);
    self::assertNotNull($page);
    $em->refresh($page);
  }

  /**
   * A component's block, whole.
   *
   * @param string $name
   *   The component.
   * @param array<string, mixed> $attributes
   *   Its attributes.
   */
  private static function block(string $name, array $attributes): string {
    return sprintf("```component %s\n%s\n```", $name, json_encode($attributes));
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
      'params' => ['name' => $tool, 'arguments' => $arguments === [] ? new \stdClass() : $arguments],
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
