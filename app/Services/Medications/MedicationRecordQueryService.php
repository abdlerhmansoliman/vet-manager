<?php

declare(strict_types=1);

namespace App\Services\Medications;

use App\Enums\MedicationOrderStatus;
use App\Enums\ScheduledDoseStatus;
use App\Models\InventoryProduct;
use App\Models\MedicationOrder;
use App\Models\Patient;
use App\Models\ScheduledDose;
use App\Models\User;
use App\Settings\ClinicSettings;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class MedicationRecordQueryService
{
    /**
     * Query clinic-wide medication orders with scope, filters, server-side sorting, and KPI stats.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     paginator: LengthAwarePaginator,
     *     stats: array{active_courses: int, overdue_doses: int, due_today_doses: int, completed_courses: int},
     *     filters: array{search: string, status: string, scope: string, due_filter: string, prescriber_id: string, sort_by: string, sort_dir: string}
     * }
     */
    public function query(User $user, array $filters = [], int $perPage = 20): array
    {
        $defaultScope = $user->hasPermission('cases.update_any') ? 'all' : 'mine';
        $scope = ($filters['scope'] ?? $defaultScope) === 'mine' ? 'mine' : 'all';

        $rawStatus = (string) ($filters['status'] ?? MedicationOrderStatus::Active->value);
        $statusEnum = $rawStatus === 'all'
            ? null
            : (MedicationOrderStatus::tryFrom($rawStatus) ?? MedicationOrderStatus::Active);
        $status = $statusEnum?->value ?? 'all';

        $allowedDueFilters = ['all', 'overdue', 'due_today'];
        $rawDueFilter = (string) ($filters['due_filter'] ?? 'all');
        $dueFilter = in_array($rawDueFilter, $allowedDueFilters, true) ? $rawDueFilter : 'all';

        $prescriberId = trim((string) ($filters['prescriber_id'] ?? 'all'));
        if ($prescriberId === '') {
            $prescriberId = 'all';
        }

        $search = trim((string) ($filters['search'] ?? ''));

        $allowedSorts = [
            'started_at',
            'duration_days',
            'frequency',
            'status',
            'created_at',
            'patient_name',
            'product_name',
            'prescribed_by_name',
            'ends_at',
        ];
        $rawSortBy = (string) ($filters['sort_by'] ?? 'started_at');
        $sortBy = in_array($rawSortBy, $allowedSorts, true) ? $rawSortBy : 'started_at';
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        $timezone = $this->resolveTimezone();
        $todayStartUtc = now()->setTimezone($timezone)->startOfDay()->utc();
        $todayEndUtc = now()->setTimezone($timezone)->endOfDay()->utc();

        $baseQuery = MedicationOrder::query()
            ->whereHas('clinicalCase', fn ($q) => $q->whereNull('deleted_at'));

        $this->applyScope($baseQuery, $user, $scope);

        $stats = $this->computeStats(clone $baseQuery, $todayStartUtc, $todayEndUtc);

        $query = (clone $baseQuery)->with([
            'clinicalCase:id,case_number,status,primary_veterinarian_id',
            'patient:id,name_or_tag,species',
            'product:id,name,base_unit',
            'prescribedBy:id,name',
            'discontinuedBy:id,name',
            'scheduledDoses',
        ]);

        if ($statusEnum !== null) {
            $query->where('status', $statusEnum);
        }

        if ($dueFilter === 'overdue') {
            $query->whereHas('scheduledDoses', function ($dq): void {
                $dq->where('status', ScheduledDoseStatus::Pending)
                    ->where('scheduled_at', '<', now());
            });
        } elseif ($dueFilter === 'due_today') {
            $query->whereHas('scheduledDoses', function ($dq) use ($todayStartUtc, $todayEndUtc): void {
                $dq->where('status', ScheduledDoseStatus::Pending)
                    ->whereBetween('scheduled_at', [$todayStartUtc, $todayEndUtc]);
            });
        }

        if ($prescriberId !== 'all') {
            $query->where('prescribed_by_user_id', $prescriberId);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->whereHas('clinicalCase', fn ($cq) => $cq->where('case_number', 'like', $like))
                    ->orWhereHas('patient', fn ($pq) => $pq->where('name_or_tag', 'like', $like))
                    ->orWhereHas('product', fn ($prq) => $prq->where('name', 'like', $like))
                    ->orWhereHas('prescribedBy', fn ($uq) => $uq->where('name', 'like', $like));
            });
        }

        $this->applySort($query, $sortBy, $sortDir);

        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'paginator' => $paginator,
            'stats' => $stats,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'scope' => $scope,
                'due_filter' => $dueFilter,
                'prescriber_id' => $prescriberId,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
        ];
    }

    /**
     * @param  Builder<MedicationOrder>  $query
     */
    private function applyScope(Builder $query, User $user, string $scope): void
    {
        if ($scope !== 'mine') {
            return;
        }

        $query->where(function (Builder $sub) use ($user): void {
            $sub->where('prescribed_by_user_id', $user->id)
                ->orWhereHas('clinicalCase', function ($cq) use ($user): void {
                    $cq->where('primary_veterinarian_id', $user->id)
                        ->orWhereHas('assignedVeterinarians', fn ($vq) => $vq->where('users.id', $user->id));
                });
        });
    }

    /**
     * @param  Builder<MedicationOrder>  $query
     */
    private function applySort(Builder $query, string $sortBy, string $sortDir): void
    {
        match ($sortBy) {
            'patient_name' => $query->orderBy(
                Patient::select('name_or_tag')
                    ->whereColumn('patients.id', 'medication_orders.patient_id')
                    ->limit(1),
                $sortDir
            ),
            'product_name' => $query->orderBy(
                InventoryProduct::select('name')
                    ->whereColumn('inventory_products.id', 'medication_orders.product_id')
                    ->limit(1),
                $sortDir
            ),
            'prescribed_by_name' => $query->orderBy(
                User::select('name')
                    ->whereColumn('users.id', 'medication_orders.prescribed_by_user_id')
                    ->limit(1),
                $sortDir
            ),
            'ends_at' => $query->orderBy(
                ScheduledDose::selectRaw('MAX(scheduled_at)')
                    ->whereColumn('scheduled_doses.medication_order_id', 'medication_orders.id'),
                $sortDir
            ),
            default => $query->orderBy($sortBy, $sortDir),
        };
    }

    /**
     * @param  Builder<MedicationOrder>  $baseQuery
     * @return array{active_courses: int, overdue_doses: int, due_today_doses: int, completed_courses: int}
     */
    private function computeStats(Builder $baseQuery, Carbon $todayStartUtc, Carbon $todayEndUtc): array
    {
        $activeOrderIdsSub = (clone $baseQuery)
            ->where('status', MedicationOrderStatus::Active)
            ->select('id');

        $activeCourses = (clone $baseQuery)
            ->where('status', MedicationOrderStatus::Active)
            ->count();

        $completedCourses = (clone $baseQuery)
            ->where('status', MedicationOrderStatus::Completed)
            ->count();

        $overdueDoses = ScheduledDose::query()
            ->whereIn('medication_order_id', clone $activeOrderIdsSub)
            ->where('status', ScheduledDoseStatus::Pending)
            ->where('scheduled_at', '<', now())
            ->count();

        $dueTodayDoses = ScheduledDose::query()
            ->whereIn('medication_order_id', clone $activeOrderIdsSub)
            ->where('status', ScheduledDoseStatus::Pending)
            ->whereBetween('scheduled_at', [$todayStartUtc, $todayEndUtc])
            ->count();

        return [
            'active_courses' => $activeCourses,
            'overdue_doses' => $overdueDoses,
            'due_today_doses' => $dueTodayDoses,
            'completed_courses' => $completedCourses,
        ];
    }

    private function resolveTimezone(): string
    {
        try {
            $tz = app(ClinicSettings::class)->timezone;
            Carbon::now($tz);

            return $tz;
        } catch (Throwable) {
            return 'UTC';
        }
    }
}
