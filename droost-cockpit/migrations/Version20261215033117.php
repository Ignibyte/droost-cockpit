<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The changes: that something changed, in which project and of which kind,
 * for the pages' stream to tell an open page.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261215033117 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The changes the pages are told of: a project and a kind of thing, never its words.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE changes (id INT AUTO_INCREMENT NOT NULL, at DATETIME NOT NULL, topic VARCHAR(64) NOT NULL, project_id INT DEFAULT NULL, INDEX changes_at (at), INDEX IDX_2020B83D166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE changes ADD CONSTRAINT FK_2020B83D166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE changes DROP FOREIGN KEY FK_2020B83D166D1F9C');
        $this->addSql('DROP TABLE changes');
    }
}
