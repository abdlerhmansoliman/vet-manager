<?php

declare(strict_types=1);

namespace App\Services\CarePlan;

use App\Enums\CareTaskStatus;
use App\Enums\CaseStatus;
use App\Enums\MedicationOrderStatus;
use App\Enums\ReproductiveCaseStatus;
use App\Enums\ScheduledDoseStatus;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\ReproductiveCase;
use App\Models\ScheduledDose;
use App\Models\User;
use App\Models\Visit;
use App\Settings\ClinicSettings;
use App\Transformers\ClinicalCareTaskTransformer;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ClinicalPlanQueryService
{
    /**
     * Build the aggregated Daily & Weekly Clinical Plan payload for a given date, scope, and optional category.
     *
     * @return array<string, mixed>
     */
    public function buildPlan(
        User $user,
        ?string $dateStr = null,
        string $scope = 'mine',
        ?string $category = null,
    ): array {
        $timezone = $this->resolveTimezone();
        $today = now()->setTimezone($timezone)->toDateString();
        $selectedDate = $dateStr !== null && $dateStr !== ''
            ? Carbon::parse($dateStr, $timezone)->startOfDay()
            : now()->setTimezone($timezone)->startOfDay();
        $selectedDateStr = $selectedDate->toDateString();

        $weekStart = $selectedDate->copy()->startOfWeek(Carbon::SATURDAY);
        $weekEnd = $weekStart->copy()->addDays(6);

        $normalizedScope = $scope === 'all' ? 'all' : 'mine';
        $normalizedCategory = $category !== null && $category !== '' && $category !== 'all' ? $category : null;

        // 1. Weekly tasks, visits, and reproductive follow-ups for the 7-day strip
        $weekTasks = ClinicalCareTask::query()
            ->whereBetween('due_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->whereHas('clinicalCase', fn ($q) => $q->whereNull('deleted_at'))
            ->when($normalizedCategory !== null, fn ($q) => $q->where('category', $normalizedCategory))
            ->when($normalizedScope === 'mine', function ($q) use ($user): void {
                $q->where(function ($sub) use ($user): void {
                    $sub->where('assigned_to_user_id', $user->id)
                        ->orWhereHas('clinicalCase', fn ($cq) => $cq
                            ->where('primary_veterinarian_id', $user->id)
                            ->orWhereHas('assignedVeterinarians', fn ($vq) => $vq->where('users.id', $user->id)));
                });
            })
            ->get(['id', 'case_id', 'due_date', 'status']);

        $weekVisits = Visit::query()
            ->where('is_signed', false)
            ->whereBetween('visit_date', [$weekStart->copy()->startOfDay()->utc(), $weekEnd->copy()->endOfDay()->utc()])
            ->whereHas('case', fn ($q) => $q->whereNull('deleted_at'))
            ->when($normalizedScope === 'mine', function ($q) use ($user): void {
                $q->whereHas('case', fn ($cq) => $cq
                    ->where('primary_veterinarian_id', $user->id)
                    ->orWhereHas('assignedVeterinarians', fn ($vq) => $vq->where('users.id', $user->id)));
            })
            ->get(['id', 'case_id', 'visit_date']);

        $weekRepro = ReproductiveCase::query()
            ->where('status', '!=', ReproductiveCaseStatus::Closed->value)
            ->whereBetween('next_visit_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->when($normalizedScope === 'mine', fn ($q) => $q->where('attending_vet_id', $user->id))
            ->get(['id', 'next_visit_date']);

        $weekDays = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $weekStart->copy()->addDays($i);
            $dayStr = $day->toDateString();

            $dayTasks = $weekTasks->filter(fn (ClinicalCareTask $t): bool => $t->due_date?->toDateString() === $dayStr);
            $dayVisits = $weekVisits->filter(fn (Visit $v): bool => $v->visit_date?->copy()->setTimezone($timezone)->toDateString() === $dayStr);
            $dayRepro = $weekRepro->filter(fn (ReproductiveCase $r): bool => $r->next_visit_date?->toDateString() === $dayStr);

            $uniqueCaseIds = $dayTasks->pluck('case_id')
                ->merge($dayVisits->pluck('case_id'))
                ->unique()
                ->filter();

            $hasOverdue = $dayStr < $today && $dayTasks->contains(fn (ClinicalCareTask $t): bool => $t->status === CareTaskStatus::Pending);

            $weekDays[] = [
                'date' => $dayStr,
                'cases_count' => $uniqueCaseIds->count() + $dayRepro->count(),
                'tasks_count' => $dayTasks->count(),
                'visits_count' => $dayVisits->count(),
                'reproductive_count' => $dayRepro->count(),
                'has_overdue' => $hasOverdue,
                'is_today' => $dayStr === $today,
                'is_selected' => $dayStr === $selectedDateStr,
            ];
        }

        // 2. Selected date care tasks (full details)
        $dayTasks = ClinicalCareTask::query()
            ->with([
                'clinicalCase.patient.client',
                'clinicalCase.primaryVeterinarian:id,name',
                'service',
                'assignedTo:id,name',
                'completedBy:id,name',
                'skippedBy:id,name',
                'linkedVisit:id,title,is_signed',
            ])
            ->whereDate('due_date', $selectedDateStr)
            ->whereHas('clinicalCase', fn ($q) => $q->whereNull('deleted_at'))
            ->when($normalizedCategory !== null, fn ($q) => $q->where('category', $normalizedCategory))
            ->when($normalizedScope === 'mine', function ($q) use ($user): void {
                $q->where(function ($sub) use ($user): void {
                    $sub->where('assigned_to_user_id', $user->id)
                        ->orWhereHas('clinicalCase', fn ($cq) => $cq
                            ->where('primary_veterinarian_id', $user->id)
                            ->orWhereHas('assignedVeterinarians', fn ($vq) => $vq->where('users.id', $user->id)));
                });
            })
            ->orderByRaw('due_time IS NULL ASC, due_time ASC')
            ->orderBy('created_at')
            ->get();

        $utcDayStart = $selectedDate->copy()->startOfDay()->utc();
        $utcDayEnd = $selectedDate->copy()->endOfDay()->utc();

        // 3. Selected date open scheduled visits
        $dayVisits = Visit::query()
            ->with([
                'case.patient.client',
                'case.primaryVeterinarian:id,name',
            ])
            ->where('is_signed', false)
            ->whereBetween('visit_date', [$utcDayStart, $utcDayEnd])
            ->whereHas('case', fn ($q) => $q->whereNull('deleted_at'))
            ->when($normalizedScope === 'mine', function ($q) use ($user): void {
                $q->whereHas('case', fn ($cq) => $cq
                    ->where('primary_veterinarian_id', $user->id)
                    ->orWhereHas('assignedVeterinarians', fn ($vq) => $vq->where('users.id', $user->id)));
            })
            ->orderBy('visit_date')
            ->get();

        // 4. Medication dose counts per case on selected date (optional lightweight badge)
        $medCountsByCase = [];
        if (Schema::connection('tenant')->hasTable('scheduled_doses')) {
            $medCountsByCase = ScheduledDose::query()
                ->selectRaw('case_id, COUNT(*) as cnt')
                ->where('status', ScheduledDoseStatus::Pending->value)
                ->whereBetween('scheduled_at', [$utcDayStart, $utcDayEnd])
                ->whereHas('medicationOrder', fn ($q) => $q->where('status', MedicationOrderStatus::Active->value))
                ->groupBy('case_id')
                ->pluck('cnt', 'case_id')
                ->map(fn ($cnt): int => (int) $cnt)
                ->all();
        }

        // 5. Group tasks + visits by case_id
        $groupedCases = $this->groupByCase($dayTasks, $dayVisits, $medCountsByCase, $today);

        // 6. Selected date reproductive follow-ups
        $reproductiveFollowups = ReproductiveCase::query()
            ->with(['patient:id,name_or_tag,species', 'attendingVet:id,name'])
            ->where('status', '!=', ReproductiveCaseStatus::Closed->value)
            ->whereDate('next_visit_date', $selectedDateStr)
            ->when($normalizedScope === 'mine', fn ($q) => $q->where('attending_vet_id', $user->id))
            ->orderBy('case_number')
            ->get()
            ->map(fn (ReproductiveCase $r): array => [
                'id' => (string) $r->id,
                'case_number' => $r->case_number,
                'title' => $r->title,
                'cycle_type' => is_object($r->cycle_type) ? $r->cycle_type->value : (string) $r->cycle_type,
                'patient_id' => (string) $r->patient_id,
                'patient_name' => $r->patient?->name_or_tag,
                'patient_species' => $r->patient?->species,
                'attending_vet_name' => $r->attendingVet?->name,
                'next_visit_date' => $r->next_visit_date?->toDateString(),
            ])
            ->values()
            ->all();

        // 7. Overdue pending tasks (due_date < today on active cases)
        $overdueTasks = ClinicalCareTask::query()
            ->with([
                'clinicalCase.patient',
                'service',
                'assignedTo:id,name',
            ])
            ->where('status', CareTaskStatus::Pending->value)
            ->where('due_date', '<', $today)
            ->whereHas('clinicalCase', fn ($q) => $q
                ->whereNull('deleted_at')
                ->whereIn('status', CaseStatus::activeValues()))
            ->when($normalizedCategory !== null, fn ($q) => $q->where('category', $normalizedCategory))
            ->when($normalizedScope === 'mine', function ($q) use ($user): void {
                $q->where(function ($sub) use ($user): void {
                    $sub->where('assigned_to_user_id', $user->id)
                        ->orWhereHas('clinicalCase', fn ($cq) => $cq
                            ->where('primary_veterinarian_id', $user->id)
                            ->orWhereHas('assignedVeterinarians', fn ($vq) => $vq->where('users.id', $user->id)));
                });
            })
            ->orderBy('due_date')
            ->orderBy('due_time')
            ->get();

        return [
            'selected_date' => $selectedDateStr,
            'today' => $today,
            'scope' => $normalizedScope,
            'category' => $normalizedCategory ?? 'all',
            'week_days' => $weekDays,
            'grouped_cases' => $groupedCases,
            'reproductive_followups' => $reproductiveFollowups,
            'overdue_tasks' => ClinicalCareTaskTransformer::items($overdueTasks, $today),
        ];
    }

    /**
     * @param  Collection<int, ClinicalCareTask>  $dayTasks
     * @param  Collection<int, Visit>  $dayVisits
     * @param  array<string, int>  $medCountsByCase
     * @return list<array<string, mixed>>
     */
    private function groupByCase(
        Collection $dayTasks,
        Collection $dayVisits,
        array $medCountsByCase,
        string $today,
    ): array {
        /** @var array<string, array<string, mixed>> $groups */
        $groups = [];

        foreach ($dayTasks as $task) {
            $case = $task->clinicalCase;
            if (! $case instanceof ClinicalCase) {
                continue;
            }
            $cid = (string) $case->id;
            if (! isset($groups[$cid])) {
                $groups[$cid] = $this->initCaseGroup($case, $medCountsByCase[$cid] ?? 0);
            }
            $groups[$cid]['care_tasks'][] = ClinicalCareTaskTransformer::item($task, $today);
        }

        foreach ($dayVisits as $visit) {
            $case = $visit->case;
            if (! $case instanceof ClinicalCase) {
                continue;
            }
            $cid = (string) $case->id;
            if (! isset($groups[$cid])) {
                $groups[$cid] = $this->initCaseGroup($case, $medCountsByCase[$cid] ?? 0);
            }
            $groups[$cid]['scheduled_visits'][] = [
                'id' => (string) $visit->id,
                'title' => $visit->title,
                'visit_type' => $visit->visit_type,
                'status' => $visit->status,
                'visit_date' => $visit->visit_date?->toIso8601String(),
                'reason_for_visit' => $visit->reason_for_visit,
            ];
        }

        $priorityWeight = [
            'emergency_critical' => 0,
            'urgent' => 1,
            'routine' => 2,
        ];

        $result = array_values($groups);
        usort($result, function (array $a, array $b) use ($priorityWeight): int {
            $wa = $priorityWeight[$a['priority']] ?? 9;
            $wb = $priorityWeight[$b['priority']] ?? 9;
            if ($wa !== $wb) {
                return $wa <=> $wb;
            }

            return strcmp((string) $a['case_number'], (string) $b['case_number']);
        });

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function initCaseGroup(ClinicalCase $case, int $pendingMedDosesCount): array
    {
        return [
            'case_id' => (string) $case->id,
            'case_number' => $case->case_number,
            'case_type' => is_object($case->case_type) ? $case->case_type->value : (string) $case->case_type,
            'status' => is_object($case->status) ? $case->status->value : (string) $case->status,
            'priority' => is_object($case->priority) ? $case->priority->value : (string) $case->priority,
            'chief_complaint' => $case->chief_complaint,
            'patient_id' => (string) $case->patient_id,
            'patient_name' => $case->patient?->name_or_tag,
            'patient_species' => $case->patient?->species,
            'client_name' => $case->patient?->client?->name,
            'primary_vet_id' => $case->primary_veterinarian_id ? (string) $case->primary_veterinarian_id : null,
            'primary_vet_name' => $case->primaryVeterinarian?->name,
            'pending_medication_doses_count' => $pendingMedDosesCount,
            'care_tasks' => [],
            'scheduled_visits' => [],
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
