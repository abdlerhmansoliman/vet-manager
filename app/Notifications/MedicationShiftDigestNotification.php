<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class MedicationShiftDigestNotification extends Notification
{
    public function __construct(
        public readonly string $slotTime,
        public readonly int $pendingDosesCount,
        public readonly int $overdueDosesCount,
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
        $titleAr = "ملخص أدوية الشيفت ({$this->slotTime})";
        $titleEn = "Medication Shift Digest ({$this->slotTime})";

        $bodyAr = "لديك {$this->pendingDosesCount} جرعة مستحقة عبر {$this->casesCount} حالة"
            .($this->overdueDosesCount > 0 ? " (منها {$this->overdueDosesCount} متأخرة)." : '.');
        $bodyEn = "You have {$this->pendingDosesCount} pending dose(s) across {$this->casesCount} case(s)"
            .($this->overdueDosesCount > 0 ? " ({$this->overdueDosesCount} overdue)." : '.');

        return [
            'type' => 'medication_shift_digest',
            'title' => $titleAr,
            'body' => $bodyAr,
            'entity_type' => 'medication_schedule',
            'entity_id' => $this->slotTime,
            'meta' => [
                'slot_time' => $this->slotTime,
                'pending_doses_count' => $this->pendingDosesCount,
                'overdue_doses_count' => $this->overdueDosesCount,
                'cases_count' => $this->casesCount,
                'translations' => [
                    'ar' => ['title' => $titleAr, 'body' => $bodyAr],
                    'en' => ['title' => $titleEn, 'body' => $bodyEn],
                ],
            ],
        ];
    }
}
