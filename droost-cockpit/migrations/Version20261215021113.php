<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Who is in which project, and the people's log entry for letting someone
 * in or taking them out.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff). The
 * last statement is written by hand: the people a cockpit has when this runs
 * are let into every project it has, so nobody loses a page they could open.
 */
final class Version20261215021113 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Members of a project: a person sees the projects they are in. People who exist are let into every project that exists.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE project_members (id INT AUTO_INCREMENT NOT NULL, added_at DATETIME NOT NULL, added_by VARCHAR(190) NOT NULL, project_id INT NOT NULL, user_id INT NOT NULL, UNIQUE INDEX project_members_one (project_id, user_id), INDEX IDX_D3BEDE9A166D1F9C (project_id), INDEX IDX_D3BEDE9AA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE project_members ADD CONSTRAINT FK_D3BEDE9A166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE project_members ADD CONSTRAINT FK_D3BEDE9AA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE person_log ADD project_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE person_log ADD CONSTRAINT FK_C72AFDE166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_C72AFDE166D1F9C ON person_log (project_id)');
        // Admins too: a row costs nothing, and holds if they stop being one.
        $this->addSql("INSERT INTO project_members (project_id, user_id, added_by, added_at) SELECT p.id, u.id, 'cockpit', UTC_TIMESTAMP() FROM projects p CROSS JOIN users u");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project_members DROP FOREIGN KEY FK_D3BEDE9A166D1F9C');
        $this->addSql('ALTER TABLE project_members DROP FOREIGN KEY FK_D3BEDE9AA76ED395');
        $this->addSql('DROP TABLE project_members');
        $this->addSql('ALTER TABLE person_log DROP FOREIGN KEY FK_C72AFDE166D1F9C');
        $this->addSql('DROP INDEX IDX_C72AFDE166D1F9C ON person_log');
        $this->addSql('ALTER TABLE person_log DROP project_id');
    }
}
