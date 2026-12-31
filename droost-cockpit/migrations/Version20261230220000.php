<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Pages: a kind, a summary, a source line, and what a page was carried from.
 *
 * What scratchpads had and pages did not, for the pages to take them in.
 * Each page there is so far was written as a report.
 */
final class Version20261230220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pages: each has a kind (a note, research or a report), a summary and a source line, as its versions have, and says what it was carried from.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        // Each column is added with what the pages there are get, and then
        // left with no default, as the entities describe it.
        $this->addSql("ALTER TABLE pages ADD carried_from VARCHAR(40) DEFAULT NULL, ADD kind VARCHAR(20) DEFAULT 'report' NOT NULL, ADD summary VARCHAR(400) DEFAULT '' NOT NULL, ADD source VARCHAR(255) DEFAULT '' NOT NULL");
        $this->addSql('ALTER TABLE pages ALTER kind DROP DEFAULT, ALTER summary DROP DEFAULT, ALTER source DROP DEFAULT');
        $this->addSql('CREATE UNIQUE INDEX pages_carried_from ON pages (carried_from)');
        $this->addSql("ALTER TABLE page_versions ADD summary VARCHAR(400) DEFAULT '' NOT NULL, ADD source VARCHAR(255) DEFAULT '' NOT NULL");
        $this->addSql('ALTER TABLE page_versions ALTER summary DROP DEFAULT, ALTER source DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX pages_carried_from ON pages');
        $this->addSql('ALTER TABLE pages DROP carried_from, DROP kind, DROP summary, DROP source');
        $this->addSql('ALTER TABLE page_versions DROP summary, DROP source');
    }
}
