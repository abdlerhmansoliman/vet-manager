<?php

declare(strict_types=1);

namespace App\Enums;

enum UterineTone: string
{
    case Fair = 'fair';
    case Good = 'good';
    case Poor = 'poor';

    public function label(): string
    {
        return match ($this) {
            self::Fair => 'Fair',
            self::Good => 'Good',
            self::Poor => 'Poor',
        };
    }
}
