<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sync;

use App\Actions\Clinic\UpdateClinicSettingsAction;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessSyncMutationsJob;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class SyncController extends Controller
{
    /**
     * Query remote server deltas for mobile offline-first synchronization using cursor-based chunking.
     */
    public function pull(Request $request): JsonResponse
    {
        $limit = max(1, (int) $request->query('limit', 500));
        $sinceRaw = $request->query('since');
        $since = ($sinceRaw !== null && $sinceRaw !== '')
            ? Carbon::parse((string) $sinceRaw)->utc()->toDateTimeString()
            : null;

        $fetchDeltas = function (string $tableName) use ($since, $limit) {
            $query = DB::table($tableName)
                ->orderBy('updated_at', 'asc')
                ->orderBy('id', 'asc')
                ->limit($limit);

            if ($since !== null) {
                $query->where('updated_at', '>=', $since);
            }

            return $query->get();
        };

        $clients = $fetchDeltas('clients');
        $patients = $fetchDeltas('patients');
        $species = DB::getSchemaBuilder()->hasTable('species') ? $fetchDeltas('species') : collect();
        $casesRaw = $fetchDeltas('cases');
        $caseVetMap = [];
        if ($casesRaw->isNotEmpty() && DB::getSchemaBuilder()->hasTable('case_veterinarians')) {
            $caseIds = $casesRaw->pluck('id')->all();
            $rows = DB::table('case_veterinarians')
                ->whereIn('case_id', $caseIds)
                ->get(['case_id', 'user_id']);
            foreach ($rows as $row) {
                $caseVetMap[(string) $row->case_id][] = (string) $row->user_id;
            }
        }
        $cases = $casesRaw->map(function ($case) use ($caseVetMap): array {
            $arr = (array) $case;
            $arr['assigned_veterinarian_ids'] = $caseVetMap[(string) ($arr['id'] ?? '')] ?? [];

            return $arr;
        });
        $visits = DB::getSchemaBuilder()->hasTable('visits') ? $fetchDeltas('visits') : collect();
        $reproductiveCases = DB::getSchemaBuilder()->hasTable('reproductive_cases')
            ? $fetchDeltas('reproductive_cases')
            : collect();
        $reproductiveVisits = DB::getSchemaBuilder()->hasTable('reproductive_visits')
            ? $fetchDeltas('reproductive_visits')->map(function ($visit): array {
                $arr = (array) $visit;
                foreach (['cervix', 'insemination_time_advice'] as $jsonField) {
                    if (isset($arr[$jsonField]) && is_string($arr[$jsonField])) {
                        $decoded = json_decode($arr[$jsonField], true);
                        $arr[$jsonField] = is_array($decoded) ? $decoded : null;
                    }
                }

                return $arr;
            })
            : collect();
        $notesRaw = $fetchDeltas('clinical_progress_notes')->map(function ($note): array {
            $arr = (array) $note;
            if (isset($arr['exam_findings']) && is_string($arr['exam_findings'])) {
                $decoded = json_decode($arr['exam_findings'], true);
                $arr['exam_findings'] = is_array($decoded) ? $decoded : null;
            }

            return $arr;
        });
        $doses = collect();
        if (DB::getSchemaBuilder()->hasTable('dose_administrations')) {
            $doseQuery = DB::table('dose_administrations as da')
                ->leftJoin('inventory_products as ip', 'da.product_id', '=', 'ip.id')
                ->select([
                    'da.*',
                    'ip.name as product_name',
                    'ip.base_unit as base_unit',
                ])
                ->orderBy('da.updated_at', 'asc')
                ->orderBy('da.id', 'asc')
                ->limit($limit);

            if ($since !== null) {
                $doseQuery->where('da.updated_at', '>=', $since);
            }

            $doses = $doseQuery->get();
        }
        $products = $fetchDeltas('inventory_products');
        $batches = $fetchDeltas('inventory_batches');
        $containers = $fetchDeltas('inventory_containers');
        $medicationOrders = DB::getSchemaBuilder()->hasTable('medication_orders')
            ? $fetchDeltas('medication_orders')
            : collect();
        $scheduledDoses = DB::getSchemaBuilder()->hasTable('scheduled_doses')
            ? $fetchDeltas('scheduled_doses')
            : collect();
        $clinicServices = DB::getSchemaBuilder()->hasTable('clinic_services')
            ? $fetchDeltas('clinic_services')
            : collect();
        $careTasks = DB::getSchemaBuilder()->hasTable('clinical_care_tasks')
            ? $fetchDeltas('clinical_care_tasks')
            : collect();

        $hasMore = $clients->count() >= $limit
            || $patients->count() >= $limit
            || $species->count() >= $limit
            || $cases->count() >= $limit
            || $visits->count() >= $limit
            || $reproductiveCases->count() >= $limit
            || $reproductiveVisits->count() >= $limit
            || $notesRaw->count() >= $limit
            || $doses->count() >= $limit
            || $products->count() >= $limit
            || $batches->count() >= $limit
            || $containers->count() >= $limit
            || $medicationOrders->count() >= $limit
            || $scheduledDoses->count() >= $limit
            || $clinicServices->count() >= $limit
            || $careTasks->count() >= $limit;

        $notes = $notesRaw->map(function ($note): array {
            $arr = (array) $note;
            if (isset($arr['clinical_case_id']) && ! isset($arr['case_id'])) {
                $arr['case_id'] = $arr['clinical_case_id'];
            }

            return $arr;
        });

        $maxUpdatedAt = null;
        $collections = [$clients, $patients, $species, $cases, $visits, $reproductiveCases, $reproductiveVisits, $notesRaw, $doses, $products, $batches, $containers, $medicationOrders, $scheduledDoses, $clinicServices, $careTasks];

        foreach ($collections as $collection) {
            if ($collection->isNotEmpty()) {
                $lastItem = $collection->last();
                $updatedAt = is_array($lastItem) ? ($lastItem['updated_at'] ?? null) : ($lastItem->updated_at ?? null);
                if ($updatedAt !== null) {
                    $updatedAtStr = (string) $updatedAt;
                    if ($maxUpdatedAt === null || $updatedAtStr > $maxUpdatedAt) {
                        $maxUpdatedAt = $updatedAtStr;
                    }
                }
            }
        }

        $nextSince = $maxUpdatedAt !== null ? Carbon::parse($maxUpdatedAt)->toIso8601String() : null;
        $tenant = app(TenantManager::class)->current() ?? $request->attributes->get('tenant');
        $clinicSettings = null;
        if ($tenant !== null && DB::connection('tenant')->getSchemaBuilder()->hasTable('settings')) {
            $clinicSettings = app(UpdateClinicSettingsAction::class)->formatResponse(
                $tenant,
                app(ClinicSettings::class)
            );
        }

        return response()->json([
            'timestamp' => now()->toIso8601String(),
            'has_more' => $hasMore,
            'next_since' => $nextSince,
            'clinic_settings' => $clinicSettings,
            'deltas' => [
                'clients' => $clients,
                'patients' => $patients,
                'species' => $species,
                'cases' => $cases,
                'visits' => $visits,
                'reproductive_cases' => $reproductiveCases,
                'reproductive_visits' => $reproductiveVisits,
                'progress_notes' => $notes,
                'dose_administrations' => $doses,
                'inventory_products' => $products,
                'inventory_batches' => $batches,
                'inventory_containers' => $containers,
                'medication_orders' => $medicationOrders,
                'scheduled_doses' => $scheduledDoses,
                'clinic_services' => $clinicServices,
                'clinical_care_tasks' => $careTasks,
            ],
        ]);
    }

    /**
     * Ingest client-side queued mutations.
     *
     * Batches up to 200 mutations are processed synchronously so the mobile client
     * receives per-mutation acknowledgments immediately; larger batches are queued.
     */
    public function push(Request $request, TenantManager $tenantManager): JsonResponse
    {
        $mutations = $request->input('mutations', []);
        if (! is_array($mutations)) {
            $mutations = [];
        }

        $batchId = (string) Str::uuid();
        $user = $request->user();
        $userId = (string) ($user?->id ?? '');

        $tenant = $tenantManager->current() ?? $request->attributes->get('tenant');
        $tenantId = $tenant?->id ?? (string) $request->header('X-Tenant-ID');

        if (count($mutations) <= 200) {
            $job = new ProcessSyncMutationsJob($mutations, $userId, $batchId, $tenantId);
            $job->handle($tenantManager);

            return response()->json([
                'status' => 'completed',
                'batch_id' => $batchId,
                'results' => $job->getResults(),
                'message' => 'Sync mutations processed.',
            ], Response::HTTP_OK);
        }

        ProcessSyncMutationsJob::dispatch($mutations, $userId, $batchId, $tenantId);

        return response()->json([
            'status' => 'accepted',
            'batch_id' => $batchId,
            'message' => 'Sync mutations accepted for processing.',
        ], Response::HTTP_ACCEPTED);
    }
}
