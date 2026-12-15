<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Which agent a seat's supervisor starts, and which a session runs.
 *
 * Every seat and every session there was says claude-code, the one agent
 * the supervisor hosted before.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261215131900 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Which agent a seat\'s supervisor starts (claude-code or codex), and which a session runs.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE agent_sessions ADD agent VARCHAR(16) DEFAULT \'claude-code\' NOT NULL');
        $this->addSql('ALTER TABLE seats ADD agent VARCHAR(16) DEFAULT \'claude-code\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE agent_sessions DROP agent');
        $this->addSql('ALTER TABLE seats DROP agent');
    }
}
