<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Scratchpads and research are pages: every row is carried, then the tables go.
 *
 * A scratchpad becomes a page of kind note, its body the content. A piece
 * of research becomes a page of kind research: each part that was not empty
 * stands under that part's heading, in the order the parts had, and its age
 * is the source line. Each carried page keeps its title, its project, who
 * wrote it and who last did, its revision, its dates and whether it was
 * removed, says what it was (`carried_from`), and has one version: the
 * words it had when it was carried, since neither table kept earlier ones.
 *
 * The rows are copied when this runs, and counted, before either table is
 * dropped: when the pages carried are not as many as the rows there were,
 * it stops with both numbers and drops nothing. A row is copied once, so it
 * can be run again after it stopped.
 */
final class Version20261230221000 extends AbstractMigration
{
    /**
     * The parts of a piece of research that become headings, in their order.
     */
    private const PARTS = [
        'question' => 'The question asked',
        'sources' => 'Sources checked',
        'verified' => 'Verified',
        'inferred' => 'Only inferred',
        'decisions' => 'Decisions left open',
        'body' => 'Findings',
    ];

    public function getDescription(): string
    {
        return 'Every scratchpad and every piece of research is carried into the pages, a note or research by its kind, with one version each; then the tables scratchpads and research are dropped.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each DROP TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $parts = [];
        foreach (self::PARTS as $column => $heading) {
            $parts[] = sprintf("IF(TRIM(REPLACE(REPLACE(%s, '\\r', ''), '\\n', '')) = '', NULL, CONCAT('## %s', '\\n\\n', TRIM(BOTH '\\n' FROM REPLACE(%s, '\\r\\n', '\\n'))))", $column, $heading, $column);
        }
        $carry = [
            'scratchpad' => ['scratchpads', "'note'", 'summary', 'source', 'body'],
            'research' => ['research', "'research'", "''", 'age', "CONCAT(CONCAT_WS('\\n\\n', " . implode(', ', $parts) . "), '\\n')"],
        ];
        foreach ($carry as $from => [$table, $kind, $summary, $source, $content]) {
            $this->connection->executeStatement(sprintf(
                'INSERT INTO pages (updated_by, revision, created_at, updated_at, removed_at, removed_by, title, content, author, by_person, project_id, kind, summary, source, carried_from)'
                . " SELECT o.updated_by, o.revision, o.created_at, o.updated_at, o.removed_at, o.removed_by, o.title, %s, o.author, o.by_person, o.project_id, %s, %s, %s, CONCAT('%s:', o.id)"
                . " FROM %s o WHERE NOT EXISTS (SELECT 1 FROM pages p WHERE p.carried_from = CONCAT('%s:', o.id)) ORDER BY o.id",
                $content,
                $kind,
                $summary,
                $source,
                $from,
                $table,
                $from,
            ));
            $were = $this->count(sprintf('SELECT COUNT(*) FROM %s', $table));
            $carried = $this->count(sprintf("SELECT COUNT(*) FROM pages WHERE carried_from LIKE '%s:%%'", $from));
            $this->abortIf($were !== $carried, sprintf('The table %s holds %d row(s) and %d page(s) are carried from it: the two must be the same before it is dropped. Nothing was dropped.', $table, $were, $carried));
        }
        // One version for each carried page that has none: what it says now.
        $this->connection->executeStatement(
            'INSERT INTO page_versions (created_at, revision, title, summary, source, content, author, by_person, page_id)'
            . ' SELECT p.updated_at, p.revision, p.title, p.summary, p.source, p.content, p.updated_by, p.by_person, p.id FROM pages p'
            . ' WHERE p.carried_from IS NOT NULL AND NOT EXISTS (SELECT 1 FROM page_versions v WHERE v.page_id = p.id)'
        );
        $this->addSql('DROP TABLE scratchpads');
        $this->addSql('DROP TABLE research');
    }

    public function down(Schema $schema): void
    {
        // The two tables are made again, empty: what was in them is pages
        // now, and stays so. A page is not made a scratchpad again.
        $this->addSql('CREATE TABLE scratchpads (id INT AUTO_INCREMENT NOT NULL, updated_by VARCHAR(190) NOT NULL, revision INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, removed_at DATETIME DEFAULT NULL, removed_by VARCHAR(190) DEFAULT NULL, title VARCHAR(120) NOT NULL, summary VARCHAR(400) NOT NULL, source VARCHAR(255) NOT NULL, body MEDIUMTEXT NOT NULL, author VARCHAR(190) NOT NULL, by_person TINYINT NOT NULL, project_id INT DEFAULT NULL, INDEX IDX_21314BF5166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE scratchpads ADD CONSTRAINT FK_21314BF5166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('CREATE TABLE research (id INT AUTO_INCREMENT NOT NULL, updated_by VARCHAR(190) NOT NULL, revision INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, removed_at DATETIME DEFAULT NULL, removed_by VARCHAR(190) DEFAULT NULL, title VARCHAR(120) NOT NULL, question TEXT NOT NULL, sources MEDIUMTEXT NOT NULL, verified MEDIUMTEXT NOT NULL, inferred MEDIUMTEXT NOT NULL, age VARCHAR(255) NOT NULL, decisions MEDIUMTEXT NOT NULL, body MEDIUMTEXT NOT NULL, author VARCHAR(190) NOT NULL, by_person TINYINT NOT NULL, project_id INT DEFAULT NULL, INDEX IDX_57EB50C2166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE research ADD CONSTRAINT FK_57EB50C2166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
    }

    /**
     * A count the database answers.
     */
    private function count(string $sql): int
    {
        $count = $this->connection->fetchOne($sql);

        return is_numeric($count) ? (int) $count : 0;
    }
}
