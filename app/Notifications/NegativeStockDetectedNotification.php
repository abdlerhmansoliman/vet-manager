<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class NegativeStockDetectedNotification extends Notification
{
    public function __construct(
        public readonly string $productId,
        public readonly string $productName,
        public readonly string $remainingStock,
        public readonly string $reconciliationDeficit,
        public readonly string $baseUnit,
        public readonly ?string $sku = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $titleAr = 'تنبيه عجز مخزون (رصيد سالب)';
        $titleEn = 'Negative Stock Deficit Alert';

        $bodyAr = "تم تسجيل عجز مخزون لـ {$this->productName}: الرصيد الحالي {$this->remainingStock} {$this->baseUnit} (عجز تسوية: {$this->reconciliationDeficit} {$this->baseUnit}).";
        $bodyEn = "Negative stock recorded for {$this->productName}: balance is {$this->remainingStock} {$this->baseUnit} (reconciliation deficit: {$this->reconciliationDeficit} {$this->baseUnit}).";

        return [
            'type' => 'negative_stock',
            'title' => $titleAr,
            'body' => $bodyAr,
            'entity_type' => 'inventory_product',
            'entity_id' => $this->productId,
            'meta' => [
                'product_name' => $this->productName,
                'sku' => $this->sku,
                'remaining_stock' => $this->remainingStock,
                'reconciliation_deficit' => $this->reconciliationDeficit,
                'base_unit' => $this->baseUnit,
                'translations' => [
                    'ar' => ['title' => $titleAr, 'body' => $bodyAr],
                    'en' => ['title' => $titleEn, 'body' => $bodyEn],
                ],
            ],
        ];
    }
}
