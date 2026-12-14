<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Client : langue préférée (`fr` ou `en`) pour les emails traduits.
 */
final class Version20261214084249 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Client : colonne locale (langue des emails).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD locale VARCHAR(2) DEFAULT \'fr\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP locale');
    }
}
