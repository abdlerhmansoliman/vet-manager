<?php

declare(strict_types=1);

namespace App\Enums;

enum PregnancyCheckResult: string
{
    case Pregnant = 'pregnant';
    case NonPregnant = 'non_pregnant';

    public function label(): string
    {
        return match ($this) {
            self::Pregnant => 'Pregnant',
            self::NonPregnant => 'Non-Pregnant',
        };
    }
}
