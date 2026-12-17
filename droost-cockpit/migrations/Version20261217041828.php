<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The Vault: a person's sealed passwords and other secrets.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 * Deleting a person deletes their vault, and deleting a vault its items.
 */
final class Version20261217041828 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The Vault: one vault for a person, with what unlocking it needs and never its password, and its items, each a name and a sealed value.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE and ALTER TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE vault_items (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, name VARCHAR(120) NOT NULL, sealed MEDIUMTEXT NOT NULL, vault_id INT NOT NULL, UNIQUE INDEX vault_items_name (vault_id, name), INDEX IDX_BC86253658AC2DF8 (vault_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE vaults (id INT AUTO_INCREMENT NOT NULL, wrong_tries INT NOT NULL, wait_until DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, public_key VARCHAR(64) NOT NULL, locked_key VARCHAR(255) NOT NULL, salt VARCHAR(32) NOT NULL, ops_limit INT NOT NULL, mem_limit INT NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_5798EF1CA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE vault_items ADD CONSTRAINT FK_BC86253658AC2DF8 FOREIGN KEY (vault_id) REFERENCES vaults (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE vaults ADD CONSTRAINT FK_5798EF1CA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vault_items DROP FOREIGN KEY FK_BC86253658AC2DF8');
        $this->addSql('ALTER TABLE vaults DROP FOREIGN KEY FK_5798EF1CA76ED395');
        $this->addSql('DROP TABLE vault_items');
        $this->addSql('DROP TABLE vaults');
    }
}
