<?php

declare(strict_types=1);

namespace App\Enums;

enum QtyAdjustmentType: string
{
    case OpeningStock = 'opening_stock';
    case Increase = 'increase';
    case Decrease = 'decrease';
}
