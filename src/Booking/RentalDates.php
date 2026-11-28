<?php

declare(strict_types=1);

namespace App\Booking;

final readonly class RentalDates
{
    private const TIMEZONE = 'Africa/Porto-Novo';

    public function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
    ) {
        if ($from < self::today() || $from >= $until || (int) $from->diff($until)->days > 365) {
            throw new \InvalidArgumentException('Choisis une période future de 1 à 365 jours.');
        }
    }

    public static function fromStrings(string $start, string $end): self
    {
        $timezone = new \DateTimeZone(self::TIMEZONE);
        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', $start, $timezone);
        $until = \DateTimeImmutable::createFromFormat('!Y-m-d', $end, $timezone);
        if (!$from || !$until || $from->format('Y-m-d') !== $start || $until->format('Y-m-d') !== $end) {
            throw new \InvalidArgumentException('Vérifie les dates de départ et de retour.');
        }

        return new self($from, $until);
    }

    public static function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today', new \DateTimeZone(self::TIMEZONE));
    }

    public function days(): int
    {
        return (int) $this->from->diff($this->until)->days;
    }
}
