<?php

declare(strict_types=1);

namespace App\Entity;

enum CompanyStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente de vérification',
            self::Verified => 'Vérifiée',
            self::Rejected => 'Refusée',
        };
    }
}
