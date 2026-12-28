<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\PurchaseInvoiceStatus;
use App\Models\PurchaseInvoice;
use Illuminate\Validation\ValidationException;

class DeletePurchaseInvoiceAction
{
    public function execute(PurchaseInvoice $invoice): void
    {
        if ($invoice->status !== PurchaseInvoiceStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => [__('Only draft purchase invoices can be deleted.')],
            ]);
        }

        $invoice->delete();
    }
}
