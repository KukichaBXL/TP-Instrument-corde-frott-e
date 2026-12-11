<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * ADR 0008, lot 3 : journal des mouvements de stock et seuil d'alerte par produit.
 */
final class Version20261211123504 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Journal des mouvements de stock et seuil d'alerte par produit, avec reprise de l'existant";
    }

    public function up(Schema $schema): void
    {
        // Schéma (généré par make:migration, relu)
        $this->addSql('CREATE TABLE stock_movement (id INT AUTO_INCREMENT NOT NULL, product_name VARCHAR(255) NOT NULL, type VARCHAR(20) NOT NULL, quantity INT NOT NULL, stock_after INT UNSIGNED NOT NULL, reason VARCHAR(30) DEFAULT NULL, comment VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, product_id BINARY(16) DEFAULT NULL, order_id BINARY(16) DEFAULT NULL, author_id BINARY(16) DEFAULT NULL, INDEX IDX_STOCK_MOVEMENT_PRODUCT_DATE (product_id, created_at), INDEX IDX_BB1BC1B54584665A (product_id), INDEX IDX_BB1BC1B58D9F6D38 (order_id), INDEX IDX_BB1BC1B5F675F31B (author_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE stock_movement ADD CONSTRAINT FK_BB1BC1B54584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE stock_movement ADD CONSTRAINT FK_BB1BC1B58D9F6D38 FOREIGN KEY (order_id) REFERENCES `order` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE stock_movement ADD CONSTRAINT FK_BB1BC1B5F675F31B FOREIGN KEY (author_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE product ADD low_stock_threshold SMALLINT UNSIGNED DEFAULT NULL');

        // Reprise de données : seuil d'alerte de 3 pour les accessoires existants
        $this->addSql("UPDATE product SET low_stock_threshold = 3 WHERE category = 'accessory'");

        // Un mouvement initial par produit en stock, pour que stock = somme des mouvements
        $this->addSql("INSERT INTO stock_movement (product_id, product_name, type, quantity, stock_after, comment, created_at) SELECT id, name, 'initial', stock, stock, 'Reprise de l''existant', NOW() FROM product WHERE stock > 0");
    }

    public function down(Schema $schema): void
    {
        // Attention : le journal de stock est supprimé avec sa table (reprise et mouvements ultérieurs non restituables)
        $this->addSql('ALTER TABLE stock_movement DROP FOREIGN KEY FK_BB1BC1B54584665A');
        $this->addSql('ALTER TABLE stock_movement DROP FOREIGN KEY FK_BB1BC1B58D9F6D38');
        $this->addSql('ALTER TABLE stock_movement DROP FOREIGN KEY FK_BB1BC1B5F675F31B');
        $this->addSql('DROP TABLE stock_movement');
        $this->addSql('ALTER TABLE product DROP low_stock_threshold');
    }
}
