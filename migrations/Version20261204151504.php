<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Champs éditoriaux « maison de luxe » du produit (ADR 0006, lot 2).
 */
final class Version20261204151504 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute à product les champs éditoriaux (maker, instrument_size, year_made, origin, woods, provenance, has_certificate, included_services, featured).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product ADD maker VARCHAR(150) DEFAULT NULL, ADD instrument_size VARCHAR(30) DEFAULT NULL, ADD year_made SMALLINT UNSIGNED DEFAULT NULL, ADD origin VARCHAR(150) DEFAULT NULL, ADD woods VARCHAR(255) DEFAULT NULL, ADD provenance LONGTEXT DEFAULT NULL, ADD has_certificate TINYINT DEFAULT 0 NOT NULL, ADD included_services LONGTEXT DEFAULT NULL, ADD featured TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product DROP maker, DROP instrument_size, DROP year_made, DROP origin, DROP woods, DROP provenance, DROP has_certificate, DROP included_services, DROP featured');
    }
}
