<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The to-do list: what a seat wrote down for a person to do or decide.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261217023246 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'To-dos: what a person must do or decide and reminders with a time, for one project or for all, crossed off by a person.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE todos (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, done_at DATETIME DEFAULT NULL, done_by VARCHAR(190) DEFAULT NULL, removed_at DATETIME DEFAULT NULL, removed_by VARCHAR(190) DEFAULT NULL, title VARCHAR(200) NOT NULL, description MEDIUMTEXT NOT NULL, due_at DATETIME DEFAULT NULL, tags LONGTEXT NOT NULL, author VARCHAR(190) NOT NULL, by_person TINYINT NOT NULL, project_id INT DEFAULT NULL, INDEX todos_done (done_at), INDEX IDX_CD826255166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE todos ADD CONSTRAINT FK_CD826255166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE todos DROP FOREIGN KEY FK_CD826255166D1F9C');
        $this->addSql('DROP TABLE todos');
    }
}
