<?php

declare(strict_types=1);

namespace App\Enums;

enum MedicationFrequency: string
{
    case Once = 'once';
    case Every6Hours = 'q6h';
    case Every8Hours = 'q8h';
    case Every12Hours = 'q12h';
    case OnceDaily = 'q24h';
    case Every48Hours = 'q48h';

    public function intervalHours(): int
    {
        return match ($this) {
            self::Once => 0,
            self::Every6Hours => 6,
            self::Every8Hours => 8,
            self::Every12Hours => 12,
            self::OnceDaily => 24,
            self::Every48Hours => 48,
        };
    }

    public function calculateTotalDoses(int $durationDays): int
    {
        $days = max(1, $durationDays);

        return match ($this) {
            self::Once => 1,
            self::Every6Hours => $days * 4,
            self::Every8Hours => $days * 3,
            self::Every12Hours => $days * 2,
            self::OnceDaily => $days,
            self::Every48Hours => (int) ceil($days / 2),
        };
    }
}
