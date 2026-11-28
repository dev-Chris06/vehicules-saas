<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_inspection_booking_phase', columns: ['booking_id', 'phase'])]
class Inspection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public readonly \DateTimeImmutable $recordedAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Booking $booking,
        #[ORM\Column(length: 10)]
        public readonly string $phase,
        #[ORM\Column]
        public readonly int $mileage,
        #[ORM\Column]
        public readonly int $fuel,
        #[ORM\Column(type: Types::TEXT)]
        public readonly string $notes,
        #[ORM\Column(type: Types::JSON)]
        public readonly array $photos,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        public private(set) ?array $contract,
    ) {
        if (!in_array($phase, ['depart', 'retour'], true) || $mileage < 0 || $mileage > 10_000_000 || $fuel < 0 || $fuel > 100
            || mb_strlen($notes) > 2000 || $photos === [] || count($photos) > 5) {
            throw new \InvalidArgumentException('Vérifie le kilométrage, le carburant et les photos.');
        }

        $this->recordedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function anonymizeContract(): void
    {
        if ($this->contract === null) {
            return;
        }

        $this->contract['client'] = 'Client anonymisé';
        $this->contract['company'] = 'Entreprise anonymisée';
        unset($this->contract['plate']);
    }
}
