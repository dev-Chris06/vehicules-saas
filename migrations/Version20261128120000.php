<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les dates de refus et d’anonymisation des entreprises.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE company ADD rejected_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE company ADD anonymized_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql("UPDATE company SET rejected_at = NOW() WHERE status = 'rejected' AND rejected_at IS NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE company DROP rejected_at');
        $this->addSql('ALTER TABLE company DROP anonymized_at');
    }
}
