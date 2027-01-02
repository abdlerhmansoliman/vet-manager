<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Medications\AdministerScheduledDoseAction;
use App\Actions\Medications\CreateMedicationOrderAction;
use App\Actions\Medications\DiscontinueMedicationOrderAction;
use App\Actions\Medications\SkipScheduledDoseAction;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Medications\AdministerScheduledDoseRequest;
use App\Http\Requests\Medications\CreateMedicationOrderRequest;
use App\Http\Requests\Medications\DiscontinueMedicationOrderRequest;
use App\Http\Requests\Medications\SkipScheduledDoseRequest;
use App\Models\ClinicalCase;
use App\Models\MedicationOrder;
use App\Models\ScheduledDose;
use App\Models\User;
use App\Services\Medications\MedicationRecordQueryService;
use App\Transformers\MedicationOrderTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MedicationScheduleController extends Controller
{
    public function index(Request $request, MedicationRecordQueryService $service): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');

        $result = $service->query(
            user: $actor,
            filters: $request->only([
                'search',
                'status',
                'scope',
                'due_filter',
                'prescriber_id',
                'sort_by',
                'sort_dir',
            ]),
            perPage: 20,
        );

        $paginator = $result['paginator'];

        $prescribers = User::query()
            ->where('is_active', true)
            ->whereIn('role', [
                StaffRole::Owner->value,
                StaffRole::HeadVet->value,
                StaffRole::Doctor->value,
                StaffRole::FieldDoctor->value,
            ])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $u): array => [
                'id' => (string) $u->id,
                'name' => $u->name,
            ])
            ->values()
            ->all();

        return Inertia::render('Medications/Index', [
            'orders' => MedicationOrderTransformer::items(collect($paginator->items())),
            'pagination' => [
                'links' => $paginator->linkCollection()->toArray(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'stats' => $result['stats'],
            'filters' => $result['filters'],
            'prescribers' => $prescribers,
        ]);
    }

    public function store(
        CreateMedicationOrderRequest $request,
        ClinicalCase $case,
        CreateMedicationOrderAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');

        $action->execute(
            case: $case,
            actor: $actor,
            data: $request->validated(),
        );

        return back()->with('success', __('Medication course started and first dose administered.'));
    }

    public function discontinue(
        DiscontinueMedicationOrderRequest $request,
        MedicationOrder $medicationOrder,
        DiscontinueMedicationOrderAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');

        $action->execute(
            medicationOrder: $medicationOrder,
            actor: $actor,
            reason: (string) $request->validated('reason'),
        );

        return back()->with('success', __('Medication course stopped and remaining pending doses cancelled.'));
    }

    public function administer(
        AdministerScheduledDoseRequest $request,
        ScheduledDose $scheduledDose,
        AdministerScheduledDoseAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');

        $action->execute(
            scheduledDose: $scheduledDose,
            actor: $actor,
            data: $request->validated(),
        );

        return back()->with('success', __('Scheduled dose administered and stock deducted.'));
    }

    public function skip(
        SkipScheduledDoseRequest $request,
        ScheduledDose $scheduledDose,
        SkipScheduledDoseAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');

        $action->execute(
            scheduledDose: $scheduledDose,
            actor: $actor,
            reason: (string) $request->validated('reason'),
        );

        return back()->with('success', __('Scheduled dose marked as skipped.'));
    }
}
