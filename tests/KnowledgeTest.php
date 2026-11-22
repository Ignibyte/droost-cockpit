<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;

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
