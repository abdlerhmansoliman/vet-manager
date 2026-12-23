<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\CarePlan;

use App\Actions\CarePlan\CancelCareTaskSeriesAction;
use App\Actions\CarePlan\CompleteCareTaskAction;
use App\Actions\CarePlan\CreateCareTasksAction;
use App\Actions\CarePlan\RescheduleCareTaskAction;
use App\Actions\CarePlan\SkipCareTaskAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\CarePlan\CancelCareTaskSeriesRequest;
use App\Http\Requests\CarePlan\CompleteCareTaskRequest;
use App\Http\Requests\CarePlan\CreateCareTaskRequest;
use App\Http\Requests\CarePlan\RescheduleCareTaskRequest;
use App\Http\Requests\CarePlan\SkipCareTaskRequest;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\User;
use App\Transformers\ClinicalCareTaskTransformer;
use Illuminate\Http\JsonResponse;

class ClinicalCareTaskController extends Controller
{
    public function index(ClinicalCase $case): JsonResponse
    {
        $tasks = $case->careTasks()
            ->with(['clinicalCase.patient', 'service', 'assignedTo', 'completedBy', 'skippedBy', 'linkedVisit'])
            ->get();

        return response()->json([
            'data' => ClinicalCareTaskTransformer::items($tasks),
        ]);
    }

    public function store(
        CreateCareTaskRequest $request,
        ClinicalCase $case,
        CreateCareTasksAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $created = $action->execute($case, $actor, $request->validated());

        return response()->json([
            'message' => __('Care task(s) scheduled successfully.'),
            'data' => ClinicalCareTaskTransformer::items($created),
        ], 201);
    }

    public function complete(
        CompleteCareTaskRequest $request,
        ClinicalCareTask $careTask,
        CompleteCareTaskAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $result = $action->execute($careTask, $actor, $request->validated());

        return response()->json([
            'message' => __('Care task completed successfully.'),
            'data' => ClinicalCareTaskTransformer::item($result['care_task']),
            'visit' => $result['visit'] ? [
                'id' => (string) $result['visit']->id,
                'title' => $result['visit']->title,
                'case_id' => (string) $result['visit']->case_id,
            ] : null,
        ]);
    }

    public function reschedule(
        RescheduleCareTaskRequest $request,
        ClinicalCareTask $careTask,
        RescheduleCareTaskAction $action,
    ): JsonResponse {
        $updated = $action->execute(
            $careTask,
            (string) $request->validated('due_date'),
            $request->validated('due_time'),
        );

        return response()->json([
            'message' => __('Care task rescheduled successfully.'),
            'data' => ClinicalCareTaskTransformer::item($updated),
        ]);
    }

    public function skip(
        SkipCareTaskRequest $request,
        ClinicalCareTask $careTask,
        SkipCareTaskAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $action->execute($careTask, $actor, (string) $request->validated('reason'));

        return response()->json([
            'message' => __('Care task marked as skipped.'),
            'data' => ClinicalCareTaskTransformer::item($updated),
        ]);
    }

    public function cancelSeries(
        CancelCareTaskSeriesRequest $request,
        ClinicalCareTask $careTask,
        CancelCareTaskSeriesAction $action,
    ): JsonResponse {
        $cancelledCount = $action->execute($careTask);

        return response()->json([
            'message' => __('Remaining pending tasks in series cancelled.'),
            'cancelled_count' => $cancelledCount,
        ]);
    }
}
