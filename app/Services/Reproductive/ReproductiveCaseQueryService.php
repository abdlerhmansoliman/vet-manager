<?php

declare(strict_types=1);

namespace App\Services\Reproductive;

use App\Enums\ReproductiveCaseStatus;
use App\Models\ReproductiveCase;
use Illuminate\Database\Eloquent\Builder;

class ReproductiveCaseQueryService
{
    /**
     * @var list<string>
     */
    private const ACTIVE_STATUSES = [
        ReproductiveCaseStatus::Monitoring->value,
        ReproductiveCaseStatus::Inseminated->value,
        ReproductiveCaseStatus::Pregnant->value,
        ReproductiveCaseStatus::Empty->value,
    ];

    /**
     * Build a filtered query for Reproductive Cases shared by API and Web Portal.
     *
     * @param  array<string, mixed>  $filters
     */
    public function filteredQuery(array $filters = []): Builder
    {
        $today = now()->toDateString();

        $query = ReproductiveCase::query()
            ->with(['patient.client', 'sirePatient', 'attendingVet'])
            ->withCount('visits')
            ->where('is_placeholder', false);

        if (! empty($filters['patient_id'])) {
            $query->where('patient_id', (string) $filters['patient_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['cycle_type'])) {
            $query->where('cycle_type', (string) $filters['cycle_type']);
        }

        if (! empty($filters['pregnancy_status'])) {
            $query->where('latest_pregnancy_status', (string) $filters['pregnancy_status']);
        }

        if (! empty($filters['due'])) {
            $due = (string) $filters['due'];
            if ($due === 'today') {
                $query->whereIn('status', self::ACTIVE_STATUSES)
                    ->whereDate('next_visit_date', $today);
            } elseif ($due === 'overdue') {
                $query->whereIn('status', self::ACTIVE_STATUSES)
                    ->whereNotNull('next_visit_date')
                    ->whereDate('next_visit_date', '<', $today);
            } elseif ($due === 'upcoming') {
                $query->whereIn('status', self::ACTIVE_STATUSES)
                    ->whereNotNull('next_visit_date')
                    ->whereDate('next_visit_date', '>=', $today);
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search): void {
                $q->where('case_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('sire_name', 'like', "%{$search}%")
                    ->orWhereHas('patient', function (Builder $pq) use ($search): void {
                        $pq->where('name_or_tag', 'like', "%{$search}%")
                            ->orWhereHas('client', function (Builder $cq) use ($search): void {
                                $cq->where('name', 'like', "%{$search}%");
                            });
                    });
            });
        }

        return $query->orderByRaw('CASE WHEN next_visit_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('next_visit_date')
            ->orderByDesc('created_at');
    }

    /**
     * Aggregate KPI counts for the Reproductive Module dashboard/index.
     *
     * @return array{due_today: int, overdue: int, active_monitoring: int, confirmed_pregnant: int}
     */
    public function kpis(): array
    {
        $today = now()->toDateString();

        return [
            'due_today' => ReproductiveCase::query()
                ->where('is_placeholder', false)
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->whereDate('next_visit_date', $today)
                ->count(),
            'overdue' => ReproductiveCase::query()
                ->where('is_placeholder', false)
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->whereNotNull('next_visit_date')
                ->whereDate('next_visit_date', '<', $today)
                ->count(),
            'active_monitoring' => ReproductiveCase::query()
                ->where('is_placeholder', false)
                ->whereIn('status', [
                    ReproductiveCaseStatus::Monitoring->value,
                    ReproductiveCaseStatus::Inseminated->value,
                ])
                ->count(),
            'confirmed_pregnant' => ReproductiveCase::query()
                ->where('is_placeholder', false)
                ->where('status', ReproductiveCaseStatus::Pregnant->value)
                ->count(),
        ];
    }
}
