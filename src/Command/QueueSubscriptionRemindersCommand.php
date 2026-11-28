<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\CompanyStatus;
use App\Notification\Notifications;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:subscriptions:remind', description: 'Planifie les accompagnements et rappels d’abonnement')]
final class QueueSubscriptionRemindersCommand
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly Notifications $notifications)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $zone = new \DateTimeZone('Africa/Porto-Novo');
        $today = new \DateTimeImmutable('today', $zone);
        $companies = $this->manager->getRepository(Company::class)->findBy(['status' => CompanyStatus::Verified]);

        foreach ($companies as $company) {
            if ($company->suspensionReason !== null || $company->accessEndsAt() === null) {
                continue;
            }

            $end = $company->accessEndsAt()->setTimezone($zone)->setTime(0, 0);
            $lastDay = $end->modify('-1 day');
            $remaining = (int) $today->diff($lastDay)->format('%r%a');
            if (in_array($remaining, [0, 1, 3, 7], true)) {
                $this->notifications->toCompany(
                    $company, 'end-'.$company->getId().'-'.$end->format('Y-m-d').'-'.$remaining,
                    'Échéance de l’abonnement',
                    sprintf('Accès à %s jusqu’au %s inclus. Retrouvez le renouvellement dans Mon abonnement.', $company->name, $lastDay->format('d/m/Y')),
                    roles: [CompanyRole::Owner],
                );
            }
            if ($remaining === -1) {
                $this->notifications->toCompany(
                    $company, 'expired-'.$company->getId().'-'.$end->format('Y-m-d'),
                    'Accès restreint', 'La période a pris fin. Connecte-toi et ouvre Mon abonnement pour renouveler.',
                    roles: [CompanyRole::Owner],
                );
            }

            if ($company->paidUntil !== null || $today >= $end || $company->verifiedAt === null) {
                continue;
            }
            $trialStart = $company->verifiedAt->setTimezone($zone)->setTime(0, 0);
            $elapsed = (int) $trialStart->diff($today)->format('%r%a');
            $tip = match ($elapsed) {
                1 => 'Ajoute et publie tes trois premiers véhicules.',
                7 => 'Partage le lien de ton mini-site avec tes clients.',
                14 => 'Vérifie tes demandes de réservation et réponds à la première.',
                21 => 'Retrouve ton parc et tes réservations dans ton espace.',
                default => null,
            };
            if ($tip !== null) {
                $this->notifications->toCompany($company, 'trial-'.$company->getId().'-'.$elapsed, 'Ton essai', $tip);
            }
        }

        $output->writeln('Rappels du jour mis en file.');

        return 0;
    }
}
