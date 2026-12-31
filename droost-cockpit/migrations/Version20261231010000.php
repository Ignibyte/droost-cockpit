<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A person's edits of a project's AGENTS.md and CLAUDE.md, kept by the cockpit.
 *
 * Each row is one edit: the whole text the person wants, who saved it, when,
 * the text of the project's file it was written against (by its sha256), and
 * what became of it. The cockpit writes none of them into a checkout.
 */
final class Version20261231010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The table document_edits: a person\'s edit of a project\'s AGENTS.md or CLAUDE.md, kept until the project sends the file with that text.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE document_edits (id INT AUTO_INCREMENT NOT NULL, sha CHAR(64) NOT NULL, saved_at DATETIME NOT NULL, state VARCHAR(16) NOT NULL, ended_at DATETIME DEFAULT NULL, ended_by VARCHAR(190) DEFAULT NULL, path VARCHAR(255) NOT NULL, body MEDIUMTEXT NOT NULL, base_sha CHAR(64) NOT NULL, author VARCHAR(190) NOT NULL, project_id INT NOT NULL, INDEX document_edits_file (project_id, path, state), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE document_edits ADD CONSTRAINT FK_3F0A1C5E166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE document_edits DROP FOREIGN KEY FK_3F0A1C5E166D1F9C');
        $this->addSql('DROP TABLE document_edits');
    }
}
