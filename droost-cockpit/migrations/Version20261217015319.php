<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The scratchpads: working documents a seat writes and a person edits.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261217015319 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Scratchpads: working documents in Markdown, for one project or for all, rewritten in place.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE scratchpads (id INT AUTO_INCREMENT NOT NULL, updated_by VARCHAR(190) NOT NULL, revision INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, removed_at DATETIME DEFAULT NULL, removed_by VARCHAR(190) DEFAULT NULL, title VARCHAR(120) NOT NULL, summary VARCHAR(400) NOT NULL, source VARCHAR(255) NOT NULL, body MEDIUMTEXT NOT NULL, author VARCHAR(190) NOT NULL, by_person TINYINT NOT NULL, project_id INT DEFAULT NULL, INDEX IDX_21314BF5166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE scratchpads ADD CONSTRAINT FK_21314BF5166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE scratchpads DROP FOREIGN KEY FK_21314BF5166D1F9C');
        $this->addSql('DROP TABLE scratchpads');
    }
}
