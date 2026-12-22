<?php

declare(strict_types=1);

namespace App\Enums;

enum ReproductiveCaseStatus: string
{
    case Monitoring = 'monitoring';
    case Inseminated = 'inseminated';
    case Pregnant = 'pregnant';
    case Empty = 'empty';
    case Delivered = 'delivered';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Monitoring => 'Monitoring',
            self::Inseminated => 'Inseminated',
            self::Pregnant => 'Pregnant',
            self::Empty => 'Empty / Open',
            self::Delivered => 'Delivered',
            self::Closed => 'Closed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isActive(): bool
    {
        return in_array($this, [
            self::Monitoring,
            self::Inseminated,
            self::Pregnant,
            self::Empty,
        ], true);
    }
}
