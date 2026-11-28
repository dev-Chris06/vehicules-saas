<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128120100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Autorise plusieurs messages d’achat par client et véhicule.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_sale_lead_client_vehicle');
        $this->addSql('CREATE INDEX idx_sale_lead_client_vehicle_created ON sale_lead (client_id, vehicle_id, created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_sale_lead_client_vehicle_created');
        $this->addSql('CREATE UNIQUE INDEX uniq_sale_lead_client_vehicle ON sale_lead (client_id, vehicle_id)');
    }
}
