<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A log of what happens to the people who sign in: a password changed,
 * reset or set, who did it and to whom.
 *
 * Generated from the entities in src/Entity (doctrine:migrations:diff).
 */
final class Version20261215012719 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The people\'s log: each password changed, reset or set, with who did it and never the password.';
    }

    public function isTransactional(): bool
    {
        // MySQL commits by itself around each CREATE TABLE.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE person_log (id INT AUTO_INCREMENT NOT NULL, at DATETIME NOT NULL, actor VARCHAR(190) NOT NULL, kind VARCHAR(16) NOT NULL, about_name VARCHAR(100) NOT NULL, body LONGTEXT NOT NULL, user_id INT DEFAULT NULL, about_id INT DEFAULT NULL, INDEX person_log_at (at), INDEX IDX_C72AFDEA76ED395 (user_id), INDEX IDX_C72AFDED087DB59 (about_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE person_log ADD CONSTRAINT FK_C72AFDEA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE person_log ADD CONSTRAINT FK_C72AFDED087DB59 FOREIGN KEY (about_id) REFERENCES users (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE person_log DROP FOREIGN KEY FK_C72AFDEA76ED395');
        $this->addSql('ALTER TABLE person_log DROP FOREIGN KEY FK_C72AFDED087DB59');
        $this->addSql('DROP TABLE person_log');
    }
}
