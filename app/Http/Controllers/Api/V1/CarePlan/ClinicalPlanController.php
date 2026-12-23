<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\CarePlan;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CarePlan\ClinicalPlanQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClinicalPlanController extends Controller
{
    public function index(Request $request, ClinicalPlanQueryService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $payload = $service->buildPlan(
            user: $user,
            dateStr: $request->query('date') ? (string) $request->query('date') : null,
            scope: (string) $request->query('scope', 'mine'),
            category: $request->query('category') ? (string) $request->query('category') : null,
        );

        return response()->json($payload);
    }
}
