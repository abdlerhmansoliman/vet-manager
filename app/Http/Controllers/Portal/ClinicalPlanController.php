<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\CarePlan\CancelCareTaskSeriesAction;
use App\Actions\CarePlan\CompleteCareTaskAction;
use App\Actions\CarePlan\CreateCareTasksAction;
use App\Actions\CarePlan\RescheduleCareTaskAction;
use App\Actions\CarePlan\SkipCareTaskAction;
use App\Enums\CaseStatus;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\CarePlan\CancelCareTaskSeriesRequest;
use App\Http\Requests\CarePlan\CompleteCareTaskRequest;
use App\Http\Requests\CarePlan\CreateCareTaskRequest;
use App\Http\Requests\CarePlan\RescheduleCareTaskRequest;
use App\Http\Requests\CarePlan\SkipCareTaskRequest;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\ClinicService;
use App\Models\User;
use App\Services\CarePlan\ClinicalPlanQueryService;
use App\Settings\ClinicSettings;
use App\Transformers\ClinicServiceTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClinicalPlanController extends Controller
{
    public function index(Request $request, ClinicalPlanQueryService $service): Response
    {
        /** @var User $user */
        $user = $request->user('web');

        $defaultScope = $user->hasPermission('cases.update_any') ? 'all' : 'mine';
        $scope = $request->query('scope') ? (string) $request->query('scope') : $defaultScope;

        $plan = $service->buildPlan(
            user: $user,
            dateStr: $request->query('date') ? (string) $request->query('date') : null,
            scope: $scope,
            category: $request->query('category') ? (string) $request->query('category') : null,
        );

        $activeCases = ClinicalCase::query()
            ->with('patient:id,name_or_tag,species')
            ->whereIn('status', CaseStatus::activeValues())
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(fn (ClinicalCase $c): array => [
                'id' => (string) $c->id,
                'case_number' => $c->case_number,
                'patient_name' => $c->patient?->name_or_tag ?? '',
                'species' => $c->patient?->species ?? '',
                'chief_complaint' => $c->chief_complaint,
            ])
            ->values()
            ->all();

        $services = ClinicService::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $staff = User::query()
            ->where('is_active', true)
            ->whereIn('role', [StaffRole::Owner->value, StaffRole::HeadVet->value, StaffRole::Doctor->value, StaffRole::FieldDoctor->value])
            ->orderBy('name')
            ->get(['id', 'name', 'role'])
            ->map(fn (User $u): array => [
                'id' => (string) $u->id,
                'name' => $u->name,
            ])
            ->values()
            ->all();

        $currency = app(ClinicSettings::class)->currency;

        return Inertia::render('ClinicalPlan/Index', [
            'selectedDate' => $plan['selected_date'],
            'today' => $plan['today'],
            'scope' => $plan['scope'],
            'category' => $plan['category'],
            'weekDays' => $plan['week_days'],
            'groupedCases' => $plan['grouped_cases'],
            'reproductiveFollowups' => $plan['reproductive_followups'],
            'overdueTasks' => $plan['overdue_tasks'],
            'activeCases' => $activeCases,
            'clinicServices' => ClinicServiceTransformer::items($services),
            'clinicStaff' => $staff,
            'currency' => $currency,
        ]);
    }

    public function storeTask(
        CreateCareTaskRequest $request,
        ClinicalCase $case,
        CreateCareTasksAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $action->execute($case, $actor, $request->validated());

        return back()->with('success', __('Care task(s) scheduled successfully.'));
    }

    public function completeTask(
        CompleteCareTaskRequest $request,
        ClinicalCareTask $careTask,
        CompleteCareTaskAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $result = $action->execute($careTask, $actor, $request->validated());

        if ($result['visit'] !== null) {
            return redirect()
                ->route('portal.visits.show', $result['visit']->id)
                ->with('success', __('Care task completed and clinical visit opened.'));
        }

        return back()->with('success', __('Care task completed successfully.'));
    }

    public function rescheduleTask(
        RescheduleCareTaskRequest $request,
        ClinicalCareTask $careTask,
        RescheduleCareTaskAction $action,
    ): RedirectResponse {
        $action->execute(
            $careTask,
            (string) $request->validated('due_date'),
            $request->validated('due_time'),
        );

        return back()->with('success', __('Care task rescheduled successfully.'));
    }

    public function skipTask(
        SkipCareTaskRequest $request,
        ClinicalCareTask $careTask,
        SkipCareTaskAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $action->execute($careTask, $actor, (string) $request->validated('reason'));

        return back()->with('success', __('Care task marked as skipped.'));
    }

    public function cancelSeries(
        CancelCareTaskSeriesRequest $request,
        ClinicalCareTask $careTask,
        CancelCareTaskSeriesAction $action,
    ): RedirectResponse {
        $action->execute($careTask);

        return back()->with('success', __('Remaining pending tasks in series cancelled.'));
    }
}
