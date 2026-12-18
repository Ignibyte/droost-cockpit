<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A project may read its tickets from Jira, and a ticket says where it is from.
 *
 * The project keeps the name of an account and the Jira project's key, and
 * how its last read went. No site, user or token is kept: those are lines
 * of the cockpit's environment.
 */
final class Version20261219090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A project names the Jira account and project its tickets are read from, empty until an admin sets them, and keeps when Jira was last read and why a read failed; a ticket keeps where it was read from, when, and its status there.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE projects ADD jira_account VARCHAR(32) NOT NULL, ADD jira_project VARCHAR(32) NOT NULL, ADD jira_set_by VARCHAR(190) NOT NULL, ADD jira_read_at DATETIME DEFAULT NULL, ADD jira_failed_at DATETIME DEFAULT NULL, ADD jira_error VARCHAR(255) NOT NULL');
        $this->addSql('ALTER TABLE tickets ADD source VARCHAR(16) NOT NULL, ADD source_read_at DATETIME DEFAULT NULL, ADD source_status VARCHAR(190) NOT NULL, ADD source_category VARCHAR(16) NOT NULL, ADD source_url VARCHAR(255) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tickets DROP source, DROP source_read_at, DROP source_status, DROP source_category, DROP source_url');
        $this->addSql('ALTER TABLE projects DROP jira_account, DROP jira_project, DROP jira_set_by, DROP jira_read_at, DROP jira_failed_at, DROP jira_error');
    }
}
