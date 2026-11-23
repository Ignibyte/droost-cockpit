<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Agent sessions a supervisor hosts: sessions, requests, commands, entries.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261123041358 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Agent sessions: what a supervisor hosts, what it waits on a person for, what a person asks of it, and its journal.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE agent_sessions (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(16) NOT NULL, agent_session_id VARCHAR(100) NOT NULL, model VARCHAR(100) NOT NULL, permission_mode VARCHAR(32) NOT NULL, last_text LONGTEXT NOT NULL, headline VARCHAR(500) NOT NULL, report MEDIUMTEXT NOT NULL, cost_usd DOUBLE PRECISION NOT NULL, narrator_cost_usd DOUBLE PRECISION NOT NULL, turns INT NOT NULL, interventions INT NOT NULL, break_glass VARCHAR(500) NOT NULL, started_at DATETIME NOT NULL, heartbeat_at DATETIME NOT NULL, ended_at DATETIME DEFAULT NULL, ticket_key VARCHAR(64) DEFAULT NULL, title VARCHAR(255) NOT NULL, cwd VARCHAR(500) NOT NULL, host VARCHAR(190) NOT NULL, project_id INT NOT NULL, seat_id INT NOT NULL, INDEX agent_sessions_open (project_id, status), INDEX agent_sessions_ticket (project_id, ticket_key), INDEX IDX_ACB18487166D1F9C (project_id), INDEX IDX_ACB18487C1DAFE35 (seat_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE session_commands (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, taken_at DATETIME DEFAULT NULL, type VARCHAR(16) NOT NULL, payload LONGTEXT NOT NULL, asked_by VARCHAR(190) NOT NULL, session_id INT NOT NULL, INDEX IDX_11927344613FECDF (session_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE session_entries (id INT AUTO_INCREMENT NOT NULL, received_at DATETIME NOT NULL, stream VARCHAR(8) NOT NULL, kind VARCHAR(16) NOT NULL, body LONGTEXT NOT NULL, at VARCHAR(40) NOT NULL, session_id INT NOT NULL, INDEX session_entries_session (session_id, stream, id), INDEX IDX_3F20319F613FECDF (session_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE session_requests (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(16) NOT NULL, questions LONGTEXT NOT NULL, tool VARCHAR(100) NOT NULL, title VARCHAR(255) NOT NULL, reason LONGTEXT NOT NULL, summary LONGTEXT NOT NULL, answers LONGTEXT NOT NULL, decision VARCHAR(8) NOT NULL, message LONGTEXT NOT NULL, answered_by VARCHAR(190) NOT NULL, answered_by_person TINYINT NOT NULL, asked_at DATETIME NOT NULL, answered_at DATETIME DEFAULT NULL, taken_at DATETIME DEFAULT NULL, kind VARCHAR(16) NOT NULL, session_id INT NOT NULL, INDEX session_requests_open (status, id), INDEX IDX_F029B639613FECDF (session_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE agent_sessions ADD CONSTRAINT FK_ACB18487166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE agent_sessions ADD CONSTRAINT FK_ACB18487C1DAFE35 FOREIGN KEY (seat_id) REFERENCES seats (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE session_commands ADD CONSTRAINT FK_11927344613FECDF FOREIGN KEY (session_id) REFERENCES agent_sessions (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE session_entries ADD CONSTRAINT FK_3F20319F613FECDF FOREIGN KEY (session_id) REFERENCES agent_sessions (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE session_requests ADD CONSTRAINT FK_F029B639613FECDF FOREIGN KEY (session_id) REFERENCES agent_sessions (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE agent_sessions DROP FOREIGN KEY FK_ACB18487166D1F9C');
        $this->addSql('ALTER TABLE agent_sessions DROP FOREIGN KEY FK_ACB18487C1DAFE35');
        $this->addSql('ALTER TABLE session_commands DROP FOREIGN KEY FK_11927344613FECDF');
        $this->addSql('ALTER TABLE session_entries DROP FOREIGN KEY FK_3F20319F613FECDF');
        $this->addSql('ALTER TABLE session_requests DROP FOREIGN KEY FK_F029B639613FECDF');
        $this->addSql('DROP TABLE agent_sessions');
        $this->addSql('DROP TABLE session_commands');
        $this->addSql('DROP TABLE session_entries');
        $this->addSql('DROP TABLE session_requests');
    }
}
