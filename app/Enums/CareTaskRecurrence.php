<?php

declare(strict_types=1);

namespace App\Enums;

enum CareTaskRecurrence: string
{
    case Once = 'once';
    case Daily = 'daily';
    case Every2Days = 'every_2_days';
    case Every3Days = 'every_3_days';
    case Weekly = 'weekly';

    public function intervalDays(): int
    {
        return match ($this) {
            self::Once => 0,
            self::Daily => 1,
            self::Every2Days => 2,
            self::Every3Days => 3,
            self::Weekly => 7,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Once => 'One-time',
            self::Daily => 'Daily',
            self::Every2Days => 'Every 2 Days',
            self::Every3Days => 'Every 3 Days',
            self::Weekly => 'Weekly',
        };
    }
}
