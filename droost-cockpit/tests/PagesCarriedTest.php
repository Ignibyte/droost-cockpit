<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Configuration\EntityManager\ExistingEntityManager;
use Doctrine\Migrations\Configuration\Migration\ExistingConfiguration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\Version;
use Droost\Cockpit\Domain\Schema;

/**
 * Scratchpads and research are carried into the pages by a migration.
 *
 * Each case runs the migration back, which makes the two tables again as
 * they were, fills them, and runs it forward as an upgrade does.
 */
final class PagesCarriedTest extends CockpitTestCase {

  /**
   * The migration that carries the rows and drops the two tables.
   */
  private const CARRIES = 'DoctrineMigrations\\Version20261230221000';

  /**
   * The columns of a row the two tables had in common.
   */
  private const ROW = [
    'project_id' => NULL,
    'title' => '',
    'author' => 'agent',
    'by_person' => 0,
    'updated_by' => 'agent',
    'revision' => 1,
    'created_at' => '2026-11-02 09:00:00',
    'updated_at' => '2026-11-02 09:00:00',
    'removed_at' => NULL,
    'removed_by' => NULL,
  ];

  /**
   * The parts of a piece of research, each empty.
   */
  private const PARTS = [
    'question' => '',
    'sources' => '',
    'verified' => '',
    'inferred' => '',
    'age' => '',
    'decisions' => '',
    'body' => '',
  ];

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    // Whatever a case left, the next test has the whole schema and neither
    // of the two tables.
    $database = $this->cockpit->unit->em->getConnection();
    $tables = $database->fetchFirstColumn('SHOW TABLES');
    if (in_array('scratchpads', $tables, TRUE) || in_array('research', $tables, TRUE)) {
      $database->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
      foreach (['scratchpads', 'research'] as $table) {
        $database->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
      }
      $database->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
      $database->executeStatement('DELETE FROM page_versions');
      $database->executeStatement('DELETE FROM pages');
      $this->carry(Direction::DOWN);
    }
    new Schema($this->migrations())->migrate();
    parent::tearDown();
  }

  /**
   * Every row is a page of its kind, with one version, and the tables go.
   */
  public function testEveryScratchpadAndPieceOfResearchIsCarriedAndTheTablesGo(): void {
    $database = $this->cockpit->unit->em->getConnection();
    $one = $this->project('one');
    $this->project('two');
    // A page that was there before: the carried ones do not take its number.
    $report = self::whole($this->cockpit->pages->write($one, 'report', 'News each week', 'Sixteen.', 'Today', 'Words.', $this->agent($one))['id']);
    $kept = $database->fetchAllAssociative('SELECT * FROM pages');
    $this->carry(Direction::DOWN);
    self::assertContains('scratchpads', $database->fetchFirstColumn('SHOW TABLES'));
    self::assertContains('research', $database->fetchFirstColumn('SHOW TABLES'));

    $markup = "## Built\r\n\r\nWords with <b>markup</b> and ![a board](https://x.test/board.png).";
    $this->fill($database, 'scratchpads', [
      'id' => 4,
      'project_id' => $one,
      'title' => 'Where the pager stands',
      'summary' => 'One check of the pager fails.',
      'source' => 'The run of TICKET-1',
      'body' => $markup,
      'updated_by' => 'Rae',
      'by_person' => 1,
      'revision' => 3,
      'updated_at' => '2026-11-05 16:30:00',
    ]);
    $this->fill($database, 'scratchpads', [
      'id' => 9,
      'title' => 'Of no project, and removed',
      'summary' => '',
      'source' => '',
      'body' => 'Gone.',
      'author' => 'desk',
      'updated_by' => 'desk',
      'removed_at' => '2026-11-06 10:00:00',
      'removed_by' => 'Rae',
    ]);
    $this->fill($database, 'research', [
      'id' => 4,
      'project_id' => $one,
      'title' => 'Which crop the old site used',
      'question' => "Was it 4:3\r\nor 16:9?\r\n",
      'sources' => "\r\n- the archive\r\n- the theme",
      'verified' => 'It was 4:3.',
      'inferred' => "Since 2019.\r\n\r\nNo commit says so.",
      'age' => 'Read today; the archive is from March',
      'decisions' => 'Whether to keep it.',
      'body' => "## Detail\r\n\r\n| A | B |\r\n|---|---|\r\n| 1 | 2 |",
      'revision' => 2,
      'updated_at' => '2026-11-07 08:00:00',
    ] + self::PARTS);
    $this->fill($database, 'research', [
      'id' => 5,
      'title' => 'Only a question, of no project',
      'question' => 'Who owns the feed?',
      'verified' => '   ',
      'author' => 'Rae',
      'by_person' => 1,
      'updated_by' => 'Rae',
    ] + self::PARTS);
    $this->fill($database, 'research', [
      'id' => 6,
      'project_id' => $one,
      'title' => 'Removed research',
      'question' => 'Q?',
      'body' => 'Found.',
      'removed_at' => '2026-11-08 12:00:00',
      'removed_by' => 'Rae',
    ] + self::PARTS);

    $this->carry(Direction::UP);

    $tables = $database->fetchFirstColumn('SHOW TABLES');
    self::assertNotContains('scratchpads', $tables, 'the table scratchpads is gone');
    self::assertNotContains('research', $tables, 'the table research is gone');
    self::assertSame($kept, $database->fetchAllAssociative('SELECT * FROM pages WHERE id = ?', [$report]), 'a page that was there is as it was');

    $columns = 'carried_from, kind, project_id, title, summary, source, content, author, by_person, updated_by, revision, created_at, updated_at, removed_at, removed_by';
    $carried = $database->fetchAllNumeric('SELECT ' . $columns . ' FROM pages WHERE carried_from IS NOT NULL ORDER BY id');
    $first = '2026-11-02 09:00:00';
    $whole = "## The question asked\n\nWas it 4:3\nor 16:9?\n\n## Sources checked\n\n- the archive\n- the theme\n\n## Verified\n\nIt was 4:3.\n\n"
      . "## Only inferred\n\nSince 2019.\n\nNo commit says so.\n\n## Decisions left open\n\nWhether to keep it.\n\n"
      . "## Findings\n\n## Detail\n\n| A | B |\n|---|---|\n| 1 | 2 |\n";
    self::assertEquals([
      [
        'scratchpad:4',
        'note',
        $one,
        'Where the pager stands',
        'One check of the pager fails.',
        'The run of TICKET-1',
        $markup,
        'agent',
        1,
        'Rae',
        3,
        $first,
        '2026-11-05 16:30:00',
        NULL,
        NULL,
      ],
      [
        'scratchpad:9',
        'note',
        NULL,
        'Of no project, and removed',
        '',
        '',
        'Gone.',
        'desk',
        0,
        'desk',
        1,
        $first,
        $first,
        '2026-11-06 10:00:00',
        'Rae',
      ],
      [
        'research:4',
        'research',
        $one,
        'Which crop the old site used',
        '',
        'Read today; the archive is from March',
        $whole,
        'agent',
        0,
        'agent',
        2,
        $first,
        '2026-11-07 08:00:00',
        NULL,
        NULL,
      ],
      [
        'research:5',
        'research',
        NULL,
        'Only a question, of no project',
        '',
        '',
        "## The question asked\n\nWho owns the feed?\n",
        'Rae',
        1,
        'Rae',
        1,
        $first,
        $first,
        NULL,
        NULL,
      ],
      [
        'research:6',
        'research',
        $one,
        'Removed research',
        '',
        '',
        "## The question asked\n\nQ?\n\n## Findings\n\nFound.\n",
        'agent',
        0,
        'agent',
        1,
        $first,
        $first,
        '2026-11-08 12:00:00',
        'Rae',
      ],
    ], $carried, 'each row is a page of its kind, with what it had; a part that was empty has no heading');

    // One version each: what it said when it was carried, at its revision.
    $versions = $database->fetchAllNumeric(
      'SELECT p.carried_from, v.revision, v.title = p.title, v.summary = p.summary, v.source = p.source, v.content = p.content, v.author, v.by_person, v.created_at'
      . ' FROM page_versions v JOIN pages p ON p.id = v.page_id WHERE p.carried_from IS NOT NULL ORDER BY p.id'
    );
    self::assertEquals([
      ['scratchpad:4', 3, 1, 1, 1, 1, 'Rae', 1, '2026-11-05 16:30:00'],
      ['scratchpad:9', 1, 1, 1, 1, 1, 'desk', 0, $first],
      ['research:4', 2, 1, 1, 1, 1, 'agent', 0, '2026-11-07 08:00:00'],
      ['research:5', 1, 1, 1, 1, 1, 'Rae', 1, $first],
      ['research:6', 1, 1, 1, 1, 1, 'agent', 0, $first],
    ], $versions);
    self::assertSame(1, self::whole($database->fetchOne('SELECT COUNT(*) FROM page_versions WHERE page_id = ?', [$report])), 'and a page that was there has the versions it had');

    // The cockpit reads them as pages: the list, the page, the address a
    // scratchpad and a piece of research had, and the next rewrite.
    $this->cockpit->unit->em->clear();
    $rae = $this->member('rae', 'Rae', 'one');
    $this->browser->loginUser($rae);
    $crawler = $this->browser->request('GET', '/pages?kind=note');
    self::assertSame(['Where the pager stands'], $crawler->filter('#pages tbody td a')->each(static fn ($link): string => $link->text()), 'a removed one is not listed');
    $crawler = $this->browser->request('GET', '/pages?kind=research');
    self::assertSame(
      ['Only a question, of no project', 'Which crop the old site used'],
      $crawler->filter('#pages tbody td a')->each(static fn ($link): string => $link->text()),
    );
    $this->browser->request('GET', '/research/4');
    self::assertResponseStatusCodeSame(301);
    $crawler = $this->browser->followRedirect();
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('h1', 'Which crop the old site used');
    self::assertSelectorTextContains('#page-about', 'Source: Read today; the archive is from March');
    self::assertSame(
      [
        'The question asked',
        'Sources checked',
        'Verified',
        'Only inferred',
        'Decisions left open',
        'Findings',
        'Detail',
      ],
      $crawler->filter('#page-content h2')->each(static fn ($heading): string => $heading->text()),
      'the parts stand under their headings, in the order they had',
    );
    self::assertCount(1, $crawler->filter('#page-content table'));
    $this->browser->request('GET', '/scratchpad/4');
    self::assertResponseStatusCodeSame(301);
    $crawler = $this->browser->followRedirect();
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('h1', 'Where the pager stands');
    self::assertCount(0, $crawler->filter('#page-content b, #page-content img'), 'what it holds that a page may not is drawn as text');
    self::assertStringContainsString('<b>markup</b>', $crawler->filter('#page-content')->text());
    foreach (['/scratchpad/9', '/research/6', '/scratchpad/5'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseStatusCodeSame(404, $path);
    }
    $page = $this->cockpit->pages->carried('research', 5, $rae);
    $saved = $this->cockpit->pages->rewrite(self::whole($page->id), 1, ['content' => "## The question asked\n\nWho owns the feed? Ann."], $rae);
    self::assertSame(2, $saved['revision'] ?? NULL, 'a carried page is rewritten as any page is');
    self::assertSame(2, self::whole($database->fetchOne('SELECT COUNT(*) FROM page_versions WHERE page_id = ?', [$page->id])));
  }

  /**
   * When the numbers are not the same it stops, and neither table is dropped.
   */
  public function testCarryingStopsWithBothNumbersAndDropsNothing(): void {
    $database = $this->cockpit->unit->em->getConnection();
    $one = $this->project('one');
    // A page that says it was scratchpad 999, and no such scratchpad.
    $stray = self::whole($this->cockpit->pages->write($one, 'note', 'From nowhere', '', '', 'Words.', $this->agent($one))['id']);
    $database->executeStatement('UPDATE pages SET carried_from = ? WHERE id = ?', ['scratchpad:999', $stray]);
    $this->carry(Direction::DOWN);
    $this->fill($database, 'scratchpads', [
      'id' => 1,
      'project_id' => $one,
      'title' => 'One',
      'summary' => '',
      'source' => '',
      'body' => 'Words.',
    ]);
    $this->fill($database, 'scratchpads', [
      'id' => 2,
      'title' => 'Two',
      'summary' => '',
      'source' => '',
      'body' => 'Words.',
    ]);
    $this->fill($database, 'research', ['id' => 1, 'title' => 'Three', 'question' => 'Q?'] + self::PARTS);
    $old = static fn (): array => [
      $database->fetchAllAssociative('SELECT * FROM scratchpads ORDER BY id'),
      $database->fetchAllAssociative('SELECT * FROM research ORDER BY id'),
    ];
    $before = $old();

    $says = 'The table scratchpads holds 2 row(s) and 3 page(s) are carried from it: the two must be the same before it is dropped. Nothing was dropped.';
    // Twice: stopped once, it stops again the same way and copies no row
    // a second time.
    foreach ([1, 2] as $time) {
      $stopped = NULL;
      try {
        $this->carry(Direction::UP);
      }
      catch (\Throwable $error) {
        $stopped = $error->getMessage();
      }
      self::assertNotNull($stopped, 'it stops, time ' . $time);
      self::assertStringContainsString($says, $stopped, 'with both numbers');
      $tables = $database->fetchFirstColumn('SHOW TABLES');
      self::assertContains('scratchpads', $tables, 'the table scratchpads is not dropped');
      self::assertContains('research', $tables, 'nor is the table research');
      self::assertSame($before, $old(), 'and every row of both is still there');
      self::assertSame(3, self::whole($database->fetchOne("SELECT COUNT(*) FROM pages WHERE carried_from LIKE 'scratchpad:%'")));
      self::assertSame(0, self::whole($database->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions WHERE version = ?', [self::CARRIES])), 'it is not marked as run');
    }

    // Research too is counted before anything is dropped.
    $database->executeStatement('UPDATE pages SET carried_from = ? WHERE id = ?', ['research:999', $stray]);
    $stopped = NULL;
    try {
      $this->carry(Direction::UP);
    }
    catch (\Throwable $error) {
      $stopped = $error->getMessage();
    }
    self::assertStringContainsString('The table research holds 1 row(s) and 2 page(s) are carried from it', (string) $stopped);
    self::assertContains('scratchpads', $database->fetchFirstColumn('SHOW TABLES'), 'scratchpads, whose numbers were the same, is not dropped either');
    self::assertContains('research', $database->fetchFirstColumn('SHOW TABLES'));
    self::assertSame($before, $old());

    // Once the numbers are the same it runs through, and each row is
    // there once.
    $database->executeStatement('UPDATE pages SET carried_from = NULL WHERE id = ?', [$stray]);
    $this->carry(Direction::UP);
    $tables = $database->fetchFirstColumn('SHOW TABLES');
    self::assertNotContains('scratchpads', $tables);
    self::assertNotContains('research', $tables);
    self::assertSame(
      ['scratchpad:1', 'scratchpad:2', 'research:1'],
      $database->fetchFirstColumn('SELECT carried_from FROM pages WHERE carried_from IS NOT NULL ORDER BY id'),
    );
    self::assertSame(4, $this->rows('page_versions'), 'one version each, and the one the other page had');
  }

  /**
   * Runs the carrying migration, forward or back, as the migrator does.
   */
  private function carry(string $direction): void {
    $migrations = $this->migrations();
    $migrations->getMetadataStorage()->ensureInitialized();
    $plan = $migrations->getMigrationPlanCalculator()->getPlanForVersions([new Version(self::CARRIES)], $direction);
    $migrations->getMigrator()->migrate($plan, new MigratorConfiguration()->setAllOrNothing(FALSE));
  }

  /**
   * The migrations, loaded anew.
   */
  private function migrations(): DependencyFactory {
    return DependencyFactory::fromEntityManager(
      new ExistingConfiguration(self::service(DependencyFactory::class)->getConfiguration()),
      new ExistingEntityManager($this->cockpit->unit->em),
    );
  }

  /**
   * Puts one row in one of the two tables.
   *
   * @param \Doctrine\DBAL\Connection $database
   *   The database.
   * @param string $table
   *   The table: scratchpads or research.
   * @param array<string, int|string|null> $row
   *   What the row holds, over what every row has.
   */
  private function fill(Connection $database, string $table, array $row): void {
    $database->insert($table, $row + self::ROW);
  }

}
