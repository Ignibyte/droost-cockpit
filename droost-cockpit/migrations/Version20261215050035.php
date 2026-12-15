<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The apps a person lets in: their connections, and the seat that is theirs.
 *
 * A connection keeps a code, an access token and a refresh token only as
 * their sha256. A seat with an owner belongs to that person, and goes with
 * them.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261215050035 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A person\'s connections of the apps they let in, and the seat each app signs in to, which belongs to the person.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE connections (id INT AUTO_INCREMENT NOT NULL, code_hash CHAR(64) DEFAULT NULL, code_expires_at DATETIME DEFAULT NULL, code_used_at DATETIME DEFAULT NULL, access_hash CHAR(64) DEFAULT NULL, access_expires_at DATETIME DEFAULT NULL, refresh_hash CHAR(64) DEFAULT NULL, spent_refresh_hash CHAR(64) DEFAULT NULL, refresh_expires_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, last_used_at DATETIME DEFAULT NULL, ended_at DATETIME DEFAULT NULL, client_id VARCHAR(255) NOT NULL, client_name VARCHAR(190) NOT NULL, redirect_uri VARCHAR(255) NOT NULL, code_challenge VARCHAR(128) NOT NULL, seat_id INT NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_BFF6FC15E7530879 (code_hash), UNIQUE INDEX UNIQ_BFF6FC15276104BE (access_hash), UNIQUE INDEX UNIQ_BFF6FC157B1870FA (refresh_hash), UNIQUE INDEX UNIQ_BFF6FC1511E02D9C (spent_refresh_hash), INDEX connections_user (user_id, ended_at), INDEX IDX_BFF6FC15C1DAFE35 (seat_id), INDEX IDX_BFF6FC15A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE connections ADD CONSTRAINT FK_BFF6FC15C1DAFE35 FOREIGN KEY (seat_id) REFERENCES seats (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE connections ADD CONSTRAINT FK_BFF6FC15A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE seats ADD owner_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE seats ADD CONSTRAINT FK_BFE257507E3C61F9 FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_BFE257507E3C61F9 ON seats (owner_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE connections DROP FOREIGN KEY FK_BFF6FC15C1DAFE35');
        $this->addSql('ALTER TABLE connections DROP FOREIGN KEY FK_BFF6FC15A76ED395');
        $this->addSql('DROP TABLE connections');
        $this->addSql('ALTER TABLE seats DROP FOREIGN KEY FK_BFE257507E3C61F9');
        $this->addSql('DROP INDEX IDX_BFE257507E3C61F9 ON seats');
        $this->addSql('ALTER TABLE seats DROP owner_id');
    }
}
