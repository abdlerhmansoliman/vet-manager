<?php

declare(strict_types=1);

namespace App\Enums;

enum ScheduledDoseStatus: string
{
    case Pending = 'pending';
    case Administered = 'administered';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';
}
