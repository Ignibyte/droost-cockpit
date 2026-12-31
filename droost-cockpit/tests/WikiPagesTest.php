<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * A project's wiki on its Knowledge page, and a wiki page on its own.
 */
final class WikiPagesTest extends CockpitTestCase {

  /**
   * A page as droost writes one: a block at its head, then the text.
   */
  private const NEWS = "---\ntype: module\ntitle: News listing\ndescription: How the site lists its news.\ntimestamp: 2026-12-01T09:30:00Z\nsources:\n  - path: web/modules/custom/harbour_news/harbour_news.module\n    hash: 3f2a9c51d07e\n---\n# harbour_news\n\nNews is a view, **twelve** to a page, newest first by its lighthouse date.\n";

  /**
   * What the cards of a page list: each card's title, then its links' words.
   *
   * @return array<string, list<string>>
   *   Card => the words of its links.
   */
  private static function cards(Crawler $crawler): array {
    $cards = [];
    foreach ($crawler->filter('.page-body .card') as $card) {
      $card = new Crawler($card);
      $cards[trim($card->filter('.card__title')->text())] = $card->filter('tbody a')->each(static fn (Crawler $link): string => trim($link->text()));
    }
    return $cards;
  }

  /**
   * The wiki pages are on a card of their own, each by its title.
   */
  public function testWikiPagesAreOnCardOfTheirOwn(): void {
    $project = $this->project();
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $knowledge = $this->cockpit->knowledge;
    $knowledge->putDocument($project, 'docs/wiki/modules/news.md', self::NEWS);
    $knowledge->putDocument($project, 'droost/wiki/site.md', "# The site\n\nEvents are listed at /events.\n");
    $knowledge->putDocument($project, 'droost/wiki/bare.md', "Only a line.\n");
    $knowledge->putDocument($project, 'droost/wiki/map.yml', "pages:\n  - site.md\n");
    $knowledge->putDocument($project, 'AGENTS.md', "# Rules\n");

    $crawler = $this->browser->request('GET', '/p/demo/knowledge');

    self::assertResponseIsSuccessful();
    $cards = self::cards($crawler);
    self::assertSame(['Entries', 'Wiki', 'The project\'s documents'], array_keys($cards));
    self::assertSame(['News listing', 'droost/wiki/bare.md', 'The site'], $cards['Wiki'], 'by the block\'s title, by its path, by its first heading');
    self::assertSame(['AGENTS.md', 'droost/wiki/map.yml'], $cards['The project\'s documents']);
    $wiki = $crawler->filter('.page-body .card')->eq(1);
    self::assertSame('/p/demo/documents/docs/wiki/modules/news.md', $wiki->filter('tbody a')->first()->attr('href'));
    self::assertSame(['read just now', 'read just now', 'read just now'], $wiki->filter('tbody td.table__num')->each(static fn (Crawler $cell): string => trim($cell->text())));
    self::assertContains('wiki', $crawler->filter('#kind option')->each(static fn (Crawler $option): string => $option->text()));
  }

  /**
   * A project with no wiki page says so, and how one is read.
   */
  public function testCardSaysWhenNoWikiPageWasRead(): void {
    $project = $this->project();
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $this->cockpit->knowledge->putDocument($project, 'droost/wiki/map.yml', "pages: []\n");

    $crawler = $this->browser->request('GET', '/p/demo/knowledge');

    $wiki = $crawler->filter('.page-body .card')->eq(1);
    self::assertSame('Wiki', trim($wiki->filter('.card__title')->text()));
    self::assertCount(0, $wiki->filter('tbody a'));
    self::assertSame('No wiki page has been read.', trim($wiki->filter('.empty__title')->text()));
    foreach (['cockpit project:sync', 'droost/wiki/', 'docs/wiki/'] as $words) {
      self::assertStringContainsString($words, $wiki->filter('.empty__text')->text());
    }
  }

  /**
   * A wiki page opens by its title, with its dates and without its block.
   */
  public function testWikiPageOpensWithoutTheBlockAtItsHead(): void {
    $project = $this->project();
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $this->cockpit->knowledge->putDocument($project, 'docs/wiki/modules/news.md', self::NEWS);
    $this->cockpit->knowledge->putDocument($project, 'droost/wiki/site.md', "# The site\n\nEvents are listed at /events.\n");
    $this->cockpit->knowledge->putDocument($project, 'docs/notes.md', "---\ntitle: Kept as it was\n---\n# Notes\n");

    $crawler = $this->browser->request('GET', '/p/demo/documents/docs/wiki/modules/news.md');

    self::assertResponseIsSuccessful();
    self::assertSame('News listing', trim($crawler->filter('h1.page-title')->text()));
    self::assertStringStartsWith('News listing', trim($crawler->filter('title')->text()));
    $subtitle = $crawler->filter('.page-subtitle')->text();
    self::assertStringContainsString('docs/wiki/modules/news.md', $subtitle);
    self::assertStringContainsString('read just now', $subtitle);
    self::assertStringContainsString('written 2026-12-01 09:30 UTC', $subtitle);
    $prose = $crawler->filter('.page-body .prose');
    self::assertSame('harbour_news', $prose->filter('h1')->text());
    self::assertSame('twelve', $prose->filter('strong')->text(), 'the text is drawn as Markdown');
    $html = (string) $this->browser->getResponse()->getContent();
    $block = [
      'type: module',
      'description:',
      'How the site lists its news.',
      'timestamp:',
      'sources:',
      'harbour_news.module',
      '3f2a9c51d07e',
      'title: News listing',
    ];
    foreach ($block as $line) {
      self::assertStringNotContainsString($line, $html, 'no line of the block is drawn');
    }

    // A page with no block has no date it was written.
    $crawler = $this->browser->request('GET', '/p/demo/documents/droost/wiki/site.md');
    self::assertSame('The site', trim($crawler->filter('h1.page-title')->text()));
    self::assertStringNotContainsString('written', $crawler->filter('.page-subtitle')->text());
    // A document that is no wiki page is drawn as it was, by its path.
    $crawler = $this->browser->request('GET', '/p/demo/documents/docs/notes.md');
    self::assertSame('docs/notes.md', trim($crawler->filter('h1.page-title')->text()));
    self::assertStringContainsString('Kept as it was', $crawler->filter('.page-body')->text());
  }

  /**
   * Raw HTML in a page is text, and a block that is no YAML breaks nothing.
   */
  public function testRawHtmlIsTextAndBrokenBlockStillOpens(): void {
    $project = $this->project();
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $knowledge = $this->cockpit->knowledge;
    $knowledge->putDocument($project, 'droost/wiki/raw.md', "---\ntitle: \"<img src=t onerror=alert(1)>\"\n---\n# Raw\n\n<script>alert(2)</script>\n\n<img src=k onerror=alert(3)>\n");
    $knowledge->putDocument($project, 'droost/wiki/broken.md', "---\ntitle: [not: closed\n  : :\n---\n# Still opens\n\nText of the page.\n");
    $knowledge->putDocument($project, 'droost/wiki/nameless.md', "---\ntitle: [not: closed\n---\nText of the page.\n");

    $crawler = $this->browser->request('GET', '/p/demo/documents/droost/wiki/raw.md');
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('.page-body script, .page-body img, h1 img'));
    self::assertStringContainsString('<script>alert(2)</script>', $crawler->filter('.page-body .prose')->text(), 'the markup is shown as text');
    self::assertSame('<img src=t onerror=alert(1)>', trim($crawler->filter('h1.page-title')->text()));
    $crawler = $this->browser->request('GET', '/p/demo/knowledge');
    self::assertCount(0, $crawler->filter('.page-body img'));
    $crawler = $this->browser->request('GET', '/p/demo/knowledge?q=alert');
    self::assertCount(0, $crawler->filter('.page-body img, .page-body script'));

    $crawler = $this->browser->request('GET', '/p/demo/documents/droost/wiki/broken.md');
    self::assertResponseIsSuccessful();
    self::assertSame('Still opens', trim($crawler->filter('h1.page-title')->text()));
    self::assertStringContainsString('Text of the page.', $crawler->filter('.page-body .prose')->text());
    self::assertStringNotContainsString('not: closed', $crawler->filter('.page-body')->text());
    $crawler = $this->browser->request('GET', '/p/demo/documents/droost/wiki/nameless.md');
    self::assertResponseIsSuccessful();
    self::assertSame('droost/wiki/nameless.md', trim($crawler->filter('h1.page-title')->text()));
    $crawler = $this->browser->request('GET', '/p/demo/knowledge');
    self::assertSame(['Still opens', 'droost/wiki/nameless.md', '<img src=t onerror=alert(1)>'], self::cards($crawler)['Wiki']);
  }

  /**
   * The page's search names a wiki page by its title; `wiki` finds no other.
   */
  public function testSearchFindsWikiPageByItsWords(): void {
    $project = $this->project();
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $knowledge = $this->cockpit->knowledge;
    $knowledge->putDocument($project, 'docs/wiki/modules/news.md', self::NEWS);
    $knowledge->putDocument($project, 'AGENTS.md', "# Rules\n\nThe lighthouse is on every page.\n");
    $knowledge->putDocument($project, 'droost/wiki/map.yml', "landmark: lighthouse\n");
    $knowledge->add($project, 'fact', 'The lighthouse', 'The lighthouse is the logo.', '', 'agent');
    $this->cockpit->specs->save($project, 'lighthouse-page', 'Lighthouse page', 'A page about the lighthouse.', $this->manager());

    $crawler = $this->browser->request('GET', '/p/demo/knowledge?q=lighthouse');
    $rows = $crawler->filter('.page-body tbody tr');
    self::assertCount(5, $rows);
    $hit = $rows->reduce(static fn (Crawler $row): bool => $row->filter('a')->text() === 'News listing');
    self::assertCount(1, $hit);
    self::assertSame('/p/demo/documents/docs/wiki/modules/news.md', $hit->filter('a')->attr('href'));
    self::assertSame('wiki', trim($hit->filter('.badge')->text()));
    self::assertStringContainsString('newest first by its lighthouse date', $hit->filter('.muted')->text());

    $crawler = $this->browser->request('GET', '/p/demo/knowledge?q=lighthouse&kind=wiki');
    self::assertSame(['News listing'], $crawler->filter('.page-body tbody a')->each(static fn (Crawler $link): string => trim($link->text())), 'no entry, no spec, no other document');
    self::assertSame('wiki', $crawler->filter('#kind option[selected]')->text());
  }

  /**
   * A project's wiki is its own: not another's, and not an outsider's.
   */
  public function testWikiIsNotAnotherProjectsNorAnOutsiders(): void {
    $one = $this->project('one');
    $this->project('two');
    $this->cockpit->knowledge->putDocument($one, 'docs/wiki/modules/news.md', self::NEWS);
    $rae = $this->member('rae', 'Rae', 'one');
    $kit = $this->member('kit', 'Kit', 'two');

    // Kit is in the second project, and the first's wiki is not there.
    $this->browser->loginUser($kit);
    $crawler = $this->browser->request('GET', '/p/two/knowledge');
    self::assertResponseIsSuccessful();
    self::assertSame([], self::cards($crawler)['Wiki']);
    self::assertStringNotContainsString('News listing', (string) $this->browser->getResponse()->getContent());
    foreach (['', '&kind=wiki', '&kind=document'] as $kind) {
      $crawler = $this->browser->request('GET', '/p/two/knowledge?q=lighthouse' . $kind);
      self::assertResponseIsSuccessful();
      self::assertCount(0, $crawler->filter('.page-body tbody a'));
    }
    $this->browser->request('GET', '/p/two/documents/docs/wiki/modules/news.md');
    self::assertResponseStatusCodeSame(404);
    // And Kit is not in the first: its pages are not there for them.
    $theirs = [
      '/p/one/knowledge',
      '/p/one/knowledge?q=lighthouse&kind=wiki',
      '/p/one/documents/docs/wiki/modules/news.md',
    ];
    foreach ($theirs as $address) {
      $this->browser->request('GET', $address);
      self::assertResponseStatusCodeSame(404, $address);
    }

    // Rae, who is in the first, has them.
    $this->browser->loginUser($rae);
    $crawler = $this->browser->request('GET', '/p/one/knowledge');
    self::assertSame(['News listing'], self::cards($crawler)['Wiki']);
    $this->browser->request('GET', '/p/one/documents/docs/wiki/modules/news.md');
    self::assertResponseIsSuccessful();
  }

}
