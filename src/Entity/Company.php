<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Company
{
    public const CITIES = ['Cotonou', 'Abomey-Calavi'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: CompanyStatus::class, options: ['default' => 'pending'])]
    private CompanyStatus $status = CompanyStatus::Pending;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $verifiedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $trialEndsAt = null;

    #[ORM\Column(length: 500, nullable: true)]
    public private(set) ?string $rejectionReason = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $paidUntil = null;

    #[ORM\Column(length: 500, nullable: true)]
    public private(set) ?string $suspensionReason = null;

    #[ORM\Column(options: ['default' => false])]
    public private(set) bool $siteShared = false;

    #[ORM\Column(options: ['default' => 12])]
    public private(set) int $bookingTimeoutHours = 12;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $rejectedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $anonymizedAt = null;

    #[ORM\Column(length: 64, nullable: true)]
    public private(set) ?string $logo = null;

    #[ORM\Column(length: 16, nullable: true)]
    public private(set) ?string $verificationPhone = null;

    public function __construct(
        #[ORM\Column(length: 150)]
        public private(set) string $name,
        #[ORM\Column(length: 150, unique: true)]
        public readonly string $slug,
        #[ORM\Column(length: 100)]
        public private(set) string $city,
        #[ORM\Column(length: 16, nullable: true)]
        public private(set) ?string $phone = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public private(set) ?string $description = null,
        #[ORM\Column(length: 50, nullable: true)]
        public private(set) ?string $taxIdentifier = null,
        #[ORM\Column(length: 64, nullable: true)]
        public private(set) ?string $identityDocument = null,
        #[ORM\Column(length: 64, nullable: true)]
        public private(set) ?string $identityDigest = null,
    ) {
        if (trim($name) === '' || mb_strlen($name) > 150 || trim($city) === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw new \InvalidArgumentException('Le nom, la ville et le slug de l’entreprise sont requis.');
        }
        $this->verificationPhone = $this->phone;
    }

    public function updateProfile(string $name, string $city, string $phone, ?string $description, ?string $newLogo): void
    {
        if ($name === '' || mb_strlen($name) > 150 || !in_array($city, self::CITIES, true) || ($description !== null && mb_strlen($description) > 1000)) {
            throw new \InvalidArgumentException('Vérifie le nom, la ville et la description.');
        }
        $this->name = $name;
        $this->city = $city;
        $this->verificationPhone ??= $this->phone;
        $this->phone = $phone;
        $this->description = $description;
        $this->logo = $newLogo ?? $this->logo;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function isPending(): bool
    {
        return $this->status === CompanyStatus::Pending;
    }

    public function isPublicAt(\DateTimeInterface $now): bool
    {
        return in_array($this->accessStatusAt($now), ['trial', 'active'], true);
    }

    public function canPrepareFleetAt(\DateTimeImmutable $now): bool
    {
        return $this->isPending() || $this->isPublicAt($now);
    }

    public function markSiteShared(): void
    {
        $this->siteShared = true;
    }

    public function configureBookingTimeout(int $hours): void
    {
        if ($hours < 1 || $hours > 168) {
            throw new \InvalidArgumentException('Le délai doit être compris entre une heure et sept jours.');
        }

        $this->bookingTimeoutHours = $hours;
    }

    public function isVerified(): bool
    {
        return $this->status === CompanyStatus::Verified;
    }

    public function accessStatusAt(\DateTimeInterface $now): string
    {
        if ($this->suspensionReason !== null) {
            return 'suspended';
        }
        if (!$this->isVerified()) {
            return $this->status->value;
        }
        if ($this->paidUntil !== null && $now < $this->paidUntil) {
            return 'active';
        }
        if ($this->trialEndsAt !== null && $now < $this->trialEndsAt) {
            return 'trial';
        }

        return 'expired';
    }

    public function accessEndsAt(): ?\DateTimeImmutable
    {
        return $this->paidUntil ?? $this->trialEndsAt;
    }

    public function isAccessEndingSoon(\DateTimeInterface $now): bool
    {
        $end = $this->accessEndsAt();

        return $this->isPublicAt($now) && $end !== null && $end <= \DateTimeImmutable::createFromInterface($now)->modify('+7 days');
    }

    public function extendAccess(int $months, \DateTimeImmutable $now): array
    {
        if (!$this->isVerified() || !in_array($months, [1, 3, 12], true)) {
            throw new \DomainException('Cette durée ne peut pas être activée.');
        }

        $now = $now->setTimezone(new \DateTimeZone('Africa/Porto-Novo'));
        $from = max($this->accessEndsAt() ?? $now, $now->setTime(0, 0))->setTimezone($now->getTimezone());
        $targetMonth = $from->modify('first day of this month')->modify(sprintf('+%d months', $months));
        $day = min((int) $from->format('j'), (int) $targetMonth->format('t'));
        $this->paidUntil = $targetMonth->setDate((int) $targetMonth->format('Y'), (int) $targetMonth->format('n'), $day);

        return [$from, $this->paidUntil];
    }

    public function extendTrial(int $days, \DateTimeImmutable $now): void
    {
        if (!$this->isVerified() || $this->paidUntil !== null || $this->trialEndsAt === null || $days < 1 || $days > 365) {
            throw new \DomainException('La prolongation de l’essai doit être comprise entre 1 et 365 jours et précéder tout abonnement payé.');
        }

        $today = $now->setTimezone(new \DateTimeZone('Africa/Porto-Novo'))->setTime(0, 0);
        $this->trialEndsAt = max($today, $this->trialEndsAt)->setTimezone($today->getTimezone())->modify(sprintf('+%d days', $days));
    }

    public function suspend(string $reason): void
    {
        $reason = trim($reason);
        if (!$this->isVerified() || $reason === '' || mb_strlen($reason) > 500) {
            throw new \DomainException('Une entreprise vérifiée et un motif de suspension sont requis.');
        }

        $this->suspensionReason = $reason;
    }

    public function reactivate(): void
    {
        $this->suspensionReason = null;
    }

    public function getStatusLabel(): string
    {
        return $this->status->label();
    }

    public function approve(\DateTimeImmutable $now, int $trialDays): void
    {
        if (!$this->isPending() || $trialDays < 1) {
            throw new \DomainException('Cette entreprise ne peut pas être validée.');
        }

        $this->status = CompanyStatus::Verified;
        $this->verifiedAt = $now;
        $this->trialEndsAt = $now->setTimezone(new \DateTimeZone('Africa/Porto-Novo'))
            ->setTime(0, 0)
            ->modify(sprintf('+%d days', $trialDays));
    }

    public function reject(string $reason): void
    {
        $reason = trim($reason);
        if (!$this->isPending() || $reason === '' || mb_strlen($reason) > 500) {
            throw new \DomainException('Un motif de refus de 1 à 500 caractères est requis pour une entreprise en attente.');
        }

        $this->status = CompanyStatus::Rejected;
        $this->rejectionReason = $reason;
        $this->rejectedAt = new \DateTimeImmutable();
    }

    public function purgeIdentityDocument(): void
    {
        $this->identityDocument = null;
        $this->identityDigest = null;
    }

    public function anonymize(\DateTimeImmutable $now): void
    {
        if ($this->anonymizedAt !== null) {
            throw new \DomainException('Cette entreprise est déjà anonymisée.');
        }
        if ($this->getId() === null) {
            throw new \LogicException('Une entreprise doit être enregistrée avant son anonymisation.');
        }

        $this->name = 'Entreprise #'.$this->getId();
        $this->phone = null;
        $this->verificationPhone = null;
        $this->description = null;
        $this->logo = null;
        $this->taxIdentifier = null;
        $this->identityDocument = null;
        $this->identityDigest = null;
        $this->rejectionReason = null;
        $this->anonymizedAt = $now;
    }
}
