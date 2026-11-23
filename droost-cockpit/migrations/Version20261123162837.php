<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * What a project's agents are first told when the queue gives them a ticket.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261123162837 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A project\'s own first words for an agent; without any, the cockpit\'s are used.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE projects ADD first_prompt LONGTEXT DEFAULT NULL, ADD first_prompt_by VARCHAR(190) NOT NULL, ADD first_prompt_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE projects DROP first_prompt, DROP first_prompt_by, DROP first_prompt_at');
    }
}
