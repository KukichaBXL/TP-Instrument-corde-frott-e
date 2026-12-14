<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214110239 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE contact_request (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, notified TINYINT NOT NULL, created_at DATETIME NOT NULL, processed_at DATETIME DEFAULT NULL, name VARCHAR(100) NOT NULL, email VARCHAR(180) NOT NULL, subject VARCHAR(50) NOT NULL, message LONGTEXT NOT NULL, customer_id BINARY(16) DEFAULT NULL, INDEX IDX_CONTACT_REQUEST_STATUS_DATE (status, created_at), INDEX IDX_A1B8AE1E9395C3F3 (customer_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE contact_request ADD CONSTRAINT FK_A1B8AE1E9395C3F3 FOREIGN KEY (customer_id) REFERENCES user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE contact_request DROP FOREIGN KEY FK_A1B8AE1E9395C3F3');
        $this->addSql('DROP TABLE contact_request');
    }
}
