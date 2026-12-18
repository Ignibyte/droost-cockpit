<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * What one session may cost is the seat's, and no longer the project's.
 *
 * A project's value is not carried to its seats: a seat has no limit until
 * a person sets one.
 */
final class Version20261218190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'What one session may cost is a setting of the agent\'s seat, empty until a person sets it; the project\'s limit on one session\'s cost is gone, and its values with it.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seats ADD session_budget_usd DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE projects DROP run_budget_usd');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE projects ADD run_budget_usd DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE seats DROP session_budget_usd');
    }
}
