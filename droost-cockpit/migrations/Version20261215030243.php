<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Removing: a ticket, a spec and a project are marked removed and kept, a
 * seat records who ended it, and the removals log.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff). By
 * hand: each unique index is changed in the same statement that drops the
 * old one, since an index on specs.project_id is needed by its foreign key
 * at every moment; and the rows a cockpit has when this runs are marked
 * live, but for the seats it had already ended, whose names are free again.
 */
final class Version20261215030243 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Removing tickets, specs, seats and projects: the rows are kept and marked, a removed name is free again, and each removal is a line in the removals log.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE removals (id INT AUTO_INCREMENT NOT NULL, at DATETIME NOT NULL, kind VARCHAR(16) NOT NULL, name VARCHAR(190) NOT NULL, title VARCHAR(255) NOT NULL, project_slug VARCHAR(64) NOT NULL, actor VARCHAR(190) NOT NULL, reason LONGTEXT NOT NULL, note VARCHAR(255) NOT NULL, project_id INT DEFAULT NULL, user_id INT DEFAULT NULL, INDEX removals_at (at), INDEX IDX_FAD48CA4166D1F9C (project_id), INDEX IDX_FAD48CA4A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE removals ADD CONSTRAINT FK_FAD48CA4166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE removals ADD CONSTRAINT FK_FAD48CA4A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE tickets ADD removed_at DATETIME DEFAULT NULL, ADD removed_by VARCHAR(190) DEFAULT NULL');

        $this->addSql('ALTER TABLE specs ADD removed_at DATETIME DEFAULT NULL, ADD removed_by VARCHAR(190) DEFAULT NULL, ADD live TINYINT DEFAULT NULL');
        $this->addSql('UPDATE specs SET live = 1');
        $this->addSql('ALTER TABLE specs DROP INDEX specs_slug, ADD UNIQUE INDEX specs_slug (project_id, slug, live)');

        $this->addSql('ALTER TABLE projects ADD removed_at DATETIME DEFAULT NULL, ADD removed_by VARCHAR(190) DEFAULT NULL, ADD live TINYINT DEFAULT NULL');
        $this->addSql('UPDATE projects SET live = 1');
        $this->addSql('ALTER TABLE projects DROP INDEX UNIQ_5C93B3A4989D9B62, ADD UNIQUE INDEX projects_slug (slug, live)');

        $this->addSql('ALTER TABLE seats ADD revoked_by VARCHAR(190) DEFAULT NULL, ADD live TINYINT DEFAULT NULL');
        $this->addSql('UPDATE seats SET live = 1 WHERE revoked_at IS NULL');
        $this->addSql('ALTER TABLE seats DROP INDEX UNIQ_BFE257505E237E06, ADD UNIQUE INDEX seats_name (name, live)');
    }

    public function down(Schema $schema): void
    {
        // Refused by MySQL once a removed name was used again: the old
        // indexes allow one row of each name.
        $this->addSql('ALTER TABLE removals DROP FOREIGN KEY FK_FAD48CA4166D1F9C');
        $this->addSql('ALTER TABLE removals DROP FOREIGN KEY FK_FAD48CA4A76ED395');
        $this->addSql('DROP TABLE removals');
        $this->addSql('ALTER TABLE projects DROP INDEX projects_slug, ADD UNIQUE INDEX UNIQ_5C93B3A4989D9B62 (slug)');
        $this->addSql('ALTER TABLE projects DROP removed_at, DROP removed_by, DROP live');
        $this->addSql('ALTER TABLE seats DROP INDEX seats_name, ADD UNIQUE INDEX UNIQ_BFE257505E237E06 (name)');
        $this->addSql('ALTER TABLE seats DROP revoked_by, DROP live');
        $this->addSql('ALTER TABLE specs DROP INDEX specs_slug, ADD UNIQUE INDEX specs_slug (project_id, slug)');
        $this->addSql('ALTER TABLE specs DROP removed_at, DROP removed_by, DROP live');
        $this->addSql('ALTER TABLE tickets DROP removed_at, DROP removed_by');
    }
}
