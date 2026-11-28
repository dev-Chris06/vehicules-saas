<?php

declare(strict_types=1);

namespace App\Entity;

enum CompanyRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Agent = 'agent';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Propriétaire',
            self::Manager => 'Gestionnaire',
            self::Agent => 'Agent',
        };
    }
}
