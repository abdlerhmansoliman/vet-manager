<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Models\InvoiceReturn;
use Illuminate\Validation\ValidationException;

class DeletePurchaseReturnAction
{
    public function execute(InvoiceReturn $invoiceReturn): void
    {
        if ($invoiceReturn->return_type !== ReturnType::Purchase) {
            throw ValidationException::withMessages([
                'return_type' => [__('Only purchase returns can be deleted by this action.')],
            ]);
        }

        if ($invoiceReturn->status !== ReturnStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => [__('Posted purchase returns cannot be deleted.')],
            ]);
        }

        $invoiceReturn->delete();
    }
}
