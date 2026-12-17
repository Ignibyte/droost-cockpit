<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * One-time sign-in links: whose each is, its token's hash, and its times.
 *
 * Generated from the entities in src/Entity (doctrine:schema:update
 * --dump-sql). Deleting a person deletes their links.
 */
final class Version20261217150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'One-time sign-in links: the person a link signs in, the SHA-256 of its token and never the token, when it was made, when it runs out and when it was used.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE login_links (id INT AUTO_INCREMENT NOT NULL, used_at DATETIME DEFAULT NULL, token_hash VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_D7F2668CB3BC57DA (token_hash), INDEX IDX_D7F2668CA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE login_links ADD CONSTRAINT FK_D7F2668CA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE login_links DROP FOREIGN KEY FK_D7F2668CA76ED395');
        $this->addSql('DROP TABLE login_links');
    }
}
