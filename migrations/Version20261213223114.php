<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213223114 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Commande : horodatages de statut, transporteur, suivi, motif de remboursement, note interne (ADR 0008, lot 4).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `order` ADD paid_at DATETIME DEFAULT NULL, ADD shipped_at DATETIME DEFAULT NULL, ADD cancelled_at DATETIME DEFAULT NULL, ADD refunded_at DATETIME DEFAULT NULL, ADD shipping_carrier VARCHAR(30) DEFAULT NULL, ADD tracking_number VARCHAR(100) DEFAULT NULL, ADD refund_reason VARCHAR(255) DEFAULT NULL, ADD internal_note LONGTEXT DEFAULT NULL');

        // Reprise des horodatages : approximation, la date réelle de chaque transition n'a jamais été
        // conservée. On recopie `updated_at` (dernière modification) pour le statut courant.
        $this->addSql("UPDATE `order` SET paid_at = updated_at WHERE status IN ('paid', 'shipped', 'refunded')");
        $this->addSql("UPDATE `order` SET shipped_at = updated_at WHERE status = 'shipped'");
        $this->addSql("UPDATE `order` SET refunded_at = updated_at WHERE status = 'refunded'");
        $this->addSql("UPDATE `order` SET cancelled_at = updated_at WHERE status = 'cancelled'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `order` DROP paid_at, DROP shipped_at, DROP cancelled_at, DROP refunded_at, DROP shipping_carrier, DROP tracking_number, DROP refund_reason, DROP internal_note');
    }
}
