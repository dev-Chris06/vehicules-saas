<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128120200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les contraintes CHECK sur les statuts métier.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE company ADD CONSTRAINT chk_company_status CHECK (status IN ('pending', 'verified', 'rejected'))");
        $this->addSql("ALTER TABLE vehicle ADD CONSTRAINT chk_vehicle_sale_status CHECK (sale_status IN ('available', 'reserved', 'sold'))");
        $this->addSql("ALTER TABLE vehicle_booking ADD CONSTRAINT chk_booking_status CHECK (status IN ('sent', 'accepted', 'rejected', 'expired', 'ongoing', 'completed', 'cancelled', 'blocked'))");
        $this->addSql("ALTER TABLE subscription_payment ADD CONSTRAINT chk_payment_status CHECK (status IN ('pending', 'approved', 'rejected'))");
        $this->addSql("ALTER TABLE report ADD CONSTRAINT chk_report_status CHECK (status IN ('open', 'dismissed', 'hidden'))");
        $this->addSql("ALTER TABLE inspection ADD CONSTRAINT chk_inspection_phase CHECK (phase IN ('depart', 'retour'))");
        $this->addSql("ALTER TABLE booking_document ADD CONSTRAINT chk_booking_document_kind CHECK (kind IN ('identity', 'license'))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE company DROP CONSTRAINT chk_company_status');
        $this->addSql('ALTER TABLE vehicle DROP CONSTRAINT chk_vehicle_sale_status');
        $this->addSql('ALTER TABLE vehicle_booking DROP CONSTRAINT chk_booking_status');
        $this->addSql('ALTER TABLE subscription_payment DROP CONSTRAINT chk_payment_status');
        $this->addSql('ALTER TABLE report DROP CONSTRAINT chk_report_status');
        $this->addSql('ALTER TABLE inspection DROP CONSTRAINT chk_inspection_phase');
        $this->addSql('ALTER TABLE booking_document DROP CONSTRAINT chk_booking_document_kind');
    }
}
