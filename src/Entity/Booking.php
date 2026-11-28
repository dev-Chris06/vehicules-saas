<?php

declare(strict_types=1);

namespace App\Entity;

use App\Booking\RentalDates;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'vehicle_booking')]
#[ORM\Index(name: 'idx_vehicle_booking_status', columns: ['vehicle_id', 'status'])]
class Booking
{
    public const OCCUPIES_DATES = [BookingStatus::Accepted, BookingStatus::Ongoing, BookingStatus::Blocked];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) \DateTimeImmutable $startsOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) \DateTimeImmutable $endsOn;

    #[ORM\Column(length: 16, enumType: BookingStatus::class)]
    private BookingStatus $status;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $expiresAt;

    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    public private(set) ?int $estimatedPrice;

    #[ORM\Column(length: 500, nullable: true)]
    public private(set) ?string $reason = null;

    private function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public readonly Vehicle $vehicle,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        public readonly ?User $client,
        #[ORM\Column(length: 150, nullable: true)]
        public readonly ?string $offlineClient,
        RentalDates $dates,
        BookingStatus $status,
        \DateTimeImmutable $now,
    ) {
        $this->startsOn = $dates->from;
        $this->endsOn = $dates->until;
        $this->status = $status;
        $this->expiresAt = $status === BookingStatus::Sent ? $now->modify(sprintf('+%d hours', $vehicle->company->bookingTimeoutHours)) : null;
        $this->estimatedPrice = $status === BookingStatus::Blocked ? null : $vehicle->estimate($dates);
    }

    public static function online(Vehicle $vehicle, User $client, RentalDates $dates, \DateTimeImmutable $now): self
    {
        if (!$client->hasVerifiedPhone() || $vehicle->dailyRate === null || !$vehicle->isPublicAt($now)) {
            throw new \DomainException('La demande exige un téléphone vérifié et une annonce de location disponible.');
        }

        return new self($vehicle, $client, null, $dates, BookingStatus::Sent, $now);
    }

    public static function manual(Vehicle $vehicle, RentalDates $dates, \DateTimeImmutable $now, ?string $client): self
    {
        if ($vehicle->archived || $vehicle->maintenance || $vehicle->saleStatus === 'sold' || !$vehicle->company->isPublicAt($now)) {
            throw new \DomainException('Les nouvelles réservations exigent un accès actif.');
        }
        if ($client !== null && ($vehicle->dailyRate === null || $client === '' || mb_strlen($client) > 150)) {
            throw new \DomainException('Indique un client pour un véhicule proposé à la location.');
        }

        return new self($vehicle, null, $client, $dates, $client === null ? BookingStatus::Blocked : BookingStatus::Accepted, $now);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStatus(): BookingStatus
    {
        return $this->status === BookingStatus::Sent && $this->expiresAt <= new \DateTimeImmutable()
            ? BookingStatus::Expired
            : $this->status;
    }

    public function getClientLabel(): string
    {
        return $this->client?->getName() ?? $this->offlineClient ?? 'Blocage manuel';
    }

    public function respond(BookingStatus $status, string $reason, \DateTimeImmutable $now): void
    {
        $before = $this->getStatus();
        $allowed = match ($before) {
            BookingStatus::Sent => [BookingStatus::Accepted, BookingStatus::Rejected, BookingStatus::Cancelled],
            BookingStatus::Accepted => [BookingStatus::Ongoing, BookingStatus::Cancelled],
            BookingStatus::Blocked => [BookingStatus::Cancelled],
            BookingStatus::Ongoing => [BookingStatus::Completed],
            default => [],
        };
        if (!in_array($status, $allowed, true)) {
            throw new \DomainException('Cette opération est indisponible pour le statut actuel.');
        }
        if ($status === BookingStatus::Accepted && (!$this->vehicle->company->isPublicAt($now) || $this->vehicle->archived || $this->vehicle->maintenance || $this->vehicle->saleStatus === 'sold' || $this->vehicle->dailyRate === null || $this->startsOn->format('Y-m-d') < RentalDates::today()->format('Y-m-d'))) {
            throw new \DomainException('Ce véhicule ou cette période ne peut plus être réservé.');
        }
        if ($status === BookingStatus::Rejected && ($reason === '' || mb_strlen($reason) > 500)) {
            throw new \DomainException('Indique un motif de refus de 500 caractères maximum.');
        }

        $this->status = $status;
        $this->reason = $status === BookingStatus::Rejected ? $reason : null;
    }
}
