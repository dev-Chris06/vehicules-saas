<?php

declare(strict_types=1);

namespace App\Identity;

final class PhoneNumber
{
    public static function normalize(string $input): string
    {
        $number = preg_replace('/[\s.-]+/u', '', trim($input)) ?? '';

        if (preg_match('/^01[0-9]{8}$/D', $number)) {
            $number = '+229'.$number;
        }

        if (!preg_match('/^\+[1-9][0-9]{6,14}$/D', $number)
            || (str_starts_with($number, '+229') && !preg_match('/^\+22901[0-9]{8}$/D', $number))) {
            throw new \InvalidArgumentException('Saisissez un numéro béninois à 10 chiffres ou un numéro au format international.');
        }

        return $number;
    }
}
