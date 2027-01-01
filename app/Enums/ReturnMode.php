<?php

declare(strict_types=1);

namespace App\Enums;

enum ReturnMode: string
{
    case InvoiceLinked = 'invoice_linked';
    case Standalone = 'standalone';
}
