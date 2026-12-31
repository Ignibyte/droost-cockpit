<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Knowledge;

/**
 * What the seats know, shared.
 */
final class KnowledgeTest extends CockpitTestCase {

  /**
   * An entry one seat writes is found by another, by its words.
   */
  public function testAnEntryIsFoundByItsWords(): void {
    $project = $this->project();
    $this->cockpit->knowledge->add($project, 'fact', 'Where the menu lives', 'The main menu block is placed in the header region of droost_theme.', 'Theme, Menu', 'agent-one');
    $this->cockpit->knowledge->add($project, 'runbook', 'Rebuild the stylesheet', 'Run npm run build in the theme after a template changes.', 'theme', 'agent-two');

    $byWord = $this->cockpit->knowledge->search('header region', $project);
    $byTag = $this->cockpit->knowledge->search('menu', $project);
    $byKind = $this->cockpit->knowledge->search('', $project, 'runbook');
    $short = $this->cockpit->knowledge->search('np', $project);

    self::assertSame(['Where the menu lives'], array_column($byWord, 'title'));
    self::assertStringContainsString('header region of droost_theme', (string) json_encode($byWord[0]['excerpt']));
    self::assertSame('theme, menu', $byWord[0]['tags']);
    self::assertSame(['Where the menu lives'], array_column($byTag, 'title'));
    self::assertSame(['Rebuild the stylesheet'], array_column($byKind, 'title'));
    self::assertSame(['Rebuild the stylesheet'], array_column($short, 'title'), 'two letters still find a substring');
    self::assertSame([], $this->cockpit->knowledge->search('zebra', $project));
  }

  /**
   * A newer entry supersedes an older one: both stay, one is found.
   */
  public function testSupersededEntryIsKeptAndNotFound(): void {
    $project = $this->project();
    $old = $this->cockpit->knowledge->add($project, 'decision', 'Listings use Views', 'News is a View.', '', 'agent-one');
    $oldId = self::whole($old['id']);
    $new = $this->cockpit->knowledge->add($project, 'decision', 'Listings use Canvas', 'News is a Canvas page, since 2026-11.', '', 'agent-two', $oldId);

    self::assertSame([$new['id']], array_column($this->cockpit->knowledge->search('news', $project), 'id'));
    self::assertSame($new['id'], $this->cockpit->knowledge->get($oldId)['superseded_by']);
    self::assertSame('News is a View.', $this->cockpit->knowledge->get($oldId)['body']);
    $this->expectException(CockpitError::class);
    $this->cockpit->knowledge->add($project, 'decision', 'Again', 'Twice.', '', 'agent-one', $oldId);
  }

  /**
   * One project's entries are not another's; the cockpit's own are all's.
   */
  public function testAnEntryBelongsToItsProjectOrToAll(): void {
    $one = $this->project('one');
    $two = $this->project('two');
    $this->cockpit->knowledge->add($one, 'fact', 'One uses Gin', 'The admin theme is Gin.', '', 'a');
    $this->cockpit->knowledge->add($two, 'fact', 'Two uses Claro', 'The admin theme is Claro.', '', 'b');
    $this->cockpit->knowledge->add(NULL, 'runbook', 'Every site: admin theme', 'Check the admin theme before styling a form.', '', 'desk');

    $inOne = array_column($this->cockpit->knowledge->search('admin theme', $one), 'title');
    sort($inOne);
    self::assertSame(['Every site: admin theme', 'One uses Gin'], $inOne);
    self::assertCount(3, $this->cockpit->knowledge->search('admin theme'));
  }

  /**
   * A project's documents are kept as sent, and searched with the entries.
   */
  public function testDocumentsAreKeptAndSearched(): void {
    $project = $this->project();

    self::assertTrue($this->cockpit->knowledge->putDocument($project, 'droost/wiki/site.md', "# The site\n\nEvents are an event content type with a listing at /events."));
    self::assertFalse($this->cockpit->knowledge->putDocument($project, '/droost/wiki/site.md', "# The site\n\nEvents are an event content type with a listing at /events."), 'the same text is no change');
    self::assertTrue($this->cockpit->knowledge->putDocument($project, 'droost/wiki/site.md', "# The site\n\nEvents are an event content type with a zebra listing at /events."));

    $found = $this->cockpit->knowledge->search('zebra listing', $project);
    self::assertSame([['document', 'droost/wiki/site.md']], array_map(static fn (array $hit): array => [
      $hit['kind'],
      $hit['path'] ?? NULL,
    ], $found));
    self::assertStringContainsString('zebra listing at /events', (string) json_encode($found[0]['excerpt'], JSON_UNESCAPED_SLASHES));
    self::assertSame([], $this->cockpit->knowledge->search('zebra', $project, 'fact'));
    self::assertCount(1, $this->cockpit->knowledge->documents($project));
    self::assertStringContainsString('zebra', $this->cockpit->knowledge->document($project, 'droost/wiki/site.md')['body']);
    self::assertSame(1, $this->cockpit->knowledge->pruneDocuments($project, []));
  }

  /**
   * A wiki page is a Markdown file under one of the two wiki folders.
   */
  public function testWikiPageIsMarkdownUnderWikiFolder(): void {
    foreach (['droost/wiki/site.md', 'docs/wiki/site.md', 'docs/wiki/modules/news.md'] as $path) {
      self::assertTrue(Knowledge::isWiki($path), $path);
    }
    $others = [
      'droost/wiki/map.yml',
      'docs/wiki/notes.txt',
      'docs/site.md',
      'droost/intake/wiki.md',
      'AGENTS.md',
      'old/docs/wiki/site.md',
      'docs/wikis/site.md',
    ];
    foreach ($others as $path) {
      self::assertFalse(Knowledge::isWiki($path), $path);
    }

    $project = $this->project();
    $this->cockpit->knowledge->putDocument($project, 'droost/wiki/site.md', "# The site\n\nA lighthouse.");
    $this->cockpit->knowledge->putDocument($project, 'droost/wiki/map.yml', "landmark: lighthouse\n");
    $this->cockpit->knowledge->putDocument($project, 'docs/lighthouse.md', "# No wiki\n\nA lighthouse.");

    self::assertSame(['droost/wiki/site.md'], array_column($this->cockpit->knowledge->wikiPages($project), 'path'));
    self::assertSame(['droost/wiki/site.md'], array_column($this->cockpit->knowledge->search('lighthouse', $project, 'wiki'), 'path'));
    self::assertCount(3, $this->cockpit->knowledge->search('lighthouse', $project, 'document'));
  }

  /**
   * A wiki page is named by its block's title, its first heading, its path.
   */
  public function testWikiPageIsNamedByItsBlockItsHeadingOrItsPath(): void {
    $block = "---\ntype: module\ntitle: News listing\ntimestamp: 2026-12-01T09:30:00Z\nsources:\n  - path: web/a.module\n    hash: 3f2a\n---\n";
    $titled = Knowledge::page('docs/wiki/news.md', $block . "# harbour_news\n\nTwelve to a page.\n");
    $headed = Knowledge::page('docs/wiki/news.md', "---\ntype: module\n---\n\nIntro.\n\n## The second heading ##\n\n# Later\n");
    $bare = Knowledge::page('docs/wiki/news.md', "Twelve to a page.\n");
    $broken = Knowledge::page('docs/wiki/news.md', "---\ntitle: [not: closed\n  : :\n---\n# Still opens\n\nText.\n");
    $brokenBare = Knowledge::page('docs/wiki/news.md', "---\ntitle: [not: closed\n---\nText.\n");
    $open = Knowledge::page('docs/wiki/news.md', "---\ntitle: Never closed\n\n# A heading\n");
    $quoted = Knowledge::page('docs/wiki/news.md', "---\ntitle: ''\ntimestamp: '2026-11-30 10:00:00'\n---\nText.\n");

    self::assertSame('News listing', $titled['title']);
    self::assertSame('2026-12-01 09:30:00', $titled['written']?->format('Y-m-d H:i:s'));
    self::assertSame("# harbour_news\n\nTwelve to a page.\n", $titled['text'], 'the block is not part of the text');
    self::assertSame(['The second heading', NULL], [$headed['title'], $headed['written']]);
    self::assertSame(['docs/wiki/news.md', "Twelve to a page.\n"], [$bare['title'], $bare['text']]);
    // A block that is no YAML names nothing and is still left out.
    self::assertSame('Still opens', $broken['title']);
    self::assertNull($broken['written']);
    self::assertSame("# Still opens\n\nText.\n", $broken['text']);
    self::assertSame('docs/wiki/news.md', $brokenBare['title']);
    self::assertSame('A heading', $open['title']);
    self::assertSame("---\ntitle: Never closed\n\n# A heading\n", $open['text'], 'a block that never ends is no block');
    self::assertSame('docs/wiki/news.md', $quoted['title']);
    self::assertSame('2026-11-30 10:00:00', $quoted['written']?->format('Y-m-d H:i:s'));

    $project = $this->project();
    $this->cockpit->knowledge->putDocument($project, 'docs/wiki/a.md', $block . "# harbour_news\n");
    $this->cockpit->knowledge->putDocument($project, 'docs/wiki/b.md', "# Headed\n");
    $this->cockpit->knowledge->putDocument($project, 'droost/wiki/c.md', "Bare.\n");
    self::assertSame(['News listing', 'Headed', 'droost/wiki/c.md'], array_column($this->cockpit->knowledge->wikiPages($project), 'title'));
  }

  /**
   * A search names a wiki page by its title, and `wiki` finds the wiki only.
   */
  public function testSearchNamesWikiPageAndTakesTheKindWiki(): void {
    $project = $this->project();
    $other = $this->project('other');
    $knowledge = $this->cockpit->knowledge;
    $knowledge->putDocument($project, 'docs/wiki/modules/news.md', "---\ntitle: News listing\nsources:\n  - hash: 3f2a9c51\n---\n# harbour_news\n\nNewest first by its lighthouse date.\n");
    $knowledge->putDocument($project, 'AGENTS.md', "# Rules\n\nThe lighthouse is on every page.\n");
    $knowledge->putDocument($project, 'droost/wiki/map.yml', "landmark: lighthouse\n");
    $knowledge->putDocument($other, 'droost/wiki/site.md', "# Elsewhere\n\nAnother lighthouse.\n");
    $knowledge->add($project, 'fact', 'The lighthouse', 'The lighthouse is the logo.', '', 'agent');
    $this->cockpit->specs->save($project, 'lighthouse-page', 'Lighthouse page', 'A page about the lighthouse.', $this->manager());

    $all = $knowledge->search('lighthouse', $project);
    $hits = array_column($all, NULL, 'path');
    self::assertEqualsCanonicalizing(['fact', 'document', 'document', 'document', 'spec'], array_column($all, 'kind'));
    $page = $hits['docs/wiki/modules/news.md'];
    self::assertSame(['document', 'demo', 'docs/wiki/modules/news.md'], self::pick($page, 'kind', 'project', 'path'));
    self::assertSame(['News listing', TRUE], self::pick($page, 'title', 'wiki'));
    self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', self::words($page['synced_at']));
    self::assertSame('# harbour_news Newest first by its lighthouse date.', $page['excerpt'], 'the excerpt is of the text, not of the block');
    self::assertSame(['AGENTS.md', FALSE], self::pick($hits['AGENTS.md'], 'title', 'wiki'));
    self::assertFalse($hits['droost/wiki/map.yml']['wiki']);

    $wiki = $knowledge->search('lighthouse', $project, 'wiki');
    // No entry, no spec, no other document, no other project's page.
    self::assertSame(['document'], array_column($wiki, 'kind'));
    self::assertSame(['docs/wiki/modules/news.md'], array_column($wiki, 'path'));
    self::assertSame([], $knowledge->search('', $project, 'wiki'), 'like documents, the wiki is found by a word');
    self::assertSame(['droost/wiki/site.md'], array_column($knowledge->search('lighthouse', $other, 'wiki'), 'path'));
  }

  /**
   * A page that changed has the new text only; a page gone is not found.
   */
  public function testChangedWikiPageIsNewAndOneGoneIsNotFound(): void {
    $project = $this->project();
    $knowledge = $this->cockpit->knowledge;
    $knowledge->putDocument($project, 'droost/wiki/site.md', "# The site\n\nA zebra listing.\n");

    self::assertTrue($knowledge->putDocument($project, 'droost/wiki/site.md', "# The harbour\n\nA heron listing.\n"));
    self::assertSame([], $knowledge->search('zebra', $project, 'wiki'));
    self::assertSame(['The harbour'], array_column($knowledge->search('heron', $project, 'wiki'), 'title'));
    self::assertSame(['The harbour'], array_column($knowledge->wikiPages($project), 'title'));
    self::assertSame("# The harbour\n\nA heron listing.\n", $knowledge->document($project, 'droost/wiki/site.md')['body']);

    self::assertSame(1, $knowledge->pruneDocuments($project, []));
    self::assertSame([], $knowledge->wikiPages($project));
    self::assertSame([], $knowledge->search('heron', $project));
    self::assertSame([], $knowledge->search('heron', $project, 'wiki'));
    $this->expectExceptionObject(CockpitError::notFound('the project has sent no document droost/wiki/site.md.'));
    $knowledge->document($project, 'droost/wiki/site.md');
  }

  /**
   * A document's time is when it was last read, changed or not.
   */
  public function testUnchangedDocumentSaysWhenItWasLastRead(): void {
    $project = $this->project();
    $knowledge = $this->cockpit->knowledge;
    $text = "# The site\n\nA heron listing.\n";
    $knowledge->putDocument($project, 'droost/wiki/site.md', $text);
    $this->cockpit->unit->em->getConnection()->executeStatement("UPDATE documents SET synced_at = '2026-01-05 08:00:00'");
    $this->cockpit->unit->em->clear();
    self::assertSame('2026-01-05 08:00:00', $knowledge->wikiPages($project)[0]['synced_at']);

    self::assertFalse($knowledge->putDocument($project, 'droost/wiki/site.md', $text), 'the same text is still no change');

    $now = gmdate('Y-m-d H:i:s', time() - 60);
    self::assertGreaterThan($now, $knowledge->wikiPages($project)[0]['synced_at']);
    self::assertGreaterThan($now, $knowledge->document($project, 'droost/wiki/site.md')['synced_at']);
    self::assertGreaterThan($now, $knowledge->documents($project)[0]['synced_at']);
    // The search reads the table, so the time was written and not only held.
    self::assertGreaterThan($now, $knowledge->search('heron', $project)[0]['synced_at']);
  }

  /**
   * An entry needs a kind the cockpit has, a title and a body.
   */
  public function testAnEntryNeedsItsParts(): void {
    $project = $this->project();
    foreach ([['rumour', 'T', 'B'], ['fact', '', 'B'], ['fact', 'T', ' ']] as [$kind, $title, $body]) {
      try {
        $this->cockpit->knowledge->add($project, $kind, $title, $body, '', 'a');
        self::fail('an entry was written without its parts');
      }
      catch (CockpitError $e) {
        self::assertSame(400, $e->status);
      }
    }
    self::assertSame([], $this->cockpit->knowledge->search(''));
  }

}
