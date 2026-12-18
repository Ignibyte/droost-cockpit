<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Pages: what a seat writes through a tool for a person to read.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261218032531 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pages: a page a seat wrote through a tool, for one project or for all, its title and its content of Markdown and charts, at a revision; and every version it had, never rewritten.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE page_versions (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, revision INT NOT NULL, title VARCHAR(120) NOT NULL, content MEDIUMTEXT NOT NULL, author VARCHAR(190) NOT NULL, by_person TINYINT NOT NULL, page_id INT NOT NULL, UNIQUE INDEX page_versions_revision (page_id, revision), INDEX IDX_994347F2C4663E4 (page_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE pages (id INT AUTO_INCREMENT NOT NULL, updated_by VARCHAR(190) NOT NULL, revision INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, removed_at DATETIME DEFAULT NULL, removed_by VARCHAR(190) DEFAULT NULL, title VARCHAR(120) NOT NULL, content MEDIUMTEXT NOT NULL, author VARCHAR(190) NOT NULL, by_person TINYINT NOT NULL, project_id INT DEFAULT NULL, INDEX IDX_2074E575166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE page_versions ADD CONSTRAINT FK_994347F2C4663E4 FOREIGN KEY (page_id) REFERENCES pages (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pages ADD CONSTRAINT FK_2074E575166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE page_versions DROP FOREIGN KEY FK_994347F2C4663E4');
        $this->addSql('ALTER TABLE pages DROP FOREIGN KEY FK_2074E575166D1F9C');
        $this->addSql('DROP TABLE page_versions');
        $this->addSql('DROP TABLE pages');
    }
}
