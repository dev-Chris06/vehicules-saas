<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:bookings:expire', description: 'Expire les demandes de réservation hors délai')]
final class ExpireBookingsCommand
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $count = $this->entityManager->createQueryBuilder()->update(Booking::class, 'booking')
            ->set('booking.status', ':expired')
            ->where('booking.status = :sent AND booking.expiresAt <= :now')
            ->setParameter('expired', BookingStatus::Expired)
            ->setParameter('sent', BookingStatus::Sent)
            ->setParameter('now', new \DateTimeImmutable(), Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()->execute();

        $output->writeln(sprintf('%d demande(s) expirée(s).', $count));

        return 0;
    }
}
