<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceReturnStatus: string
{
    case None = 'none';
    case Partial = 'partial';
    case Full = 'full';
}
