<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261124180243 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la vérification des entreprises et les dates d’essai.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE company ADD status VARCHAR(20) DEFAULT \'pending\' NOT NULL');
        $this->addSql('ALTER TABLE company ADD verified_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE company ADD trial_ends_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE company ADD rejection_reason VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE company ADD phone VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE company ADD description TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE company ADD tax_identifier VARCHAR(50) DEFAULT NULL');
        $this->addSql('ALTER TABLE company ADD identity_document VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE company ADD identity_digest VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE company DROP status');
        $this->addSql('ALTER TABLE company DROP verified_at');
        $this->addSql('ALTER TABLE company DROP trial_ends_at');
        $this->addSql('ALTER TABLE company DROP rejection_reason');
        $this->addSql('ALTER TABLE company DROP phone');
        $this->addSql('ALTER TABLE company DROP description');
        $this->addSql('ALTER TABLE company DROP tax_identifier');
        $this->addSql('ALTER TABLE company DROP identity_document');
        $this->addSql('ALTER TABLE company DROP identity_digest');
    }
}
