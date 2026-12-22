<?php

declare(strict_types=1);

namespace App\Services\Reproductive;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class GestationCalculator
{
    /**
     * Average gestation length in days keyed by normalized species code/name.
     *
     * @var array<string, int>
     */
    private const GESTATION_DAYS = [
        'equine' => 340,
        'horse' => 340,
        'camel' => 385,
        'bovine' => 283,
        'cattle' => 283,
        'cow' => 283,
        'ovine' => 150,
        'sheep' => 150,
        'caprine' => 150,
        'goat' => 150,
        'canine' => 63,
        'dog' => 63,
        'feline' => 63,
        'cat' => 63,
    ];

    public function gestationDaysForSpecies(?string $species): ?int
    {
        if ($species === null || trim($species) === '') {
            return null;
        }

        $normalized = strtolower(trim($species));

        return self::GESTATION_DAYS[$normalized] ?? null;
    }

    public function expectedDeliveryDate(?CarbonInterface $inseminationDate, ?string $species): ?Carbon
    {
        if ($inseminationDate === null) {
            return null;
        }

        $days = $this->gestationDaysForSpecies($species);
        if ($days === null) {
            return null;
        }

        return Carbon::instance($inseminationDate)->startOfDay()->addDays($days);
    }
}
