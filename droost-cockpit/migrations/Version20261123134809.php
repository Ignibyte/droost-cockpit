<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The queue's limits and order, what a ticket waits on, stuck sessions, and
 * answers on record.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261123134809 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The queue: limits, order and what a ticket waits on; what the cockpit notices of a stuck session; answers on record.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE recorded_answers (id INT AUTO_INCREMENT NOT NULL, answer LONGTEXT NOT NULL, recorded_by VARCHAR(190) NOT NULL, by_person TINYINT NOT NULL, recorded_at DATETIME NOT NULL, uses INT NOT NULL, overruled INT NOT NULL, last_used_at DATETIME DEFAULT NULL, retired_at DATETIME DEFAULT NULL, retired_by VARCHAR(190) NOT NULL, question_key VARCHAR(64) NOT NULL, question LONGTEXT NOT NULL, project_id INT NOT NULL, INDEX recorded_answers_key (project_id, question_key), INDEX IDX_437C9E81166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE recorded_answers ADD CONSTRAINT FK_437C9E81166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE agent_sessions ADD activity_at DATETIME DEFAULT NULL, ADD stuck VARCHAR(16) NOT NULL, ADD stuck_detail VARCHAR(500) NOT NULL, ADD stuck_at DATETIME DEFAULT NULL, ADD watch_from INT NOT NULL, ADD budget_usd DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE projects ADD queue_held TINYINT NOT NULL, ADD at_once INT NOT NULL, ADD day_budget_usd DOUBLE PRECISION DEFAULT NULL, ADD run_budget_usd DOUBLE PRECISION DEFAULT NULL, ADD queue_changed_by VARCHAR(190) NOT NULL, ADD queue_changed_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE session_requests ADD from_record LONGTEXT NOT NULL, ADD overruled_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE tickets ADD queue_rank INT NOT NULL, ADD waits_on LONGTEXT NOT NULL');
        // The rows that were there get an empty list, not an empty text.
        $this->addSql("UPDATE session_requests SET from_record = '[]' WHERE from_record = ''");
        $this->addSql("UPDATE tickets SET waits_on = '[]' WHERE waits_on = ''");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE recorded_answers DROP FOREIGN KEY FK_437C9E81166D1F9C');
        $this->addSql('DROP TABLE recorded_answers');
        $this->addSql('ALTER TABLE agent_sessions DROP activity_at, DROP stuck, DROP stuck_detail, DROP stuck_at, DROP watch_from, DROP budget_usd');
        $this->addSql('ALTER TABLE projects DROP queue_held, DROP at_once, DROP day_budget_usd, DROP run_budget_usd, DROP queue_changed_by, DROP queue_changed_at');
        $this->addSql('ALTER TABLE session_requests DROP from_record, DROP overruled_at');
        $this->addSql('ALTER TABLE tickets DROP queue_rank, DROP waits_on');
    }
}
