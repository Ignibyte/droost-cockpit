<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The limits over all projects: one row for the whole cockpit, with no
 * limit until an admin sets one. A request for work locks this row.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261215040313 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The limits over all projects, one row, and no limit in it yet.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE cockpit_limits (id INT NOT NULL, at_once INT NOT NULL, day_budget_usd DOUBLE PRECISION DEFAULT NULL, changed_by VARCHAR(190) NOT NULL, changed_at DATETIME DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql("INSERT INTO cockpit_limits (id, at_once, day_budget_usd, changed_by, changed_at) VALUES (1, 0, NULL, '', NULL)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE cockpit_limits');
    }
}
