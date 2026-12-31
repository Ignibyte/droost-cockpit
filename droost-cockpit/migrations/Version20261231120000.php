<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * An extension that is for projects is on or off for each project.
 *
 * A row keeps, for an extension's name and a project, whether it is on,
 * who last changed that and when. No row is off. The extension is kept by
 * its name: a row for an extension the cockpit no longer has is read by
 * nothing.
 */
final class Version20261231120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The table project_extensions keeps, for an extension that is for projects and a project, whether it is on, who last changed that and when; with no row it is off.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE project_extensions (id INT AUTO_INCREMENT NOT NULL, is_on TINYINT NOT NULL, changed_at DATETIME NOT NULL, name VARCHAR(64) NOT NULL, changed_by VARCHAR(190) NOT NULL, project_id INT NOT NULL, INDEX IDX_CD56E79B166D1F9C (project_id), UNIQUE INDEX project_extensions_one (name, project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE project_extensions ADD CONSTRAINT FK_CD56E79B166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project_extensions DROP FOREIGN KEY FK_CD56E79B166D1F9C');
        $this->addSql('DROP TABLE project_extensions');
    }
}
