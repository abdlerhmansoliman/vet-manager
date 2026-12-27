<?php

declare(strict_types=1);

namespace App\Enums;

enum BillingScope: string
{
    case Both = 'both';
    case Sales = 'sales';
    case Purchases = 'purchases';
}
