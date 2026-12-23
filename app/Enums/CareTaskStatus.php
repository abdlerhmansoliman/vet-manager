<?php

declare(strict_types=1);

namespace App\Enums;

enum CareTaskStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Completed => 'Completed',
            self::Skipped => 'Skipped',
            self::Cancelled => 'Cancelled',
        };
    }
}
