<?php

declare(strict_types=1);

namespace App\Enums;

enum BreedingMethod: string
{
    case Natural = 'natural';
    case FreshAi = 'fresh_ai';
    case CooledAi = 'cooled_ai';
    case FrozenAi = 'frozen_ai';
    case EmbryoTransfer = 'embryo_transfer';

    public function label(): string
    {
        return match ($this) {
            self::Natural => 'Natural',
            self::FreshAi => 'Fresh AI',
            self::CooledAi => 'Cooled AI',
            self::FrozenAi => 'Frozen AI',
            self::EmbryoTransfer => 'Embryo Transfer',
        };
    }
}
