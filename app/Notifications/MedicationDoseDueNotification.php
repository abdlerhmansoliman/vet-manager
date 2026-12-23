<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class MedicationDoseDueNotification extends Notification
{
    public function __construct(
        public readonly string $scheduledDoseId,
        public readonly string $medicationOrderId,
        public readonly string $caseId,
        public readonly string $caseNumber,
        public readonly string $patientName,
        public readonly string $productName,
        public readonly string $doseAmount,
        public readonly string $baseUnit,
        public readonly string $scheduledAtIso,
        public readonly string $scheduledAtDisplay,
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
        $titleAr = 'تنبيه موعد جرعة دواء';
        $titleEn = 'Medication Dose Due Soon';

        $bodyAr = "موعد جرعة {$this->productName} ({$this->doseAmount} {$this->baseUnit}) للحالة {$this->caseNumber} ({$this->patientName}) الساعة {$this->scheduledAtDisplay}.";
        $bodyEn = "Scheduled dose of {$this->productName} ({$this->doseAmount} {$this->baseUnit}) for case {$this->caseNumber} ({$this->patientName}) is due at {$this->scheduledAtDisplay}.";

        return [
            'type' => 'medication_dose_due',
            'title' => $titleAr,
            'body' => $bodyAr,
            'entity_type' => 'case',
            'entity_id' => $this->caseId,
            'meta' => [
                'scheduled_dose_id' => $this->scheduledDoseId,
                'medication_order_id' => $this->medicationOrderId,
                'case_number' => $this->caseNumber,
                'patient_name' => $this->patientName,
                'product_name' => $this->productName,
                'dose_amount' => $this->doseAmount,
                'base_unit' => $this->baseUnit,
                'scheduled_at' => $this->scheduledAtIso,
                'translations' => [
                    'ar' => ['title' => $titleAr, 'body' => $bodyAr],
                    'en' => ['title' => $titleEn, 'body' => $bodyEn],
                ],
            ],
        ];
    }
}
