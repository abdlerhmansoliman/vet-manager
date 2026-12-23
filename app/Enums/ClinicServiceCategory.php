<?php

declare(strict_types=1);

namespace App\Enums;

enum ClinicServiceCategory: string
{
    case WoundCare = 'wound_care';
    case ClinicalCheck = 'clinical_check';
    case FollowUp = 'follow_up';
    case Surgery = 'surgery';
    case SutureRemoval = 'suture_removal';
    case LabSample = 'lab_sample';
    case Imaging = 'imaging';
    case Vaccination = 'vaccination';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::WoundCare => 'Wound Care / Dressing',
            self::ClinicalCheck => 'Clinical Check',
            self::FollowUp => 'Follow-up Exam',
            self::Surgery => 'Surgery / Suturing',
            self::SutureRemoval => 'Suture Removal',
            self::LabSample => 'Lab Sample',
            self::Imaging => 'Ultrasound / Imaging',
            self::Vaccination => 'Vaccination',
            self::Other => 'Other',
        };
    }
}
