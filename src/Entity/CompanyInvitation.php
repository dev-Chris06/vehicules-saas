<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class CompanyInvitation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $acceptedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Company $company,
        #[ORM\Column(length: 16)]
        public readonly string $phone,
        #[ORM\Column(enumType: CompanyRole::class)]
        public readonly CompanyRole $role,
        #[ORM\Column(length: 64, unique: true)]
        private readonly string $tokenHash,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $expiresAt,
    ) {
        if ($role === CompanyRole::Owner) {
            throw new \InvalidArgumentException('Une invitation ne peut pas transférer la propriété.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function isAvailable(\DateTimeInterface $now): bool
    {
        return $this->acceptedAt === null && $this->expiresAt > $now && $this->company->isPublicAt($now);
    }

    public function accept(User $user, \DateTimeImmutable $now): Membership
    {
        if (!$this->isAvailable($now) || !$user->hasVerifiedPhone() || $user->getPhone() !== $this->phone) {
            throw new \DomainException('Cette invitation est indisponible pour ce compte.');
        }

        $this->acceptedAt = $now;

        return new Membership($this->company, $user, $this->role);
    }
}
