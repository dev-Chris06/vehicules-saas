<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class SubscriptionSettings
{
    public const ID = 1;
    public const DURATIONS = [1, 3, 12];

    #[ORM\Id]
    #[ORM\Column]
    private int $id = self::ID;

    #[ORM\Column]
    public private(set) int $trialDays = 30;

    #[ORM\Column(length: 16, nullable: true)]
    public private(set) ?string $mobileNumber = null;

    #[ORM\Column]
    public private(set) int $oneMonth = 0;

    #[ORM\Column]
    public private(set) int $threeMonths = 0;

    #[ORM\Column]
    public private(set) int $twelveMonths = 0;

    public function price(int $months): int
    {
        return match ($months) {
            1 => $this->oneMonth,
            3 => $this->threeMonths,
            12 => $this->twelveMonths,
            default => 0,
        };
    }

    public function configure(int $trialDays, string $mobileNumber, int $oneMonth, int $threeMonths, int $twelveMonths): void
    {
        if ($trialDays < 1 || $trialDays > 365 || min($oneMonth, $threeMonths, $twelveMonths) < 1 || max($oneMonth, $threeMonths, $twelveMonths) > 1_000_000_000) {
            throw new \DomainException('Renseigne une durée d’essai de 1 à 365 jours et les trois montants en FCFA.');
        }

        $this->trialDays = $trialDays;
        $this->mobileNumber = $mobileNumber;
        $this->oneMonth = $oneMonth;
        $this->threeMonths = $threeMonths;
        $this->twelveMonths = $twelveMonths;
    }
}
