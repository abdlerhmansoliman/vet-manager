<?php

declare(strict_types=1);

namespace App\Enums;

enum MedicationOrderStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Discontinued = 'discontinued';
}
