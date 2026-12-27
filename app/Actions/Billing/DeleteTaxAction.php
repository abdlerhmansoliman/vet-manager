<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Tax;

class DeleteTaxAction
{
    public function execute(Tax $tax): void
    {
        $tax->delete();
    }
}
