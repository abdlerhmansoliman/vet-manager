<?php

declare(strict_types=1);

namespace App\Enums;

enum UterineEdemaGrade: string
{
    case Grade0 = '0';
    case Grade1 = '1';
    case Grade2 = '2';
    case Grade3 = '3';
    case HyperEdema = 'hyper_edema';

    public function label(): string
    {
        return match ($this) {
            self::Grade0 => '0',
            self::Grade1 => '1',
            self::Grade2 => '2',
            self::Grade3 => '3',
            self::HyperEdema => 'Hyper-edema',
        };
    }
}
