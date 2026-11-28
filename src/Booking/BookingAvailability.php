<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\Booking;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;

final class BookingAvailability
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function isFree(Vehicle $vehicle, RentalDates $dates): bool
    {
        return (int) $this->entityManager->createQueryBuilder()->select('COUNT(booking.id)')
            ->from(Booking::class, 'booking')
            ->where('booking.vehicle = :vehicle AND booking.status IN (:statuses)')
            ->andWhere('booking.startsOn < :endDate AND booking.endsOn > :startDate')
            ->setParameter('vehicle', $vehicle)
            ->setParameter('statuses', array_column(Booking::OCCUPIES_DATES, 'value'))
            ->setParameter('startDate', $dates->from, 'date_immutable')
            ->setParameter('endDate', $dates->until, 'date_immutable')
            ->getQuery()->getSingleScalarResult() === 0;
    }
}
