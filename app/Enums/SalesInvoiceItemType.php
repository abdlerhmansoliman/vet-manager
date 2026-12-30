<?php

declare(strict_types=1);

namespace App\Enums;

enum SalesInvoiceItemType: string
{
    case AdministeredDose = 'administered_dose';
    case PharmacyProduct = 'pharmacy_product';
    case Service = 'service';
}
