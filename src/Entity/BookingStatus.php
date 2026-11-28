<?php

declare(strict_types=1);

namespace App\Entity;

enum BookingStatus: string
{
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Ongoing = 'ongoing';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Envoyée',
            self::Accepted => 'Acceptée',
            self::Rejected => 'Refusée',
            self::Expired => 'Expirée',
            self::Ongoing => 'En cours',
            self::Completed => 'Terminée',
            self::Cancelled => 'Annulée',
            self::Blocked => 'Blocage manuel',
        };
    }
}
