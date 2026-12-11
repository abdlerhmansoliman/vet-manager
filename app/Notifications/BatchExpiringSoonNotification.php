<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class BatchExpiringSoonNotification extends Notification
{
    public function __construct(
        public readonly string $batchId,
        public readonly string $productId,
        public readonly string $productName,
        public readonly string $batchNumber,
        public readonly string $expirationDate,
        public readonly int $daysRemaining,
        public readonly string $currentBaseBalance,
        public readonly string $baseUnit,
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
        $titleAr = 'تنبيه قرب انتهاء صلاحية تشغيلة';
        $titleEn = 'Batch Expiring Soon';

        $bodyAr = "التشغيلة {$this->batchNumber} للمنتج {$this->productName} تنتهي خلال {$this->daysRemaining} يوم ({$this->expirationDate})، الرصيد المتبقي {$this->currentBaseBalance} {$this->baseUnit}.";
        $bodyEn = "Batch {$this->batchNumber} of {$this->productName} expires in {$this->daysRemaining} days ({$this->expirationDate}), remaining {$this->currentBaseBalance} {$this->baseUnit}.";

        return [
            'type' => 'batch_expiring_soon',
            'title' => $titleAr,
            'body' => $bodyAr,
            'entity_type' => 'inventory_batch',
            'entity_id' => $this->batchId,
            'meta' => [
                'product_id' => $this->productId,
                'product_name' => $this->productName,
                'batch_number' => $this->batchNumber,
                'expiration_date' => $this->expirationDate,
                'days_remaining' => $this->daysRemaining,
                'current_base_balance' => $this->currentBaseBalance,
                'base_unit' => $this->baseUnit,
                'translations' => [
                    'ar' => ['title' => $titleAr, 'body' => $bodyAr],
                    'en' => ['title' => $titleEn, 'body' => $bodyEn],
                ],
            ],
        ];
    }
}
