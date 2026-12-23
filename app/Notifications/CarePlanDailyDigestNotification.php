<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class CarePlanDailyDigestNotification extends Notification
{
    public function __construct(
        public readonly string $slotTime,
        public readonly int $pendingTasksCount,
        public readonly int $overdueTasksCount,
        public readonly int $casesCount,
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
        $titleAr = "ملخص خطة متابعة الحالات ({$this->slotTime})";
        $titleEn = "Clinical Care Plan Digest ({$this->slotTime})";

        $bodyAr = "لديك {$this->pendingTasksCount} مهمة متابعة مستحقة عبر {$this->casesCount} حالة"
            .($this->overdueTasksCount > 0 ? " (منها {$this->overdueTasksCount} متأخرة)." : '.');
        $bodyEn = "You have {$this->pendingTasksCount} care task(s) due across {$this->casesCount} case(s)"
            .($this->overdueTasksCount > 0 ? " ({$this->overdueTasksCount} overdue)." : '.');

        return [
            'type' => 'care_plan_daily_digest',
            'title' => $titleAr,
            'body' => $bodyAr,
            'entity_type' => 'clinical_plan',
            'entity_id' => $this->slotTime,
            'meta' => [
                'slot_time' => $this->slotTime,
                'pending_tasks_count' => $this->pendingTasksCount,
                'overdue_tasks_count' => $this->overdueTasksCount,
                'cases_count' => $this->casesCount,
                'translations' => [
                    'ar' => ['title' => $titleAr, 'body' => $bodyAr],
                    'en' => ['title' => $titleEn, 'body' => $bodyEn],
                ],
            ],
        ];
    }
}
