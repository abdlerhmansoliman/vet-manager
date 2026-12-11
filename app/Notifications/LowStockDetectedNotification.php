<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class LowStockDetectedNotification extends Notification
{
    public function __construct(
        public readonly string $productId,
        public readonly string $productName,
        public readonly string $remainingStock,
        public readonly string $threshold,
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
        $titleAr = 'تنبيه انخفاض المخزون';
        $titleEn = 'Low Stock Alert';

        $bodyAr = "رصيد {$this->productName} وصل إلى {$this->remainingStock} {$this->baseUnit} (حد التنبيه: {$this->threshold} {$this->baseUnit}).";
        $bodyEn = "{$this->productName} stock dropped to {$this->remainingStock} {$this->baseUnit} (threshold: {$this->threshold} {$this->baseUnit}).";

        return [
            'type' => 'low_stock',
            'title' => $titleAr,
            'body' => $bodyAr,
            'entity_type' => 'inventory_product',
            'entity_id' => $this->productId,
            'meta' => [
                'product_name' => $this->productName,
                'sku' => $this->sku,
                'remaining_stock' => $this->remainingStock,
                'threshold' => $this->threshold,
                'base_unit' => $this->baseUnit,
                'translations' => [
                    'ar' => ['title' => $titleAr, 'body' => $bodyAr],
                    'en' => ['title' => $titleEn, 'body' => $bodyEn],
                ],
            ],
        ];
    }
}
