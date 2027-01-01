<?php

declare(strict_types=1);

namespace App\Enums;

enum StockSourceType: string
{
    case PurchaseInvoice = 'purchase_invoice';
    case QtyAdjust = 'qty_adjust';
    case PurchaseReturn = 'purchase_return';
    case SalesInvoice = 'sales_invoice';
    case DoseAdministration = 'dose_administration';
    case ManualWaste = 'manual_waste';
}
