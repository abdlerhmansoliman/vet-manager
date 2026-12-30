<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\SalesInvoiceStatus;
use App\Models\SalesInvoice;
use Illuminate\Validation\ValidationException;

class DeleteSalesInvoiceAction
{
    public function execute(SalesInvoice $invoice): void
    {
        if ($invoice->status !== SalesInvoiceStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => [__('Posted sales invoices cannot be deleted.')],
            ]);
        }

        $invoice->delete();
    }
}
