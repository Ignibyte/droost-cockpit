<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Health;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Tests\Extension\CalendarNav;
use Droost\Cockpit\Tests\Extension\FreezeListener;
use Droost\Cockpit\Tests\Extension\RemovalListener;

/**
 * Each socket an extension plugs into, with a stand-in extension plugged in.
 *
 * The stand-ins are in tests/Extension. They are found the way a class in
 * the cockpit's extensions/ folder is: by what they implement.
 */
final class ExtensionTest extends CockpitTestCase {

  /**
   * A listener refuses a move, whoever asks for it, and nothing is kept.
   */
  public function testListenerRefusesMove(): void {
    $project = $this->project();
    $desk = $this->manager();
    $agent = $this->agent($project);
    $this->cockpit->tickets->create($project, 'Ship the banner [frozen]', 'feature');
    foreach (['ready', 'in_progress', 'review'] as $to) {
      $this->cockpit->tickets->move($project, 'TICKET-1', $to, $desk);
    }

    try {
      $this->cockpit->tickets->move($project, 'TICKET-1', 'done', $desk);
      self::fail('the extension\'s listener refuses the move');
    }
    catch (CockpitError $refused) {
      self::assertSame(
        [409, 'TICKET-1 is frozen until the release: an extension says so.'],
        [$refused->status, $refused->getMessage()],
      );
    }
    self::assertSame('review', $this->cockpit->tickets->get($project, 'TICKET-1')['status']);

    // Through an MCP tool the refusal is the tool's answer.
    $answer = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => ['name' => 'ticket_move', 'arguments' => ['ticket' => 'TICKET-1', 'to' => 'done']],
    ], $desk);
    self::assertTrue(self::dig($answer, 'result', 'isError'));
    $said = self::dig($answer, 'result', 'content', 0, 'text');
    self::assertIsString($said);
    self::assertStringContainsString('frozen until the release', $said);

    // A run's own move that a listener refuses is noted, and its events kept.
    $this->cockpit->tickets->create($project, 'Another [frozen] one', 'feature');
    $this->cockpit->tickets->move($project, 'TICKET-2', 'ready', $desk);
    $kept = $this->cockpit->runs->ingest($project, $agent, [
      self::event(1, 'run.started', [], 'run-x', 'TICKET-2'),
      self::event(2, 'run.completed', [], 'run-x', 'TICKET-2'),
    ]);
    self::assertSame(['accepted' => 2, 'duplicates' => 0], $kept);
    self::assertSame('review', $this->cockpit->tickets->get($project, 'TICKET-2')['status'], 'review is not done: the listener lets it through');
  }

  /**
   * A listener hears of a move only once it is kept.
   */
  public function testListenerHearsWhatWasKept(): void {
    $project = $this->project();
    $desk = $this->manager();
    $agent = $this->agent($project);
    $listener = self::service(FreezeListener::class);
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
    self::assertSame(['TICKET-1 backlog>ready'], $listener->heard);

    // A batch that is refused whole moves nothing, and says nothing.
    try {
      $this->cockpit->runs->ingest($project, $agent, [self::event(1, 'run.started'), ['type' => 'phase.began']]);
      self::fail('an event with no event_id refuses the batch');
    }
    catch (CockpitError) {
      self::assertSame(['TICKET-1 backlog>ready'], $listener->heard);
    }
    $this->cockpit->runs->ingest($project, $agent, [self::event(1, 'run.started')]);
    self::assertSame(['TICKET-1 backlog>ready', 'TICKET-1 ready>in_progress'], $listener->heard);
  }

  /**
   * A listener hears each removal once it is kept, and never a refused one.
   */
  public function testListenerHearsEachRemoval(): void {
    $project = $this->project();
    $agent = $this->agent($project, 'demo-agent');
    $operator = new Operator();
    $listener = self::service(RemovalListener::class);
    $this->cockpit->tickets->create($project, 'One', 'feature', '', $operator);
    $this->cockpit->tickets->create($project, 'Two', 'feature', '', $operator);
    $this->cockpit->tickets->update($project, 'TICKET-2', ['waits_on' => ['TICKET-1']], $operator);
    $this->cockpit->specs->save($project, '', 'A page', 'Words.', $operator);

    // Refused: another ticket waits on it; and an agent's seat removes
    // nothing.
    foreach ([
      fn () => $this->cockpit->tickets->remove($project, 'TICKET-1', $operator),
      fn () => $this->cockpit->specs->remove($project, 'a-page', $agent),
    ] as $refused) {
      try {
        $refused();
        self::fail('the removal is refused');
      }
      catch (CockpitError) {
        self::assertSame([], $listener->heard);
      }
    }

    $this->cockpit->tickets->remove($project, 'TICKET-2', $operator, 'Filed twice.');
    self::assertSame(['ticket TICKET-2 in demo by operator'], $listener->heard);
    $this->cockpit->specs->remove($project, 'a-page', $operator);
    $this->cockpit->seats->revoke('demo-agent', $operator);
    $this->cockpit->projects->remove('demo', $operator);
    self::assertSame([
      'ticket TICKET-2 in demo by operator',
      'spec a-page in demo by operator',
      'seat demo-agent in demo by operator',
      'project demo in demo by operator',
    ], $listener->heard);
  }

  /**
   * A change that is undone later in the same unit is never heard.
   */
  public function testUndoneChangeIsNeverHeard(): void {
    $project = $this->project();
    $desk = $this->manager();
    $listener = self::service(FreezeListener::class);
    $this->cockpit->tickets->create($project, 'One', 'feature');

    $thrown = NULL;
    try {
      $this->cockpit->unit->atomic(function () use ($project, $desk): void {
        $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $desk);
        throw new \RuntimeException('a later step of the same change failed');
      });
    }
    catch (\RuntimeException $failed) {
      $thrown = $failed->getMessage();
    }
    self::assertSame('a later step of the same change failed', $thrown, 'the unit throws what its work threw');

    self::assertSame([], $listener->heard, 'the move was undone, so no listener was told of it');
    $kept = $this->cockpit->unit->em->getConnection()->fetchOne("SELECT status FROM tickets WHERE ticket_key = 'TICKET-1'");
    self::assertSame('backlog', $kept);
    self::assertSame(1, $this->rows('ticket_log'), 'and its log has only that it was filed');
  }

  /**
   * A provider's tool is listed and called like the cockpit's own.
   */
  public function testProviderAddsTool(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $server = self::service(Server::class);

    $listed = $server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $agent);
    $names = array_column((array) self::dig($listed, 'result', 'tools'), 'name');
    self::assertContains('release_calendar', $names);
    self::assertContains('ticket_list', $names, 'beside the cockpit\'s own');

    $called = $server->handle([
      'jsonrpc' => '2.0',
      'id' => 2,
      'method' => 'tools/call',
      'params' => ['name' => 'release_calendar', 'arguments' => ['after' => '2026-11-01']],
    ], $agent);
    self::assertFalse(self::dig($called, 'result', 'isError'));
    $text = self::dig($called, 'result', 'content', 0, 'text');
    self::assertIsString($text);
    self::assertSame(['next' => '2026-12-01', 'asked_by' => 'agent', 'after' => '2026-11-01'], json_decode($text, TRUE));
  }

  /**
   * A panel, a link, a ticket panel and a health check each show.
   */
  public function testPagesShowWhatExtensionsAdd(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'The footer overlaps', 'bug');
    $this->cockpit->tickets->create($project, 'A feature', 'feature');
    $slow = $this->cockpit->seats->create('slow-one', Seat::AGENT, $project, 'old-laptop')['seat'];
    $person = $this->member();
    $this->cockpit->tickets->create($project, 'The new logo [embargo]', 'feature', 'Swap the logo in the header and the footer.');
    $this->cockpit->tickets->move($project, 'TICKET-3', 'ready', $person);
    self::assertNull($this->cockpit->queue->next($slow, [])['ticket'], 'an extension\'s check keeps a ticket out of an agent\'s hands');
    $this->browser->loginUser($person);

    $this->browser->request('GET', '/');
    self::assertSelectorTextContains('#panel-release-note', 'The next release is on 1 December.');
    self::assertSelectorTextContains('.nav', 'Release calendar');

    $this->browser->request('GET', '/p/demo/tickets/TICKET-1');
    self::assertSelectorTextContains('.grid--side > aside', 'Bugs go out with the next patch release.');
    $this->browser->request('GET', '/p/demo/tickets/TICKET-2');
    self::assertStringNotContainsString('next patch release', (string) $this->browser->getResponse()->getContent());

    $health = self::service(Health::class)->of($slow);
    self::assertSame('warn', $health['level']);
    self::assertContains('It runs on the old laptop, which is slow.', array_map(static fn ($finding): string => $finding->text, $health['findings']));

    // The Queue page says why the extension's check keeps the ticket back;
    // with the embargo lifted, the agent is given it.
    $this->browser->request('GET', '/p/demo/queue');
    self::assertSelectorTextContains('#queue-TICKET-3', 'It is under embargo until the announcement.');
    $this->cockpit->tickets->update($project, 'TICKET-3', ['title' => 'The new logo'], $this->manager('desk'));
    $again = $this->cockpit->seats->byName('slow-one');
    self::assertNotNull($again);
    self::assertSame('TICKET-3', self::dig($this->cockpit->queue->next($again, []), 'ticket', 'id'));

    $this->browser->request('GET', '/extensions');
    self::assertSelectorTextContains('.page-body', 'Droost\Cockpit\Tests\Extension\EmbargoCheck');
    self::assertSelectorTextContains('.page-body', 'Droost\Cockpit\Tests\Extension\StuckListener::onStuck');
    self::assertSelectorTextContains('.page-body', 'Droost\Cockpit\Tests\Extension\HelloTools');
    self::assertSelectorTextContains('.page-body', 'Droost\Cockpit\Tests\Extension\FreezeListener::onMoving');
    self::assertSelectorTextContains('.page-body', 'release_calendar');
  }

  /**
   * A class in a folder with its template and stylesheet is a component.
   */
  public function testFolderWithClassTemplateAndStylesheetIsComponentOfPage(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $folder = __DIR__ . '/Extension/Stamp';
    $holds = array_values(array_diff((array) scandir($folder), ['.', '..']));
    self::assertSame(['StampComponent.php', 'stamp.css', 'stamp.html.twig'], $holds, 'the folder holds the class, the stylesheet and the template');
    self::assertStringNotContainsString('Stamp', (string) file_get_contents(dirname(__DIR__) . '/config/services.yaml'), 'and it is on no list');

    // A page that names it is saved, by a tool.
    $content = "Before.\n\n```component stamp\n" . json_encode(['words' => '<b onclick="x()">Seen</b> & <script>noted</script>']) . "\n```\n\nAfter.";
    $written = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => [
        'name' => 'page_write',
        'arguments' => ['kind' => 'note', 'title' => 'Stamped', 'content' => $content],
      ],
    ], $agent);
    self::assertFalse(self::dig($written, 'result', 'isError'), self::words(self::dig($written, 'result', 'content', 0, 'text')));

    // It is drawn from its template, with the attributes and the reader.
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', '/pages/1');
    self::assertResponseIsSuccessful();
    $drawn = $crawler->filter('#page-content');
    self::assertSame(['p', 'p', 'p'], $drawn->children()->each(static fn ($child): string => $child->nodeName()));
    $stamp = $drawn->filter('p.stamp');
    self::assertCount(1, $stamp, 'drawn from the template in its folder');
    self::assertSame('Rae', $stamp->attr('data-by'), 'with who is reading');
    self::assertSame('yes', $stamp->attr('data-person'));
    // A word of an attribute that holds markup is drawn as text.
    self::assertSame('<b onclick="x()">Seen</b> & <script>noted</script>', $stamp->text());
    self::assertCount(0, $drawn->filter('b, script, [onclick]'));
    self::assertStringContainsString('&lt;b onclick=&quot;x()&quot;&gt;Seen&lt;/b&gt; &amp; &lt;script&gt;', (string) $this->browser->getResponse()->getContent());

    // Another reader, another stamp: it is drawn at each read.
    $this->browser->loginUser($this->member('sam', 'Sam'));
    self::assertSame('Sam', $this->browser->request('GET', '/pages/1')->filter('#page-content p.stamp')->attr('data-by'));

    // Its attributes are held to what it takes when the page is saved.
    try {
      $this->cockpit->pages->write($project, 'note', 'T', '', '', "```component stamp\n{\"colour\": \"red\"}\n```", $agent);
      self::fail('an attribute the extension\'s component does not take is refused');
    }
    catch (CockpitError $refused) {
      self::assertSame(
        'component block 1 of the page, "stamp", cannot be drawn: it has "colour", which it does not take. It takes "words" (what the stamp says, one line). Nothing was saved.',
        $refused->getMessage(),
      );
    }

    // And its stylesheet is served in the one the page links.
    $href = (string) $crawler->filter('head link[href^="/pages/components.css"]')->attr('href');
    $this->browser->request('GET', $href);
    self::assertStringContainsString(trim((string) file_get_contents($folder . '/stamp.css')), (string) $this->browser->getResponse()->getContent());
  }

  /**
   * The Extensions page lists the components, and the cockpit's keeps its name.
   */
  public function testExtensionsPageListsComponentsAndCockpitsOwnKeepsItsName(): void {
    $project = $this->project();
    $agent = $this->agent($project);
    $figures = ['type' => 'bar', 'title' => 'T', 'labels' => ['A'], 'series' => [['name' => 'S', 'values' => [1]]]];
    $this->cockpit->pages->write($project, 'report', 'Report', '', '', "```chart\n" . json_encode($figures) . "\n```\n\n```component chart\n" . json_encode($figures) . "\n```", $agent);

    // A page that names `chart` is drawn by the cockpit's.
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', '/pages/1');
    self::assertCount(2, $crawler->filter('#page-content figure.chart svg.chart__drawing'));
    self::assertCount(0, $crawler->filter('.other-chart'));
    self::assertStringNotContainsString('An extension\'s chart', (string) $this->browser->getResponse()->getContent());

    $crawler = $this->browser->request('GET', '/extensions');
    self::assertResponseIsSuccessful();
    $card = $crawler->filter('.card')->reduce(static fn ($one): bool => $one->filter('.card__title')->count() > 0 && $one->filter('.card__title')->text() === 'Components of a page');
    self::assertCount(1, $card);
    $rows = [];
    foreach ($card->filter('tbody tr')->each(static fn ($row): array => $row->children()->each(static fn ($cell): string => $cell->text())) as $row) {
      $rows[$row[1]] = [$row[0], $row[2]];
    }
    self::assertSame(['chart', 'the cockpit\'s'], $rows['Droost\\Cockpit\\Component\\Chart\\ChartComponent'] ?? NULL, 'each with its name and its class');
    self::assertSame(['ticket', 'the cockpit\'s'], $rows['Droost\\Cockpit\\Component\\Ticket\\TicketComponent'] ?? NULL);
    self::assertSame(['tickets', 'the cockpit\'s'], $rows['Droost\\Cockpit\\Component\\Tickets\\TicketsComponent'] ?? NULL);
    self::assertSame(['stamp', 'extension'], $rows['Droost\\Cockpit\\Tests\\Extension\\Stamp\\StampComponent'] ?? NULL, 'one that is not the cockpit\'s own is marked');
    self::assertSame(['chart', 'not used extension'], $rows['Droost\\Cockpit\\Tests\\Extension\\OtherChart\\OtherChart'] ?? NULL, 'and one whose name the cockpit\'s has is said to be not used');
    self::assertSame((string) count($rows), $card->filter('.card__actions')->text());
    $sources = $crawler->filter('.card')->reduce(static fn ($one): bool => $one->filter('.card__title')->count() > 0 && $one->filter('.card__title')->text() === 'Sources of a chart');
    self::assertSame(['tickets-by-state', 'Droost\\Cockpit\\Component\\Source\\TicketsByState', 'the cockpit\'s'], $sources->filter('tbody tr')->eq(0)->children()->each(static fn ($cell): string => $cell->text()));
  }

  /**
   * An extension has the rule about who sees a project with no code for it.
   */
  public function testExtensionIsGivenOnlyProjectsPersonMayUse(): void {
    $this->cockpit->projects->create('demo', 'Demo Site');
    $this->cockpit->projects->create('other', 'Other Site');
    $rae = $this->member('rae', 'Rae');
    $kit = $this->person('kit', 'Kit');
    $ann = $this->person('ann', 'Ann', TRUE);
    $nav = self::service(CalendarNav::class);
    $said = fn (string $id): string => trim($this->browser->getCrawler()->filter($id)->text(''));
    $whole = fn (): string => (string) $this->browser->getResponse()->getContent();

    // A page that takes its project from WebController::project().
    $this->browser->loginUser($rae);
    $this->browser->request('GET', '/p/demo/release-calendar');
    self::assertResponseIsSuccessful();
    self::assertSame('Releases of Demo Site.', $said('#releases'));
    $this->browser->request('GET', '/p/other/release-calendar');
    self::assertResponseStatusCodeSame(404);
    $name = $this->cockpit->projects->bySlug('other')->name;
    self::assertStringNotContainsString($name, $whole());
    self::assertStringContainsString('No project other.', $whole());
    $this->browser->request('GET', '/p/nowhere/release-calendar');
    self::assertResponseStatusCodeSame(404);
    self::assertStringContainsString('No project nowhere.', $whole());

    // What Twig and the workbench give it, and what its panel and its
    // navigation provider are handed.
    $this->browser->request('GET', '/release-calendar');
    self::assertSame(['demo', 'demo', 'demo'], [$said('#twig-current'), $said('#twig-all'), $said('#workbench-all')]);
    $this->browser->request('GET', '/');
    self::assertSame('For Demo Site.', $said('#release-for'));
    $this->browser->request('GET', '/questions');
    self::assertSame(['demo'], array_values(array_unique($nav->handed)));

    // The project a person looked at last is not kept once they are out.
    $this->cockpit->members->add($this->cockpit->projects->bySlug('other'), $this->cockpit->people->entity('rae'), new Operator());
    $this->browser->request('GET', '/p/other/release-calendar');
    self::assertSame('Releases of Other Site.', $said('#releases'));
    $this->browser->request('GET', '/release-calendar');
    $given = [$said('#twig-current'), $said('#twig-all'), $said('#workbench-all')];
    self::assertSame(['other', 'demo other', 'demo other'], $given);
    $this->browser->request('GET', '/');
    self::assertSame('For Demo Site, Other Site.', $said('#release-for'));
    self::assertSame('other', end($nav->handed));
    $this->cockpit->members->remove($this->cockpit->projects->bySlug('other'), $this->cockpit->people->entity('rae'), new Operator());
    $nav->handed = [];
    $this->browser->request('GET', '/release-calendar');
    self::assertSame(['demo', 'demo', 'demo'], [$said('#twig-current'), $said('#twig-all'), $said('#workbench-all')]);
    $this->browser->request('GET', '/');
    self::assertSame('For Demo Site.', $said('#release-for'));
    self::assertSame(['demo'], array_values(array_unique($nav->handed)));

    // In no project, an extension is given none.
    $nav->handed = [];
    $this->browser->loginUser($kit);
    $this->browser->request('GET', '/release-calendar');
    self::assertSame(['none', '', ''], [$said('#twig-current'), $said('#twig-all'), $said('#workbench-all')]);
    $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertSame('', $said('#release-for'));
    self::assertStringNotContainsString('Demo Site', $whole());
    self::assertSame([''], array_values(array_unique($nav->handed)));
    $this->browser->request('GET', '/p/demo/release-calendar');
    self::assertResponseStatusCodeSame(404);

    // An admin is given every project.
    $nav->handed = [];
    $this->browser->loginUser($ann);
    $this->browser->request('GET', '/p/other/release-calendar');
    self::assertSame('Releases of Other Site.', $said('#releases'));
    $this->browser->request('GET', '/release-calendar');
    $given = [$said('#twig-current'), $said('#twig-all'), $said('#workbench-all')];
    self::assertSame(['other', 'demo other', 'demo other'], $given);
    $this->browser->request('GET', '/');
    self::assertSame('For Demo Site, Other Site.', $said('#release-for'));
    self::assertSame(['other'], array_values(array_unique($nav->handed)));
  }

}
