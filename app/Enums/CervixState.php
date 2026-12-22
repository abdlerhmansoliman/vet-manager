<?php

declare(strict_types=1);

namespace App\Enums;

enum CervixState: string
{
    case Closed = 'closed';
    case SemiClosed = 'semi_closed';
    case Open = 'open';
    case SemiOpen = 'semi_open';
    case Rigid = 'rigid';
    case Relaxed = 'relaxed';

    public function label(): string
    {
        return match ($this) {
            self::Closed => 'Closed',
            self::SemiClosed => 'Semi-Closed',
            self::Open => 'Open',
            self::SemiOpen => 'Semi-open',
            self::Rigid => 'Rigid',
            self::Relaxed => 'Relaxed',
        };
    }
}
