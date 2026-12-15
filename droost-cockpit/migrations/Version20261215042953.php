<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * An answer on record offered to a near question: how often it was taken,
 * turned down, and taken and later said to be wrong; and on a request, the
 * offered answers a person gave.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261215042953 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The counts of an answer on record offered to a near question, and the offered answers a request was given.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE recorded_answers ADD offer_taken INT NOT NULL, ADD offer_turned_down INT NOT NULL, ADD offer_taken_wrong INT NOT NULL');
        $this->addSql('ALTER TABLE session_requests ADD offer_taken LONGTEXT NOT NULL');
        // The rows that were there get an empty list, not an empty text.
        $this->addSql("UPDATE session_requests SET offer_taken = '[]' WHERE offer_taken = ''");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE recorded_answers DROP offer_taken, DROP offer_turned_down, DROP offer_taken_wrong');
        $this->addSql('ALTER TABLE session_requests DROP offer_taken');
    }
}
