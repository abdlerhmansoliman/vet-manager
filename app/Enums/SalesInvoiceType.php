<?php

declare(strict_types=1);

namespace App\Enums;

enum SalesInvoiceType: string
{
    case Clinical = 'clinical';
    case Pharmacy = 'pharmacy';
}
