<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class CaseAssignedNotification extends Notification
{
    public function __construct(
        public readonly string $caseId,
        public readonly string $caseNumber,
        public readonly string $patientName,
        public readonly string $assignmentRole = 'primary',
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
        $titleAr = $this->assignmentRole === 'collaborator'
            ? 'إسناد مشاركة في حالة سريرية'
            : 'إسناد حالة سريرية جديدة';
        $titleEn = $this->assignmentRole === 'collaborator'
            ? 'Assigned as Collaborating Vet'
            : 'New Case Assigned';

        $bodyAr = "تم إسناد الحالة {$this->caseNumber} ({$this->patientName}) إليك.";
        $bodyEn = "Clinical case {$this->caseNumber} ({$this->patientName}) has been assigned to you.";

        return [
            'type' => 'case_assigned',
            'title' => $titleAr,
            'body' => $bodyAr,
            'entity_type' => 'case',
            'entity_id' => $this->caseId,
            'meta' => [
                'case_number' => $this->caseNumber,
                'patient_name' => $this->patientName,
                'role' => $this->assignmentRole,
                'translations' => [
                    'ar' => ['title' => $titleAr, 'body' => $bodyAr],
                    'en' => ['title' => $titleEn, 'body' => $bodyEn],
                ],
            ],
        ];
    }
}
