<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Review
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    public private(set) bool $visible = false;

    #[ORM\Column]
    public private(set) bool $moderated = false;

    public function __construct(
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Booking $booking,
        #[ORM\Column]
        public readonly int $rating,
        #[ORM\Column(type: Types::TEXT)]
        public readonly string $comment,
    ) {
        if ($booking->getStatus() !== BookingStatus::Completed || $rating < 1 || $rating > 5 || $comment === '' || mb_strlen($comment) > 1200) {
            throw new \DomainException('Ajoute une note de 1 à 5 et un commentaire pour une location terminée.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function moderate(bool $visible): void
    {
        $this->visible = $visible;
        $this->moderated = true;
    }
}
