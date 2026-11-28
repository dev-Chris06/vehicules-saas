<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class SubscriptionPayment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 12)]
    public private(set) string $status = 'pending';

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $submittedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $periodStartsAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $periodEndsAt = null;

    #[ORM\Column(length: 500, nullable: true)]
    public private(set) ?string $reason = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $reviewer = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public readonly Company $company,
        #[ORM\Column]
        public readonly int $months,
        #[ORM\Column]
        public readonly int $amount,
        #[ORM\Column(length: 80, unique: true)]
        public readonly string $reference,
        #[ORM\Column(length: 16)]
        public readonly string $recipientNumber,
        #[ORM\Column(length: 64, nullable: true)]
        public readonly ?string $proof = null,
    ) {
        if ($amount < 1 || !in_array($months, SubscriptionSettings::DURATIONS, true) || !preg_match('~^[A-Z0-9][A-Z0-9_./-]{3,79}$~D', $reference)) {
            throw new \InvalidArgumentException('Vérifie la durée et la référence mobile money (4 à 80 caractères).');
        }

        $this->submittedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'En attente',
            'approved' => 'Validé',
            'rejected' => 'Rejeté',
        };
    }

    public function review(User $user, string $decision, string $reason, \DateTimeImmutable $now): void
    {
        if ($this->status !== 'pending') {
            throw new \DomainException('Ce paiement a déjà été traité.');
        }
        $reason = trim($reason);
        if (!in_array($decision, ['approved', 'rejected'], true) || ($decision === 'rejected' && ($reason === '' || mb_strlen($reason) > 500))) {
            throw new \DomainException('Indique un motif de rejet de 500 caractères maximum.');
        }

        if ($decision === 'approved') {
            [$this->periodStartsAt, $this->periodEndsAt] = $this->company->extendAccess($this->months, $now);
        }

        $this->status = $decision;
        $this->reason = $decision === 'rejected' ? $reason : null;
        $this->reviewer = $user;
        $this->reviewedAt = $now;
    }
}
