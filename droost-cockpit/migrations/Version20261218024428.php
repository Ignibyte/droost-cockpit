<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Research: what a seat found when it was asked to look into something.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261218024428 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Research: pieces of research, for one project or for all, each with its question, sources, what is verified and only inferred, how old the data is, the decisions left open and the findings; rewritten in place.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE research (id INT AUTO_INCREMENT NOT NULL, updated_by VARCHAR(190) NOT NULL, revision INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, removed_at DATETIME DEFAULT NULL, removed_by VARCHAR(190) DEFAULT NULL, title VARCHAR(120) NOT NULL, question TEXT NOT NULL, sources MEDIUMTEXT NOT NULL, verified MEDIUMTEXT NOT NULL, inferred MEDIUMTEXT NOT NULL, age VARCHAR(255) NOT NULL, decisions MEDIUMTEXT NOT NULL, body MEDIUMTEXT NOT NULL, author VARCHAR(190) NOT NULL, by_person TINYINT NOT NULL, project_id INT DEFAULT NULL, INDEX IDX_57EB50C2166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE research ADD CONSTRAINT FK_57EB50C2166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE research DROP FOREIGN KEY FK_57EB50C2166D1F9C');
        $this->addSql('DROP TABLE research');
    }
}
