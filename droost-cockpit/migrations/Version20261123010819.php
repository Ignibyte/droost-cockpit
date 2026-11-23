<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The cockpit's schema as of 0.2.0.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff). A
 * later change to an entity gets a migration of its own beside this one.
 */
final class Version20261123010819 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The cockpit\'s schema, 0.2.0: projects, people, seats, tickets, events, runs, questions, specs, knowledge, documents, diffs.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE documents (id INT AUTO_INCREMENT NOT NULL, sha CHAR(64) NOT NULL, bytes INT NOT NULL, synced_at DATETIME NOT NULL, path VARCHAR(255) NOT NULL, body MEDIUMTEXT NOT NULL, project_id INT NOT NULL, FULLTEXT INDEX documents_text (path, body), UNIQUE INDEX documents_path (project_id, path), INDEX IDX_A2B07288166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE events (id INT AUTO_INCREMENT NOT NULL, event_id VARCHAR(64) NOT NULL, seq INT NOT NULL, run_id VARCHAR(100) NOT NULL, work_item_id VARCHAR(64) DEFAULT NULL, type VARCHAR(64) NOT NULL, at VARCHAR(40) NOT NULL, payload LONGTEXT NOT NULL, received_at DATETIME NOT NULL, project_id INT NOT NULL, seat_id INT DEFAULT NULL, INDEX events_run (project_id, run_id, id), INDEX events_item (project_id, work_item_id, id), UNIQUE INDEX events_event (project_id, event_id), INDEX IDX_5387574A166D1F9C (project_id), INDEX IDX_5387574AC1DAFE35 (seat_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE knowledge (id INT AUTO_INCREMENT NOT NULL, superseded_by INT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, kind VARCHAR(16) NOT NULL, title VARCHAR(255) NOT NULL, body MEDIUMTEXT NOT NULL, tags VARCHAR(255) NOT NULL, author VARCHAR(190) NOT NULL, project_id INT DEFAULT NULL, INDEX knowledge_project (project_id, kind), FULLTEXT INDEX knowledge_text (title, body, tags), INDEX IDX_9E072E1D166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE projects (id INT AUTO_INCREMENT NOT NULL, ticket_prefix VARCHAR(32) NOT NULL, next_number INT NOT NULL, description LONGTEXT NOT NULL, repo VARCHAR(255) NOT NULL, facts LONGTEXT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, slug VARCHAR(64) NOT NULL, name VARCHAR(190) NOT NULL, UNIQUE INDEX UNIQ_5C93B3A4989D9B62 (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE questions (id INT AUTO_INCREMENT NOT NULL, options LONGTEXT NOT NULL, recommended INT DEFAULT NULL, status VARCHAR(16) NOT NULL, answer LONGTEXT DEFAULT NULL, answered_by VARCHAR(190) DEFAULT NULL, answered_via VARCHAR(16) DEFAULT NULL, answered_by_person TINYINT NOT NULL, answered_at DATETIME DEFAULT NULL, delivered_at DATETIME DEFAULT NULL, run_id VARCHAR(100) NOT NULL, kind VARCHAR(16) NOT NULL, question_ref VARCHAR(190) NOT NULL, question LONGTEXT NOT NULL, asked_at VARCHAR(40) NOT NULL, project_id INT NOT NULL, INDEX questions_status (project_id, status), UNIQUE INDEX questions_ref (project_id, run_id, question_ref), INDEX IDX_8ADC54D5166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE runs (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(16) NOT NULL, phase VARCHAR(64) NOT NULL, attempts INT NOT NULL, failing LONGTEXT NOT NULL, levers LONGTEXT NOT NULL, outcome LONGTEXT NOT NULL, ended_at VARCHAR(40) DEFAULT NULL, last_event_at VARCHAR(40) NOT NULL, run_id VARCHAR(100) NOT NULL, kind VARCHAR(16) NOT NULL, ticket_key VARCHAR(64) DEFAULT NULL, started_at VARCHAR(40) NOT NULL, seat_id INT DEFAULT NULL, project_id INT NOT NULL, INDEX runs_status (project_id, status), INDEX runs_ticket (project_id, ticket_key), UNIQUE INDEX runs_run (project_id, run_id), INDEX IDX_803A7B1FC1DAFE35 (seat_id), INDEX IDX_803A7B1F166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE seats (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, last_seen_at DATETIME DEFAULT NULL, revoked_at DATETIME DEFAULT NULL, state VARCHAR(16) NOT NULL, state_note VARCHAR(255) NOT NULL, state_at DATETIME DEFAULT NULL, about LONGTEXT NOT NULL, name VARCHAR(100) NOT NULL, role VARCHAR(16) NOT NULL, host VARCHAR(40) NOT NULL, token_hash CHAR(64) NOT NULL, project_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_BFE257505E237E06 (name), UNIQUE INDEX UNIQ_BFE25750B3BC57DA (token_hash), INDEX IDX_BFE25750166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE spec_revisions (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, number INT NOT NULL, title VARCHAR(255) NOT NULL, body MEDIUMTEXT NOT NULL, author VARCHAR(190) NOT NULL, by_person TINYINT NOT NULL, note VARCHAR(255) NOT NULL, spec_id INT NOT NULL, UNIQUE INDEX spec_revisions_number (spec_id, number), INDEX IDX_A3219312AA8FA4FB (spec_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE specs (id INT AUTO_INCREMENT NOT NULL, body MEDIUMTEXT NOT NULL, status VARCHAR(16) NOT NULL, revision INT NOT NULL, approved_revision INT DEFAULT NULL, approved_by VARCHAR(190) NOT NULL, updated_by VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, slug VARCHAR(100) NOT NULL, title VARCHAR(255) NOT NULL, project_id INT NOT NULL, UNIQUE INDEX specs_slug (project_id, slug), INDEX IDX_DAAFDCB7166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE ticket_diffs (id INT AUTO_INCREMENT NOT NULL, base VARCHAR(190) NOT NULL, head VARCHAR(190) NOT NULL, body MEDIUMTEXT NOT NULL, files INT NOT NULL, additions INT NOT NULL, deletions INT NOT NULL, truncated TINYINT NOT NULL, sent_by VARCHAR(190) NOT NULL, at DATETIME NOT NULL, ticket_id INT NOT NULL, UNIQUE INDEX UNIQ_727FA6A7700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE ticket_log (id INT AUTO_INCREMENT NOT NULL, from_status VARCHAR(16) DEFAULT NULL, to_status VARCHAR(16) DEFAULT NULL, at DATETIME NOT NULL, actor VARCHAR(190) NOT NULL, kind VARCHAR(16) NOT NULL, body LONGTEXT NOT NULL, seat_id INT DEFAULT NULL, user_id INT DEFAULT NULL, ticket_id INT NOT NULL, INDEX ticket_log_at (at), INDEX IDX_8C46B3E9C1DAFE35 (seat_id), INDEX IDX_8C46B3E9A76ED395 (user_id), INDEX IDX_8C46B3E9700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE tickets (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(16) NOT NULL, priority SMALLINT NOT NULL, body MEDIUMTEXT NOT NULL, extra LONGTEXT NOT NULL, claimed_at DATETIME DEFAULT NULL, created_by VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, number INT NOT NULL, ticket_key VARCHAR(64) NOT NULL, title VARCHAR(255) NOT NULL, type VARCHAR(32) NOT NULL, assignee_seat_id INT DEFAULT NULL, spec_id INT DEFAULT NULL, project_id INT NOT NULL, INDEX tickets_queue (project_id, status, priority, number), UNIQUE INDEX tickets_key (project_id, ticket_key), INDEX IDX_54469DF4DC3952F9 (assignee_seat_id), INDEX IDX_54469DF4AA8FA4FB (spec_id), INDEX IDX_54469DF4166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE users (id INT AUTO_INCREMENT NOT NULL, roles LONGTEXT NOT NULL, created_at DATETIME NOT NULL, last_login_at DATETIME DEFAULT NULL, username VARCHAR(100) NOT NULL, display_name VARCHAR(190) NOT NULL, password VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_1483A5E9F85E0677 (username), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE documents ADD CONSTRAINT FK_A2B07288166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE events ADD CONSTRAINT FK_5387574A166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE events ADD CONSTRAINT FK_5387574AC1DAFE35 FOREIGN KEY (seat_id) REFERENCES seats (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE knowledge ADD CONSTRAINT FK_9E072E1D166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE questions ADD CONSTRAINT FK_8ADC54D5166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE runs ADD CONSTRAINT FK_803A7B1FC1DAFE35 FOREIGN KEY (seat_id) REFERENCES seats (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE runs ADD CONSTRAINT FK_803A7B1F166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE seats ADD CONSTRAINT FK_BFE25750166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE spec_revisions ADD CONSTRAINT FK_A3219312AA8FA4FB FOREIGN KEY (spec_id) REFERENCES specs (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE specs ADD CONSTRAINT FK_DAAFDCB7166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_diffs ADD CONSTRAINT FK_727FA6A7700047D2 FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_log ADD CONSTRAINT FK_8C46B3E9C1DAFE35 FOREIGN KEY (seat_id) REFERENCES seats (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE ticket_log ADD CONSTRAINT FK_8C46B3E9A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE ticket_log ADD CONSTRAINT FK_8C46B3E9700047D2 FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tickets ADD CONSTRAINT FK_54469DF4DC3952F9 FOREIGN KEY (assignee_seat_id) REFERENCES seats (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE tickets ADD CONSTRAINT FK_54469DF4AA8FA4FB FOREIGN KEY (spec_id) REFERENCES specs (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE tickets ADD CONSTRAINT FK_54469DF4166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE documents DROP FOREIGN KEY FK_A2B07288166D1F9C');
        $this->addSql('ALTER TABLE events DROP FOREIGN KEY FK_5387574A166D1F9C');
        $this->addSql('ALTER TABLE events DROP FOREIGN KEY FK_5387574AC1DAFE35');
        $this->addSql('ALTER TABLE knowledge DROP FOREIGN KEY FK_9E072E1D166D1F9C');
        $this->addSql('ALTER TABLE questions DROP FOREIGN KEY FK_8ADC54D5166D1F9C');
        $this->addSql('ALTER TABLE runs DROP FOREIGN KEY FK_803A7B1FC1DAFE35');
        $this->addSql('ALTER TABLE runs DROP FOREIGN KEY FK_803A7B1F166D1F9C');
        $this->addSql('ALTER TABLE seats DROP FOREIGN KEY FK_BFE25750166D1F9C');
        $this->addSql('ALTER TABLE spec_revisions DROP FOREIGN KEY FK_A3219312AA8FA4FB');
        $this->addSql('ALTER TABLE specs DROP FOREIGN KEY FK_DAAFDCB7166D1F9C');
        $this->addSql('ALTER TABLE ticket_diffs DROP FOREIGN KEY FK_727FA6A7700047D2');
        $this->addSql('ALTER TABLE ticket_log DROP FOREIGN KEY FK_8C46B3E9C1DAFE35');
        $this->addSql('ALTER TABLE ticket_log DROP FOREIGN KEY FK_8C46B3E9A76ED395');
        $this->addSql('ALTER TABLE ticket_log DROP FOREIGN KEY FK_8C46B3E9700047D2');
        $this->addSql('ALTER TABLE tickets DROP FOREIGN KEY FK_54469DF4DC3952F9');
        $this->addSql('ALTER TABLE tickets DROP FOREIGN KEY FK_54469DF4AA8FA4FB');
        $this->addSql('ALTER TABLE tickets DROP FOREIGN KEY FK_54469DF4166D1F9C');
        $this->addSql('DROP TABLE documents');
        $this->addSql('DROP TABLE events');
        $this->addSql('DROP TABLE knowledge');
        $this->addSql('DROP TABLE projects');
        $this->addSql('DROP TABLE questions');
        $this->addSql('DROP TABLE runs');
        $this->addSql('DROP TABLE seats');
        $this->addSql('DROP TABLE spec_revisions');
        $this->addSql('DROP TABLE specs');
        $this->addSql('DROP TABLE ticket_diffs');
        $this->addSql('DROP TABLE ticket_log');
        $this->addSql('DROP TABLE tickets');
        $this->addSql('DROP TABLE users');
    }
}
