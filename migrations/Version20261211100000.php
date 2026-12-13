<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Espace client (ADR 0007, lot 1) : carnet d'adresses, profil et adresse de livraison figée sur la commande.
 */
final class Version20261211100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée la table address, ajoute le profil à user (first_name, last_name, phone, pending_email) et l\'adresse de livraison figée à order (shipping_*) ; normalise les emails existants en minuscules.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE address (id BINARY(16) NOT NULL, label VARCHAR(50) DEFAULT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, company VARCHAR(100) DEFAULT NULL, line1 VARCHAR(255) NOT NULL, line2 VARCHAR(255) DEFAULT NULL, postal_code VARCHAR(20) NOT NULL, city VARCHAR(100) NOT NULL, country_code CHAR(2) NOT NULL, phone VARCHAR(30) DEFAULT NULL, is_default TINYINT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, owner_id BINARY(16) NOT NULL, INDEX IDX_D4E6F817E3C61F9 (owner_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE address ADD CONSTRAINT FK_D4E6F817E3C61F9 FOREIGN KEY (owner_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user ADD first_name VARCHAR(100) DEFAULT NULL, ADD last_name VARCHAR(100) DEFAULT NULL, ADD phone VARCHAR(30) DEFAULT NULL, ADD pending_email VARCHAR(180) DEFAULT NULL');
        $this->addSql('ALTER TABLE `order` ADD shipping_first_name VARCHAR(100) DEFAULT NULL, ADD shipping_last_name VARCHAR(100) DEFAULT NULL, ADD shipping_company VARCHAR(100) DEFAULT NULL, ADD shipping_line1 VARCHAR(255) DEFAULT NULL, ADD shipping_line2 VARCHAR(255) DEFAULT NULL, ADD shipping_postal_code VARCHAR(20) DEFAULT NULL, ADD shipping_city VARCHAR(100) DEFAULT NULL, ADD shipping_country_code CHAR(2) DEFAULT NULL, ADD shipping_phone VARCHAR(30) DEFAULT NULL');

        // Normalisation des emails (minuscules, sans espaces). Risque d'unicité : la collation MariaDB
        // par défaut est insensible à la casse, donc seuls deux emails ne différant que par des espaces
        // en bordure pourraient entrer en collision ; l'index unique ferait alors échouer la migration
        // (aucune donnée modifiée, car DDL/DML non transactionnels : à corriger à la main avant relance).
        $this->addSql('UPDATE user SET email = LOWER(TRIM(email))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE address DROP FOREIGN KEY FK_D4E6F817E3C61F9');
        $this->addSql('DROP TABLE address');
        $this->addSql('ALTER TABLE user DROP first_name, DROP last_name, DROP phone, DROP pending_email');
        $this->addSql('ALTER TABLE `order` DROP shipping_first_name, DROP shipping_last_name, DROP shipping_company, DROP shipping_line1, DROP shipping_line2, DROP shipping_postal_code, DROP shipping_city, DROP shipping_country_code, DROP shipping_phone');
        // Normalisation des emails (UPDATE de up()) : pas de retour arrière possible, la casse et les espaces d'origine sont perdus.
    }
}
