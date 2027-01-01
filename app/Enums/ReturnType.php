<?php

declare(strict_types=1);

namespace App\Enums;

enum ReturnType: string
{
    case Purchase = 'purchase';
    case Sales = 'sales';
}
