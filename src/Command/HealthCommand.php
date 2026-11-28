<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:health', description: 'Vérifie la base et les files de traitement différé')]
final class HealthCommand
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        try {
            $this->connection->executeQuery('SELECT 1');
        } catch (\Throwable $exception) {
            $output->writeln('<error>Base de données inaccessible : '.$exception->getMessage().'</error>');

            return Command::FAILURE;
        }

        $staleRequests = (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM vehicle_booking WHERE status = 'sent' AND expires_at < NOW() - INTERVAL '2 hours'",
        );
        $dueNotifications = (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM notification_outbox
             WHERE sent_at IS NULL AND attempts < 10 AND available_at < NOW() - INTERVAL '1 hour'",
        );
        $overduePayments = (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM subscription_payment WHERE status = 'pending' AND submitted_at < NOW() - INTERVAL '24 hours'",
        );

        $output->writeln($staleRequests === 0
            ? '<info>Demandes expirées : aucune en retard.</info>'
            : sprintf('<error>%d demande(s) expirée(s) non traitées depuis plus de deux heures.</error>', $staleRequests));
        $output->writeln($dueNotifications === 0
            ? '<info>Notifications : aucune en retard.</info>'
            : sprintf('<error>%d notification(s) en attente depuis plus d’une heure.</error>', $dueNotifications));
        $output->writeln($overduePayments === 0
            ? '<info>Abonnements : aucun paiement en attente depuis plus de vingt-quatre heures.</info>'
            : sprintf('<comment>%d paiement(s) en attente depuis plus de vingt-quatre heures.</comment>', $overduePayments));

        if ($staleRequests > 0 || $dueNotifications > 0) {
            $output->writeln('<error>La planification des tâches est probablement interrompue.</error>');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
