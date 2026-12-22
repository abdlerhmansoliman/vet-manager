<?php

declare(strict_types=1);

namespace App\Enums;

enum ReproductiveCycleType: string
{
    case BreedingTracking = 'breeding_tracking';
    case PregnancyCheck = 'pregnancy_check';
    case PostpartumInfertility = 'postpartum_infertility';
    case EmbryoTransfer = 'embryo_transfer';

    public function label(): string
    {
        return match ($this) {
            self::BreedingTracking => 'Breeding & Follicle Tracking',
            self::PregnancyCheck => 'Pregnancy Check',
            self::PostpartumInfertility => 'Postpartum / Infertility',
            self::EmbryoTransfer => 'Embryo Transfer',
        };
    }
}
