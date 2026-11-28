<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_booking_document_kind', columns: ['booking_id', 'kind'])]
class BookingDocument
{
    public const KINDS = ['identity' => 'Pièce d’identité', 'license' => 'Permis de conduire'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public readonly \DateTimeImmutable $sharedAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Booking $booking,
        #[ORM\Column(length: 10)]
        public readonly string $kind,
        #[ORM\Column(length: 64)]
        public readonly string $storageKey,
    ) {
        if (!isset(self::KINDS[$kind])) {
            throw new \InvalidArgumentException('Ce type de document n’est pas pris en charge.');
        }

        $this->sharedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLabel(): string
    {
        return self::KINDS[$this->kind];
    }
}
