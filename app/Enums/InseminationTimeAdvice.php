<?php

declare(strict_types=1);

namespace App\Enums;

enum InseminationTimeAdvice: string
{
    case AsSoonAsPossible = 'as_soon_as_possible';
    case Tonight = 'tonight';
    case TomorrowMorning = 'tomorrow_morning';
    case TomorrowEvening = 'tomorrow_evening';
    case DayAfterTomorrowMorning = 'day_after_tomorrow_morning';
    case DayAfterTomorrowEvening = 'day_after_tomorrow_evening';
    case ThreeDaysLater = '3_days_later';
    case FourDaysLater = '4_days_later';

    public function label(): string
    {
        return match ($this) {
            self::AsSoonAsPossible => 'As soon as possible',
            self::Tonight => 'Tonight',
            self::TomorrowMorning => 'Tomorrow morning',
            self::TomorrowEvening => 'Tomorrow evening',
            self::DayAfterTomorrowMorning => 'The day after tomorrow (morning)',
            self::DayAfterTomorrowEvening => 'The day after tomorrow (evening)',
            self::ThreeDaysLater => '3 days later',
            self::FourDaysLater => '4 days later',
        };
    }
}
