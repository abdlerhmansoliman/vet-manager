<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Discount;

class DeleteDiscountAction
{
    public function execute(Discount $discount): void
    {
        $discount->delete();
    }
}
