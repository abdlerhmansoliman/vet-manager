<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class SyncMutationRejectedNotification extends Notification
{
    public function __construct(
        public readonly string $mutationId,
        public readonly string $targetEntityType,
        public readonly string $targetEntityId,
        public readonly string $reason,
        public readonly string $batchId = '',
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
        $titleAr = 'رفض مزامنة تعديل غير متصل';
        $titleEn = 'Offline Sync Mutation Rejected';

        $bodyAr = "تم رفض تعديل ({$this->targetEntityType}): {$this->reason}";
        $bodyEn = "Sync mutation for ({$this->targetEntityType}) was rejected: {$this->reason}";

        $entityId = $this->mutationId !== '' ? $this->mutationId : $this->targetEntityId;

        return [
            'type' => 'sync_mutation_rejected',
            'title' => $titleAr,
            'body' => $bodyAr,
            'entity_type' => 'sync_log',
            'entity_id' => $entityId,
            'meta' => [
                'batch_id' => $this->batchId,
                'mutation_id' => $this->mutationId,
                'target_entity_type' => $this->targetEntityType,
                'target_entity_id' => $this->targetEntityId,
                'reason' => $this->reason,
                'translations' => [
                    'ar' => ['title' => $titleAr, 'body' => $bodyAr],
                    'en' => ['title' => $titleEn, 'body' => $bodyEn],
                ],
            ],
        ];
    }
}
