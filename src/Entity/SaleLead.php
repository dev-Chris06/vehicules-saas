<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_sale_lead_client_vehicle', columns: ['client_id', 'vehicle_id'])]
class SaleLead
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public readonly \DateTimeImmutable $createdAt;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Vehicle $vehicle,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly User $client,
        #[ORM\Column(type: Types::TEXT)]
        public readonly string $message,
    ) {
        if (!$client->hasVerifiedPhone() || $vehicle->salePrice === null || $vehicle->saleStatus !== 'available'
            || !$vehicle->isPublicAt(new \DateTimeImmutable()) || $message === '' || mb_strlen($message) > 1000) {
            throw new \DomainException('La demande exige un numéro vérifié et un message de 1 à 1 000 caractères pour une annonce disponible.');
        }

        $this->createdAt = new \DateTimeImmutable();
    }
}
