<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\CarePlan\CancelCareTaskSeriesAction;
use App\Actions\CarePlan\CompleteCareTaskAction;
use App\Actions\CarePlan\CreateCareTasksAction;
use App\Actions\CarePlan\CreateClinicServiceAction;
use App\Actions\CarePlan\RescheduleCareTaskAction;
use App\Actions\CarePlan\SkipCareTaskAction;
use App\Actions\CarePlan\UpdateClinicServiceAction;
use App\Actions\Medications\AdministerScheduledDoseAction;
use App\Actions\Medications\CreateMedicationOrderAction;
use App\Actions\Medications\DiscontinueMedicationOrderAction;
use App\Actions\Medications\SkipScheduledDoseAction;
use App\Actions\Reproductive\RecalculateReproductiveCaseRollupAction;
use App\Enums\StockMovementType;
use App\Events\SyncBatchCompletedEvent;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\ClinicService;
use App\Models\InventoryProduct;
use App\Models\MedicationOrder;
use App\Models\ReproductiveCase;
use App\Models\ScheduledDose;
use App\Models\User;
use App\Notifications\CaseAssignedNotification;
use App\Notifications\SyncMutationRejectedNotification;
use App\Services\Inventory\BatchDeductionService;
use App\Services\Notifications\TenantNotificationDispatcher;
use App\Services\Reproductive\GestationCalculator;
use App\Services\Tenancy\TenantManager;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProcessSyncMutationsJob implements ShouldQueue
{
    use Queueable;

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $results = [];

    private bool $canAssignCaseDoctor = false;

    private bool $canUpdateAnyCase = false;

    private bool $canUpdateOwnCase = false;

    /**
     * Create a new job instance.
     *
     * @param  array<int, array<string, mixed>>  $mutations
     */
    public function __construct(
        public readonly array $mutations,
        public readonly string $userId,
        public readonly string $batchId,
        public readonly ?string $tenantId = null
    ) {}

    /**
     * Execute the job.
     */
    public function handle(TenantManager $tenantManager): void
    {
        try {
            if ($this->tenantId !== null && $this->tenantId !== '') {
                $tenant = $tenantManager->resolve($this->tenantId);
                if ($tenant !== null) {
                    $tenantManager->switch($tenant);
                }
            }

            $allResults = [];
            $pendingCaseAssignments = [];
            $pendingRejections = [];
            $chunks = array_chunk($this->mutations, 200);
            $tenantKey = $this->tenantId ?? 'global';
            $actor = User::query()->find($this->userId);
            $this->canAssignCaseDoctor = $actor?->hasPermission('cases.assign_doctor') ?? false;
            $this->canUpdateAnyCase = $actor?->hasPermission('cases.update_any') ?? false;
            $this->canUpdateOwnCase = $actor?->hasPermission('cases.update_own') ?? false;

            foreach ($chunks as $chunk) {
                // 1. Pre-fetch existing IDs for this chunk to prevent N+1 queries
                $clientIds = [];
                $patientIds = [];
                $caseIds = [];
                $reproductiveCaseIds = [];
                $vetIds = [];

                foreach ($chunk as $mutation) {
                    $payload = $mutation['payload'] ?? [];
                    if (is_string($payload)) {
                        $payload = json_decode($payload, true) ?? [];
                    }

                    $entityType = $mutation['entity_type'] ?? null;
                    $entityId = $mutation['entity_id'] ?? null;
                    $targetId = $payload['id'] ?? $entityId;

                    if (in_array($entityType, ['client', 'clients'], true)) {
                        if ($targetId) {
                            $clientIds[] = (string) $targetId;
                        }
                    } elseif (in_array($entityType, ['patient', 'patients'], true)) {
                        if ($targetId) {
                            $patientIds[] = (string) $targetId;
                        }
                        if (! empty($payload['client_id'])) {
                            $clientIds[] = (string) $payload['client_id'];
                        }
                    } elseif (in_array($entityType, ['case', 'cases', 'clinical_case', 'clinical_cases'], true)) {
                        if ($targetId) {
                            $caseIds[] = (string) $targetId;
                        }
                        if (! empty($payload['patient_id'])) {
                            $patientIds[] = (string) $payload['patient_id'];
                        }
                        $vet = $payload['primary_veterinarian_id'] ?? $payload['veterinarian_id'] ?? $payload['vet_id'] ?? null;
                        if (! empty($vet)) {
                            $vetIds[] = (string) $vet;
                        }
                        if (! empty($payload['assigned_veterinarian_ids']) && is_array($payload['assigned_veterinarian_ids'])) {
                            foreach ($payload['assigned_veterinarian_ids'] as $assignedVetId) {
                                if (! empty($assignedVetId)) {
                                    $vetIds[] = (string) $assignedVetId;
                                }
                            }
                        }
                    } elseif (in_array($entityType, ['progress_note', 'progress_notes', 'clinical_progress_note', 'clinical_progress_notes'], true)) {
                        $case = $payload['clinical_case_id'] ?? $payload['case_id'] ?? null;
                        if (! empty($case)) {
                            $caseIds[] = (string) $case;
                        }
                        $vet = $payload['vet_id'] ?? $payload['veterinarian_id'] ?? $payload['primary_veterinarian_id'] ?? null;
                        if (! empty($vet)) {
                            $vetIds[] = (string) $vet;
                        }
                    } elseif (in_array($entityType, ['visit', 'visits'], true)) {
                        $case = $payload['case_id'] ?? null;
                        if (! empty($case)) {
                            $caseIds[] = (string) $case;
                        }
                    } elseif (in_array($entityType, ['reproductive_case', 'reproductive_cases'], true)) {
                        if ($targetId) {
                            $reproductiveCaseIds[] = (string) $targetId;
                        }
                        if (! empty($payload['patient_id'])) {
                            $patientIds[] = (string) $payload['patient_id'];
                        }
                    } elseif (in_array($entityType, ['reproductive_visit', 'reproductive_visits'], true)) {
                        $reproCase = $payload['reproductive_case_id'] ?? null;
                        if (! empty($reproCase)) {
                            $reproductiveCaseIds[] = (string) $reproCase;
                        }
                        if (! empty($payload['patient_id'])) {
                            $patientIds[] = (string) $payload['patient_id'];
                        }
                    }
                }

                $filterIds = fn (array $ids): array => array_values(array_unique(array_filter($ids, fn ($id) => is_string($id) && $id !== '')));

                $clientIds = $filterIds($clientIds);
                $patientIds = $filterIds($patientIds);
                $caseIds = $filterIds($caseIds);
                $reproductiveCaseIds = $filterIds($reproductiveCaseIds);
                $vetIds = $filterIds($vetIds);

                $existingClientIds = ! empty($clientIds)
                    ? array_fill_keys(DB::table('clients')->whereIn('id', $clientIds)->pluck('id')->all(), true)
                    : [];

                $existingPatientIds = ! empty($patientIds)
                    ? array_fill_keys(DB::table('patients')->whereIn('id', $patientIds)->pluck('id')->all(), true)
                    : [];

                $existingCaseIds = ! empty($caseIds)
                    ? array_fill_keys(DB::table('cases')->whereIn('id', $caseIds)->pluck('id')->all(), true)
                    : [];

                $existingReproductiveCaseIds = ! empty($reproductiveCaseIds) && Schema::connection('tenant')->hasTable('reproductive_cases')
                    ? array_fill_keys(DB::table('reproductive_cases')->whereIn('id', $reproductiveCaseIds)->pluck('id')->all(), true)
                    : [];

                $existingVetIds = ! empty($vetIds)
                    ? array_fill_keys(DB::table('users')->whereIn('id', $vetIds)->pluck('id')->all(), true)
                    : [];

                $fallbackVetId = (string) DB::table('users')->value('id');
                if ($fallbackVetId !== '') {
                    $existingVetIds[$fallbackVetId] = true;
                }

                // 2. Wrap the processing of each chunk in its own DB::transaction()
                try {
                    $chunkAssignments = [];
                    $chunkResults = DB::transaction(function () use (
                        $chunk,
                        $fallbackVetId,
                        &$existingClientIds,
                        &$existingPatientIds,
                        &$existingCaseIds,
                        &$existingReproductiveCaseIds,
                        &$existingVetIds,
                        &$chunkAssignments
                    ): array {
                        $results = [];

                        foreach ($chunk as $mutation) {
                            $mutationId = $mutation['mutation_id'] ?? $mutation['id'] ?? null;
                            $entityType = $mutation['entity_type'] ?? null;
                            $entityId = $mutation['entity_id'] ?? null;
                            $action = $mutation['action'] ?? 'create';
                            $payload = $mutation['payload'] ?? [];
                            if (is_string($payload)) {
                                $payload = json_decode($payload, true) ?? [];
                            }

                            $targetId = $payload['id'] ?? $entityId;

                            if (! is_string($targetId) || $targetId === '') {
                                $results[] = [
                                    'mutation_id' => $mutationId,
                                    'entity_type' => $entityType,
                                    'entity_id' => $entityId,
                                    'status' => 'failed',
                                    'message' => 'Missing or invalid entity ID in mutation payload.',
                                ];

                                continue;
                            }

                            // Savepoint-isolated mutation processing with tenant DB idempotency receipts
                            $idempotencyKey = $mutation['idempotency_key'] ?? null;

                            try {
                                $mutationAssignments = [];
                                $res = DB::transaction(function () use (
                                    $action,
                                    $targetId,
                                    $entityType,
                                    $mutationId,
                                    $entityId,
                                    $payload,
                                    $idempotencyKey,
                                    $fallbackVetId,
                                    &$existingClientIds,
                                    &$existingPatientIds,
                                    &$existingCaseIds,
                                    &$existingReproductiveCaseIds,
                                    &$existingVetIds,
                                    &$mutationAssignments
                                ): array {
                                    // Fix F5: Idempotency deduplication using tenant DB sync_mutation_receipts table
                                    if ($idempotencyKey !== null && $idempotencyKey !== '') {
                                        $alreadyApplied = DB::table('sync_mutation_receipts')
                                            ->where('idempotency_key', $idempotencyKey)
                                            ->exists();

                                        if ($alreadyApplied) {
                                            return [
                                                'mutation_id' => $mutationId,
                                                'entity_type' => $entityType,
                                                'entity_id' => $entityId,
                                                'status' => 'applied',
                                                'message' => 'Idempotent replay: mutation already applied.',
                                            ];
                                        }
                                    }

                                    match ($entityType) {
                                        'client', 'clients' => $this->applyClientMutation($action, $targetId, $payload, $existingClientIds),
                                        'patient', 'patients' => $this->applyPatientMutation($action, $targetId, $payload, $existingClientIds, $existingPatientIds),
                                        'case', 'cases', 'clinical_case', 'clinical_cases' => $this->applyCaseMutation($action, $targetId, $payload, $fallbackVetId, $existingClientIds, $existingPatientIds, $existingCaseIds, $existingVetIds, $mutationAssignments),
                                        'visit', 'visits' => $this->applyVisitMutation($action, $targetId, $payload, $fallbackVetId, $existingClientIds, $existingPatientIds, $existingCaseIds),
                                        'reproductive_case', 'reproductive_cases' => $this->applyReproductiveCaseMutation($action, $targetId, $payload, $fallbackVetId, $existingClientIds, $existingPatientIds, $existingReproductiveCaseIds),
                                        'reproductive_visit', 'reproductive_visits' => $this->applyReproductiveVisitMutation($action, $targetId, $payload, $fallbackVetId, $existingClientIds, $existingPatientIds, $existingReproductiveCaseIds),
                                        'progress_note', 'progress_notes', 'clinical_progress_note', 'clinical_progress_notes' => $this->applyProgressNoteMutation($action, $targetId, $payload, $fallbackVetId, $existingClientIds, $existingPatientIds, $existingCaseIds, $existingVetIds),
                                        'dose', 'doses', 'dose_administration', 'dose_administrations' => $this->applyDoseMutation($action, $targetId, $payload, $fallbackVetId),
                                        'medication_order', 'medication_orders' => $this->applyMedicationOrderMutation($action, $targetId, $payload, $fallbackVetId, $idempotencyKey),
                                        'scheduled_dose', 'scheduled_doses' => $this->applyScheduledDoseMutation($action, $targetId, $payload, $fallbackVetId, $idempotencyKey),
                                        'clinic_service', 'clinic_services' => $this->applyClinicServiceMutation($action, $targetId, $payload, $fallbackVetId),
                                        'care_task', 'care_tasks', 'clinical_care_task', 'clinical_care_tasks' => $this->applyCareTaskMutation($action, $targetId, $payload, $fallbackVetId),
                                        'species' => $this->applySpeciesMutation($action, $targetId, $payload),
                                        default => throw new \InvalidArgumentException("Unsupported entity type: {$entityType}"),
                                    };

                                    // Atomically record receipt in tenant DB inside the same savepoint
                                    if ($idempotencyKey !== null && $idempotencyKey !== '') {
                                        DB::table('sync_mutation_receipts')->insert([
                                            'id' => (string) Str::uuid(),
                                            'idempotency_key' => $idempotencyKey,
                                            'mutation_id' => $mutationId,
                                            'entity_type' => (string) $entityType,
                                            'entity_id' => (string) $targetId,
                                            'user_id' => $this->userId !== '' ? $this->userId : null,
                                            'batch_id' => $this->batchId,
                                            'created_at' => now(),
                                        ]);
                                    }

                                    return [
                                        'mutation_id' => $mutationId,
                                        'entity_type' => $entityType,
                                        'entity_id' => $entityId,
                                        'status' => 'applied',
                                    ];
                                });

                                $results[] = $res;
                                foreach ($mutationAssignments as $assignment) {
                                    $chunkAssignments[] = $assignment;
                                }
                            } catch (\DomainException $e) {
                                $results[] = [
                                    'mutation_id' => $mutationId,
                                    'entity_type' => $entityType,
                                    'entity_id' => $entityId,
                                    'status' => 'rejected',
                                    'message' => $e->getMessage(),
                                ];
                            } catch (\InvalidArgumentException $e) {
                                $results[] = [
                                    'mutation_id' => $mutationId,
                                    'entity_type' => $entityType,
                                    'entity_id' => $entityId,
                                    'status' => 'ignored',
                                    'message' => $e->getMessage(),
                                ];
                            } catch (\Throwable $e) {
                                // Fix F11: Savepoint isolated failure. Does not fail other mutations in the chunk.
                                $results[] = [
                                    'mutation_id' => $mutationId,
                                    'entity_type' => $entityType,
                                    'entity_id' => $entityId,
                                    'status' => 'failed',
                                    'message' => $e->getMessage(),
                                ];
                            }
                        }

                        return $results;
                    });

                    foreach ($chunkResults as $res) {
                        $allResults[] = $res;
                        if (($res['status'] ?? '') === 'rejected') {
                            $pendingRejections[] = $res;
                        }
                    }

                    foreach ($chunkAssignments as $assignment) {
                        $pendingCaseAssignments[] = $assignment;
                    }
                } catch (\Throwable $e) {
                    // Fallback if chunk transaction initialization fails
                    foreach ($chunk as $mutation) {
                        $allResults[] = [
                            'mutation_id' => $mutation['mutation_id'] ?? $mutation['id'] ?? null,
                            'entity_type' => $mutation['entity_type'] ?? null,
                            'entity_id' => $mutation['entity_id'] ?? null,
                            'status' => 'failed',
                            'message' => $e->getMessage(),
                        ];
                    }
                }
            }

            $this->results = $allResults;

            $this->dispatchPostSyncNotifications($actor, $pendingCaseAssignments, $pendingRejections);

            // 3. Fire broadcast event passing the batch ID and final results array on PrivateChannel
            SyncBatchCompletedEvent::dispatch($this->batchId, $allResults, (string) ($this->tenantId ?? ''), $this->userId);
        } finally {
            $tenantManager->reset();
        }
    }

    /**
     * Get the processed mutation results for synchronous execution.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getResults(): array
    {
        return $this->results;
    }

    /**
     * Ingest client mutation via atomic upsert.
     *
     * @param  array<string, bool>  $existingClientIds
     */
    /**
     * Ingest animal species mutation via atomic upsert.
     */
    private function applySpeciesMutation(string $action, string $speciesId, array $payload): void
    {
        $existing = DB::table('species')->where('id', $speciesId)->first();

        $incomingUpdatedAt = ! empty($payload['updated_at']) ? Carbon::parse($payload['updated_at']) : null;
        if ($existing && $incomingUpdatedAt && Carbon::parse($existing->updated_at)->isAfter($incomingUpdatedAt)) {
            throw new \InvalidArgumentException('Server species record is newer than incoming mutation. Mutation ignored under LWW.');
        }

        if ($action === 'delete') {
            DB::table('species')->where('id', $speciesId)->update([
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $now = now();
        $name = trim((string) ($payload['name'] ?? 'Unknown Species'));
        $code = isset($payload['code']) && trim((string) $payload['code']) !== ''
            ? Str::slug((string) $payload['code'], '_')
            : Str::slug($name, '_');

        DB::table('species')->upsert(
            [
                'id' => $speciesId,
                'name' => $name,
                'code' => $code,
                'icon' => $payload['icon'] ?? null,
                'is_system_default' => (bool) ($payload['is_system_default'] ?? false),
                'is_active' => (bool) ($payload['is_active'] ?? true),
                'created_at' => $payload['created_at'] ?? $now,
                'updated_at' => $now,
            ],
            ['id'],
            [
                'name',
                'code',
                'icon',
                'is_active',
                'updated_at',
            ]
        );
    }

    private function applyClientMutation(string $action, string $clientId, array $payload, array &$existingClientIds): void
    {
        $existing = DB::table('clients')->where('id', $clientId)->first();

        $incomingUpdatedAt = ! empty($payload['updated_at']) ? Carbon::parse($payload['updated_at']) : null;
        if ($existing && $incomingUpdatedAt && Carbon::parse($existing->updated_at)->isAfter($incomingUpdatedAt)) {
            throw new \InvalidArgumentException('Server client record is newer than incoming mutation. Mutation ignored under LWW.');
        }

        if ($action === 'delete') {
            DB::table('clients')->where('id', $clientId)->update([
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $now = now();
        $isPlaceholder = ! empty($payload['is_placeholder']) ? 1 : 0;

        if ($existing !== null) {
            $updateData = [
                'updated_at' => $now,
            ];
            $updatableFields = [
                'client_type',
                'name',
                'contact_person',
                'phone_primary',
                'phone_secondary',
                'physical_address',
                'notes',
            ];
            foreach ($updatableFields as $field) {
                if (array_key_exists($field, $payload)) {
                    $updateData[$field] = $payload[$field];
                }
            }
            if (array_key_exists('is_placeholder', $payload)) {
                $updateData['is_placeholder'] = $isPlaceholder;
            } elseif (array_key_exists('name', $payload)) {
                $updateData['is_placeholder'] = 0;
            }

            DB::table('clients')->where('id', $clientId)->update($updateData);
            $existingClientIds[$clientId] = true;

            return;
        }

        DB::table('clients')->upsert(
            [
                'id' => $clientId,
                'client_type' => $payload['client_type'] ?? 'individual',
                'name' => $payload['name'] ?? 'Unknown Owner',
                'contact_person' => $payload['contact_person'] ?? null,
                'phone_primary' => $payload['phone_primary'] ?? 'N/A',
                'phone_secondary' => $payload['phone_secondary'] ?? null,
                'physical_address' => $payload['physical_address'] ?? null,
                'notes' => $payload['notes'] ?? null,
                'is_placeholder' => $isPlaceholder,
                'created_at' => $payload['created_at'] ?? $now,
                'updated_at' => $now,
            ],
            ['id'],
            [
                'client_type',
                'name',
                'contact_person',
                'phone_primary',
                'phone_secondary',
                'physical_address',
                'notes',
                'is_placeholder',
                'updated_at',
            ]
        );

        $existingClientIds[$clientId] = true;
    }

    /**
     * Ingest patient mutation via atomic upsert with auto-provisioned client fallback.
     *
     * @param  array<string, bool>  $existingClientIds
     * @param  array<string, bool>  $existingPatientIds
     */
    private function applyPatientMutation(
        string $action,
        string $patientId,
        array $payload,
        array &$existingClientIds,
        array &$existingPatientIds
    ): void {
        $existing = DB::table('patients')->where('id', $patientId)->first();

        $incomingUpdatedAt = ! empty($payload['updated_at']) ? Carbon::parse($payload['updated_at']) : null;
        if ($existing && $incomingUpdatedAt && Carbon::parse($existing->updated_at)->isAfter($incomingUpdatedAt)) {
            throw new \InvalidArgumentException('Server patient record is newer than incoming mutation. Mutation ignored under LWW.');
        }

        if ($action === 'delete') {
            DB::table('patients')->where('id', $patientId)->update([
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $now = now();
        $genderMap = [
            'male_neutered' => 'neutered_male',
            'male_intact' => 'intact_male',
            'female_spayed' => 'spayed_female',
            'female_intact' => 'intact_female',
        ];
        $isPlaceholder = ! empty($payload['is_placeholder']) ? 1 : 0;

        if ($existing !== null) {
            $updateData = [
                'updated_at' => $now,
            ];

            if (! empty($payload['client_id'])) {
                $clientId = (string) $payload['client_id'];
                if (! isset($existingClientIds[$clientId])) {
                    DB::table('clients')->upsert(
                        [
                            'id' => $clientId,
                            'client_type' => 'individual',
                            'name' => 'Auto-Registered Client',
                            'phone_primary' => 'N/A',
                            'is_placeholder' => 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ],
                        ['id'],
                        ['updated_at']
                    );
                    $existingClientIds[$clientId] = true;
                }
                $updateData['client_id'] = $clientId;
            }

            $directFields = [
                'name_or_tag',
                'species',
                'breed',
                'date_of_birth',
                'microchip_number',
                'ear_tag_id',
                'coat_color_markings',
                'current_weight_kg',
                'weight_recorded_at',
                'history',
                'notes',
                'status',
            ];
            foreach ($directFields as $field) {
                if (array_key_exists($field, $payload)) {
                    $updateData[$field] = $payload[$field];
                }
            }
            if (array_key_exists('age', $payload)) {
                $updateData['age'] = $payload['age'] !== null ? (int) $payload['age'] : null;
            }
            if (array_key_exists('is_approximate_age', $payload)) {
                $updateData['is_approximate_age'] = ! empty($payload['is_approximate_age']) ? 1 : 0;
            }
            if (array_key_exists('gender', $payload)) {
                $gender = $payload['gender'] ?? 'unknown';
                $updateData['gender'] = $genderMap[$gender] ?? $gender;
            }
            if (array_key_exists('allergies', $payload)) {
                $allergies = $payload['allergies'];
                $updateData['allergies'] = is_array($allergies) ? json_encode($allergies) : $allergies;
            }
            if (array_key_exists('is_placeholder', $payload)) {
                $updateData['is_placeholder'] = $isPlaceholder;
            } elseif (array_key_exists('name_or_tag', $payload)) {
                $updateData['is_placeholder'] = 0;
            }

            DB::table('patients')->where('id', $patientId)->update($updateData);
            $existingPatientIds[$patientId] = true;

            return;
        }

        $clientId = $payload['client_id'] ?? null;

        // Auto-provision placeholder client if missing to satisfy foreign key constraints
        if ($clientId && ! isset($existingClientIds[$clientId])) {
            DB::table('clients')->upsert(
                [
                    'id' => $clientId,
                    'client_type' => 'individual',
                    'name' => 'Auto-Registered Client',
                    'phone_primary' => 'N/A',
                    'is_placeholder' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['id'],
                ['updated_at']
            );
            $existingClientIds[$clientId] = true;
        } elseif (! $clientId) {
            $fallbackClientId = ! empty($existingClientIds) ? (string) array_key_first($existingClientIds) : (string) DB::table('clients')->value('id');
            if ($fallbackClientId === '') {
                $fallbackClientId = (string) Str::uuid();
                DB::table('clients')->upsert(
                    [
                        'id' => $fallbackClientId,
                        'client_type' => 'individual',
                        'name' => 'Auto-Registered Client',
                        'phone_primary' => 'N/A',
                        'is_placeholder' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    ['id'],
                    ['updated_at']
                );
            }
            $clientId = $fallbackClientId;
            $existingClientIds[$clientId] = true;
        }

        $gender = $payload['gender'] ?? 'unknown';
        $genderMap = [
            'male_neutered' => 'neutered_male',
            'male_intact' => 'intact_male',
            'female_spayed' => 'spayed_female',
            'female_intact' => 'intact_female',
        ];
        $normalizedGender = $genderMap[$gender] ?? $gender;

        $allergies = $payload['allergies'] ?? null;
        if (is_array($allergies)) {
            $allergies = json_encode($allergies);
        }

        $isPlaceholder = ! empty($payload['is_placeholder']) ? 1 : 0;

        DB::table('patients')->upsert(
            [
                'id' => $patientId,
                'client_id' => $clientId,
                'name_or_tag' => $payload['name_or_tag'] ?? 'Unknown',
                'species' => $payload['species'] ?? 'Canine',
                'breed' => $payload['breed'] ?? null,
                'gender' => $normalizedGender,
                'age' => isset($payload['age']) ? (int) $payload['age'] : null,
                'date_of_birth' => $payload['date_of_birth'] ?? null,
                'is_approximate_age' => ! empty($payload['is_approximate_age']) ? 1 : 0,
                'microchip_number' => $payload['microchip_number'] ?? null,
                'ear_tag_id' => $payload['ear_tag_id'] ?? null,
                'coat_color_markings' => $payload['coat_color_markings'] ?? null,
                'current_weight_kg' => $payload['current_weight_kg'] ?? null,
                'weight_recorded_at' => $payload['weight_recorded_at'] ?? null,
                'history' => $payload['history'] ?? null,
                'notes' => $payload['notes'] ?? null,
                'status' => $payload['status'] ?? 'active',
                'allergies' => $allergies,
                'is_placeholder' => $isPlaceholder,
                'created_at' => $payload['created_at'] ?? $now,
                'updated_at' => $now,
            ],
            ['id'],
            [
                'client_id',
                'name_or_tag',
                'species',
                'breed',
                'gender',
                'age',
                'date_of_birth',
                'is_approximate_age',
                'microchip_number',
                'ear_tag_id',
                'coat_color_markings',
                'current_weight_kg',
                'weight_recorded_at',
                'history',
                'notes',
                'status',
                'allergies',
                'is_placeholder',
                'updated_at',
            ]
        );

        $existingPatientIds[$patientId] = true;
    }

    /**
     * Ingest clinical case mutation via atomic upsert with auto-provisioned patient fallback.
     *
     * @param  array<string, bool>  $existingClientIds
     * @param  array<string, bool>  $existingPatientIds
     * @param  array<string, bool>  $existingCaseIds
     * @param  array<string, bool>  $existingVetIds
     * @param  list<array{case_id: string, user_id: string, role: string}>  $mutationAssignments
     */
    private function applyCaseMutation(
        string $action,
        string $caseId,
        array $payload,
        string $fallbackVetId,
        array &$existingClientIds,
        array &$existingPatientIds,
        array &$existingCaseIds,
        array &$existingVetIds,
        array &$mutationAssignments = []
    ): void {
        $existing = DB::table('cases')->where('id', $caseId)->first();

        $incomingUpdatedAt = ! empty($payload['updated_at']) ? Carbon::parse($payload['updated_at']) : null;
        if ($existing && $incomingUpdatedAt && Carbon::parse($existing->updated_at)->isAfter($incomingUpdatedAt)) {
            throw new \InvalidArgumentException('Server case record is newer than incoming mutation. Mutation ignored under LWW.');
        }

        if ($action === 'delete') {
            DB::table('cases')->where('id', $caseId)->update([
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $now = now();

        if ($existing !== null) {
            if (! $this->canUpdateAnyCase) {
                $isAssigned = (string) ($existing->primary_veterinarian_id ?? '') === $this->userId;
                if (! $isAssigned && Schema::hasTable('case_veterinarians')) {
                    $isAssigned = DB::table('case_veterinarians')
                        ->where('case_id', $caseId)
                        ->where('user_id', $this->userId)
                        ->exists();
                }

                if (! ($this->canUpdateOwnCase && $isAssigned)) {
                    throw new \InvalidArgumentException('Forbidden: you do not have permission to update this clinical case.');
                }
            }

            $previousPrimaryId = (string) ($existing->primary_veterinarian_id ?? '');
            $previousCollaboratorIds = Schema::hasTable('case_veterinarians')
                ? DB::table('case_veterinarians')
                    ->where('case_id', $caseId)
                    ->pluck('user_id')
                    ->map(fn ($id): string => (string) $id)
                    ->all()
                : [];

            $updateData = [
                'updated_at' => $now,
            ];

            $notifiedPrimary = null;
            if ($this->canAssignCaseDoctor) {
                $vetId = $payload['primary_veterinarian_id'] ?? $payload['veterinarian_id'] ?? $payload['vet_id'] ?? null;
                if ($vetId && isset($existingVetIds[$vetId])) {
                    $updateData['primary_veterinarian_id'] = $vetId;
                    if ((string) $vetId !== $previousPrimaryId && (string) $vetId !== $this->userId) {
                        $mutationAssignments[] = [
                            'case_id' => $caseId,
                            'user_id' => (string) $vetId,
                            'role' => 'primary',
                        ];
                        $notifiedPrimary = (string) $vetId;
                    }
                }
            }

            if (! empty($payload['patient_id'])) {
                $patientId = (string) $payload['patient_id'];
                if (isset($existingPatientIds[$patientId])) {
                    $updateData['patient_id'] = $patientId;
                }
            }

            $directFields = [
                'case_type',
                'status',
                'priority',
                'chief_complaint',
                'provisional_diagnosis',
                'final_diagnosis',
                'notes',
                'admitted_at',
                'discharged_at',
            ];
            foreach ($directFields as $field) {
                if (array_key_exists($field, $payload)) {
                    $updateData[$field] = $payload[$field];
                }
            }
            if (array_key_exists('is_placeholder', $payload)) {
                $updateData['is_placeholder'] = ! empty($payload['is_placeholder']) ? 1 : 0;
            } elseif (array_key_exists('chief_complaint', $payload)) {
                $updateData['is_placeholder'] = 0;
            }

            DB::table('cases')->where('id', $caseId)->update($updateData);
            if ($this->canAssignCaseDoctor && array_key_exists('assigned_veterinarian_ids', $payload) && is_array($payload['assigned_veterinarian_ids']) && Schema::hasTable('case_veterinarians')) {
                $targetPrimary = $updateData['primary_veterinarian_id'] ?? $existing->primary_veterinarian_id;
                $extraIds = array_values(array_unique(array_filter(
                    array_map('strval', $payload['assigned_veterinarian_ids']),
                    fn (string $id): bool => $id !== '' && $id !== (string) $targetPrimary && isset($existingVetIds[$id])
                )));
                DB::table('case_veterinarians')->where('case_id', $caseId)->delete();
                foreach ($extraIds as $extraId) {
                    DB::table('case_veterinarians')->insert([
                        'case_id' => $caseId,
                        'user_id' => $extraId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    if (! in_array($extraId, $previousCollaboratorIds, true)
                        && $extraId !== $this->userId
                        && $extraId !== $notifiedPrimary) {
                        $mutationAssignments[] = [
                            'case_id' => $caseId,
                            'user_id' => $extraId,
                            'role' => 'collaborator',
                        ];
                    }
                }
            }
            $existingCaseIds[$caseId] = true;

            return;
        }

        // Resolve primary veterinarian (only users with cases.assign_doctor can assign another vet)
        $requestedVetId = $this->canAssignCaseDoctor
            ? ($payload['primary_veterinarian_id'] ?? $payload['veterinarian_id'] ?? $payload['vet_id'] ?? null)
            : null;
        $vetId = ($requestedVetId && isset($existingVetIds[$requestedVetId]))
            ? (string) $requestedVetId
            : $fallbackVetId;

        // Auto-provision placeholder patient if missing (Requirement 4)
        $patientId = $payload['patient_id'] ?? null;
        if ($patientId && ! isset($existingPatientIds[$patientId])) {
            $clientForPatient = ! empty($existingClientIds) ? (string) array_key_first($existingClientIds) : (string) DB::table('clients')->value('id');
            if ($clientForPatient === '') {
                $clientForPatient = (string) Str::uuid();
                DB::table('clients')->upsert(
                    [
                        'id' => $clientForPatient,
                        'client_type' => 'individual',
                        'name' => 'Auto-Registered Client',
                        'phone_primary' => 'N/A',
                        'is_placeholder' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    ['id'],
                    ['updated_at']
                );
                $existingClientIds[$clientForPatient] = true;
            }

            DB::table('patients')->upsert(
                [
                    'id' => $patientId,
                    'client_id' => $clientForPatient,
                    'name_or_tag' => 'Auto-Registered Patient',
                    'species' => 'Canine',
                    'gender' => 'unknown',
                    'status' => 'active',
                    'is_placeholder' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['id'],
                ['updated_at']
            );
            $existingPatientIds[$patientId] = true;
        } elseif (! $patientId) {
            $fallbackPatientId = ! empty($existingPatientIds) ? (string) array_key_first($existingPatientIds) : (string) DB::table('patients')->value('id');
            if ($fallbackPatientId === '') {
                $fallbackPatientId = (string) Str::uuid();
                $clientForPatient = ! empty($existingClientIds) ? (string) array_key_first($existingClientIds) : (string) DB::table('clients')->value('id');
                if ($clientForPatient === '') {
                    $clientForPatient = (string) Str::uuid();
                    DB::table('clients')->upsert(
                        [
                            'id' => $clientForPatient,
                            'client_type' => 'individual',
                            'name' => 'Auto-Registered Client',
                            'phone_primary' => 'N/A',
                            'is_placeholder' => 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ],
                        ['id'],
                        ['updated_at']
                    );
                    $existingClientIds[$clientForPatient] = true;
                }

                DB::table('patients')->upsert(
                    [
                        'id' => $fallbackPatientId,
                        'client_id' => $clientForPatient,
                        'name_or_tag' => 'Auto-Registered Patient',
                        'species' => 'Canine',
                        'gender' => 'unknown',
                        'status' => 'active',
                        'is_placeholder' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    ['id'],
                    ['updated_at']
                );
                $existingPatientIds[$fallbackPatientId] = true;
            }
            $patientId = $fallbackPatientId;
        }

        $caseNumber = $payload['case_number'] ?? 'CAS-'.strtoupper(substr(str_replace('-', '', (string) $caseId), 0, 8));
        $isPlaceholder = ! empty($payload['is_placeholder']) ? 1 : 0;

        DB::table('cases')->upsert(
            [
                'id' => $caseId,
                'case_number' => $caseNumber,
                'patient_id' => $patientId,
                'primary_veterinarian_id' => $vetId,
                'case_type' => $payload['case_type'] ?? 'outpatient',
                'status' => $payload['status'] ?? 'open',
                'priority' => $payload['priority'] ?? 'routine',
                'chief_complaint' => $payload['chief_complaint'] ?? 'Clinical examination',
                'provisional_diagnosis' => $payload['provisional_diagnosis'] ?? null,
                'final_diagnosis' => $payload['final_diagnosis'] ?? null,
                'notes' => $payload['notes'] ?? null,
                'is_placeholder' => $isPlaceholder,
                'admitted_at' => $payload['admitted_at'] ?? $now,
                'created_at' => $payload['created_at'] ?? $now,
                'updated_at' => $now,
            ],
            ['id'],
            [
                'patient_id',
                'primary_veterinarian_id',
                'case_type',
                'status',
                'priority',
                'chief_complaint',
                'provisional_diagnosis',
                'final_diagnosis',
                'notes',
                'is_placeholder',
                'admitted_at',
                'updated_at',
            ]
        );

        $existingCaseIds[$caseId] = true;

        $notifiedPrimary = null;
        if ($this->canAssignCaseDoctor && $requestedVetId && isset($existingVetIds[$requestedVetId]) && (string) $requestedVetId !== $this->userId) {
            $mutationAssignments[] = [
                'case_id' => $caseId,
                'user_id' => (string) $requestedVetId,
                'role' => 'primary',
            ];
            $notifiedPrimary = (string) $requestedVetId;
        }

        if ($this->canAssignCaseDoctor && ! empty($payload['assigned_veterinarian_ids']) && is_array($payload['assigned_veterinarian_ids']) && Schema::hasTable('case_veterinarians')) {
            $extraIds = array_values(array_unique(array_filter(
                array_map('strval', $payload['assigned_veterinarian_ids']),
                fn (string $id): bool => $id !== '' && $id !== $vetId && isset($existingVetIds[$id])
            )));
            foreach ($extraIds as $extraId) {
                DB::table('case_veterinarians')->insertOrIgnore([
                    'case_id' => $caseId,
                    'user_id' => $extraId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                if ($extraId !== $this->userId && $extraId !== $notifiedPrimary) {
                    $mutationAssignments[] = [
                        'case_id' => $caseId,
                        'user_id' => $extraId,
                        'role' => 'collaborator',
                    ];
                }
            }
        }
    }

    /**
     * Ingest clinical progress note mutation via atomic upsert with auto-provisioned case fallback.
     *
     * @param  array<string, bool>  $existingClientIds
     * @param  array<string, bool>  $existingPatientIds
     * @param  array<string, bool>  $existingCaseIds
     * @param  array<string, bool>  $existingVetIds
     */
    private function applyProgressNoteMutation(
        string $action,
        string $noteId,
        array $payload,
        string $fallbackVetId,
        array &$existingClientIds,
        array &$existingPatientIds,
        array &$existingCaseIds,
        array &$existingVetIds
    ): void {
        $existingNote = DB::table('clinical_progress_notes')->where('id', $noteId)->first();
        if ($existingNote && ! empty($existingNote->is_signed)) {
            throw new \DomainException("Progress note {$noteId} is signed and locked (is_signed=true). Modifications are strictly rejected.");
        }

        // Strict check: if existing note belongs to a signed visit, reject modifications, moves, and deletions
        if ($existingNote && ! empty($existingNote->visit_id) && Schema::connection('tenant')->hasTable('visits')) {
            $currentVisit = DB::table('visits')->where('id', $existingNote->visit_id)->first();
            if ($currentVisit && ! empty($currentVisit->is_signed)) {
                throw new \DomainException("Progress note {$noteId} belongs to a signed and locked visit {$existingNote->visit_id}. Modifications, moves, and deletions are strictly rejected.");
            }
        }

        $visitId = $payload['visit_id'] ?? null;
        if ($visitId && Schema::connection('tenant')->hasTable('visits')) {
            $visit = DB::table('visits')->where('id', $visitId)->first();
            if ($visit && ! empty($visit->is_signed) && ! $this->isPreSigningOfflineCreation($visit, $action, $existingNote, $payload, ['recorded_at', 'created_at'])) {
                throw new \DomainException("Target visit {$visitId} is signed and locked (is_signed=true). Progress note modifications are strictly rejected.");
            }
        }

        $incomingUpdatedAt = ! empty($payload['updated_at']) ? Carbon::parse($payload['updated_at']) : null;
        if ($existingNote && $incomingUpdatedAt && Carbon::parse($existingNote->updated_at)->isAfter($incomingUpdatedAt)) {
            throw new \InvalidArgumentException('Server progress note record is newer than incoming mutation. Mutation ignored under LWW.');
        }

        if ($action === 'delete') {
            DB::table('clinical_progress_notes')->where('id', $noteId)->delete();

            return;
        }

        $now = now();
        $caseId = $payload['clinical_case_id'] ?? $payload['case_id'] ?? null;

        // Auto-provision case if missing to satisfy foreign key constraint
        if ($caseId && ! isset($existingCaseIds[$caseId])) {
            $casePatientId = ! empty($existingPatientIds) ? (string) array_key_first($existingPatientIds) : (string) DB::table('patients')->value('id');
            if ($casePatientId === '') {
                $casePatientId = (string) Str::uuid();
                $clientForPatient = ! empty($existingClientIds) ? (string) array_key_first($existingClientIds) : (string) DB::table('clients')->value('id');
                if ($clientForPatient === '') {
                    $clientForPatient = (string) Str::uuid();
                    DB::table('clients')->upsert(
                        [
                            'id' => $clientForPatient,
                            'client_type' => 'individual',
                            'name' => 'Auto-Registered Client',
                            'phone_primary' => 'N/A',
                            'is_placeholder' => 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ],
                        ['id'],
                        ['updated_at']
                    );
                    $existingClientIds[$clientForPatient] = true;
                }

                DB::table('patients')->upsert(
                    [
                        'id' => $casePatientId,
                        'client_id' => $clientForPatient,
                        'name_or_tag' => 'Auto-Registered Patient',
                        'species' => 'Canine',
                        'gender' => 'unknown',
                        'status' => 'active',
                        'is_placeholder' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    ['id'],
                    ['updated_at']
                );
                $existingPatientIds[$casePatientId] = true;
            }

            DB::table('cases')->upsert(
                [
                    'id' => $caseId,
                    'case_number' => 'CAS-'.strtoupper(substr(str_replace('-', '', (string) $caseId), 0, 8)),
                    'patient_id' => $casePatientId,
                    'primary_veterinarian_id' => $fallbackVetId,
                    'case_type' => 'outpatient',
                    'status' => 'open',
                    'priority' => 'routine',
                    'chief_complaint' => 'Clinical examination',
                    'is_placeholder' => 1,
                    'admitted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['id'],
                ['updated_at']
            );
            $existingCaseIds[$caseId] = true;
        }

        // Resolve veterinarian ID
        $vetId = $payload['vet_id'] ?? $payload['veterinarian_id'] ?? $payload['primary_veterinarian_id'] ?? null;
        if (! $vetId || ! isset($existingVetIds[$vetId])) {
            $vetId = $fallbackVetId;
        }

        // Fix F6/F7: Strip signed_at from client payload. Server securely assigns now() on sign.
        $isSigned = ! empty($payload['is_signed']);
        $signedAt = $isSigned ? $now : null;

        $rawSubjective = $payload['subjective_notes'] ?? $payload['subjective'] ?? null;
        $rawObjective = $payload['objective_notes'] ?? $payload['objective'] ?? null;
        $rawAssessment = $payload['assessment_notes'] ?? $payload['assessment'] ?? null;
        $rawPlan = $payload['plan_notes'] ?? $payload['plan'] ?? null;

        $subjective = is_array($rawSubjective) ? json_encode($rawSubjective) : $rawSubjective;
        $objective = is_array($rawObjective) ? json_encode($rawObjective) : $rawObjective;
        $assessment = is_array($rawAssessment) ? json_encode($rawAssessment) : $rawAssessment;
        $plan = is_array($rawPlan) ? json_encode($rawPlan) : $rawPlan;

        $examFindings = $payload['exam_findings'] ?? null;
        if (is_array($examFindings)) {
            $examFindings = json_encode($examFindings);
        }

        $tempValue = $payload['temperature_c'] ?? $payload['temperature_celsius'] ?? null;
        $respValue = $payload['respiratory_rate'] ?? $payload['respiratory_rate_bpm'] ?? null;

        $insertData = [
            'id' => $noteId,
            'clinical_case_id' => $caseId,
            'vet_id' => $vetId,
            'temperature_c' => $tempValue,
            'heart_rate_bpm' => isset($payload['heart_rate_bpm']) ? (int) $payload['heart_rate_bpm'] : null,
            'respiratory_rate' => isset($respValue) ? (int) $respValue : null,
            'systolic_bp' => isset($payload['systolic_bp']) ? (int) $payload['systolic_bp'] : null,
            'diastolic_bp' => isset($payload['diastolic_bp']) ? (int) $payload['diastolic_bp'] : null,
            'mucous_membrane' => $payload['mucous_membrane'] ?? null,
            'crt_seconds' => isset($payload['crt_seconds']) ? (float) $payload['crt_seconds'] : null,
            'body_condition_score' => isset($payload['body_condition_score']) ? (int) $payload['body_condition_score'] : null,
            'pain_score' => isset($payload['pain_score']) ? (int) $payload['pain_score'] : null,
            'general_attitude' => $payload['general_attitude'] ?? null,
            'appetite' => $payload['appetite'] ?? null,
            'exam_findings' => $examFindings,
            'weight_kg' => isset($payload['weight_kg']) ? (float) $payload['weight_kg'] : null,
            'subjective_notes' => $subjective,
            'objective_notes' => $objective,
            'assessment_notes' => $assessment,
            'plan_notes' => $plan,
            'is_signed' => $isSigned ? 1 : 0,
            'signed_at' => $signedAt,
            'created_at' => $payload['created_at'] ?? $now,
            'updated_at' => $now,
        ];

        $updateColumns = [
            'clinical_case_id',
            'vet_id',
            'temperature_c',
            'heart_rate_bpm',
            'respiratory_rate',
            'systolic_bp',
            'diastolic_bp',
            'mucous_membrane',
            'crt_seconds',
            'body_condition_score',
            'pain_score',
            'general_attitude',
            'appetite',
            'exam_findings',
            'weight_kg',
            'subjective_notes',
            'objective_notes',
            'assessment_notes',
            'plan_notes',
            'is_signed',
            'signed_at',
            'updated_at',
        ];

        if (Schema::connection('tenant')->hasColumn('clinical_progress_notes', 'visit_id')) {
            $insertData['visit_id'] = $visitId;
            $updateColumns[] = 'visit_id';
        }

        DB::table('clinical_progress_notes')->upsert(
            $insertData,
            ['id'],
            $updateColumns
        );

        // Synchronize patient weight if provided
        if (isset($payload['weight_kg']) && $caseId) {
            $patientIdForCase = DB::table('cases')->where('id', $caseId)->value('patient_id');
            if ($patientIdForCase) {
                DB::table('patients')->where('id', $patientIdForCase)->update([
                    'current_weight_kg' => (string) $payload['weight_kg'],
                    'weight_recorded_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Allow brand-new offline records that were captured at or before the visit's signed_at
     * timestamp when an offline-signed visit syncs before its child notes/doses.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $timestampKeys
     */
    private function isPreSigningOfflineCreation(
        object $visit,
        string $action,
        ?object $existingRecord,
        array $payload,
        array $timestampKeys
    ): bool {
        if ($existingRecord !== null || $action !== 'create' || empty($visit->signed_at)) {
            return false;
        }

        $rawTimestamp = null;
        foreach ($timestampKeys as $key) {
            if (! empty($payload[$key])) {
                $rawTimestamp = (string) $payload[$key];
                break;
            }
        }

        if ($rawTimestamp === null) {
            return false;
        }

        return Carbon::parse($rawTimestamp)->lessThanOrEqualTo(Carbon::parse((string) $visit->signed_at));
    }

    /**
     * Ingest clinical visit mutation via atomic upsert with auto-provisioned case fallback.
     *
     * @param  array<string, bool>  $existingClientIds
     * @param  array<string, bool>  $existingPatientIds
     * @param  array<string, bool>  $existingCaseIds
     */
    private function applyVisitMutation(
        string $action,
        string $visitId,
        array $payload,
        string $fallbackVetId,
        array &$existingClientIds,
        array &$existingPatientIds,
        array &$existingCaseIds
    ): void {
        if (! Schema::connection('tenant')->hasTable('visits')) {
            return;
        }

        $existingVisit = DB::table('visits')->where('id', $visitId)->first();
        if ($existingVisit && ! empty($existingVisit->is_signed)) {
            throw new \DomainException("Clinical visit {$visitId} is signed and locked (is_signed=true). Modifications and deletions are strictly rejected.");
        }

        $incomingUpdatedAt = ! empty($payload['updated_at']) ? Carbon::parse($payload['updated_at']) : null;
        if ($existingVisit && $incomingUpdatedAt && Carbon::parse($existingVisit->updated_at)->isAfter($incomingUpdatedAt)) {
            throw new \InvalidArgumentException('Server visit record is newer than incoming mutation. Mutation ignored under LWW.');
        }

        if ($action === 'delete') {
            if (Schema::connection('tenant')->hasColumn('visits', 'deleted_at')) {
                DB::table('visits')->where('id', $visitId)->update([
                    'deleted_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('visits')->where('id', $visitId)->delete();
            }

            return;
        }

        $now = now();

        if ($existingVisit !== null) {
            $updateData = [
                'updated_at' => $now,
            ];

            if (! empty($payload['case_id']) && isset($existingCaseIds[$payload['case_id']])) {
                $updateData['case_id'] = $payload['case_id'];
            }

            $directFields = [
                'title',
                'visit_type',
                'status',
                'reason_for_visit',
                'visit_date',
            ];
            foreach ($directFields as $field) {
                if (array_key_exists($field, $payload)) {
                    $updateData[$field] = $payload[$field];
                }
            }

            // Fix F6/F7: Strip signed_by and signed_at from client payload.
            // Server MUST securely assign $actor->id and now() during lock transition.
            if (array_key_exists('is_signed', $payload)) {
                $isSigned = ! empty($payload['is_signed']);
                $updateData['is_signed'] = $isSigned ? 1 : 0;
                if ($isSigned) {
                    $updateData['signed_at'] = $now;
                    $updateData['signed_by'] = $this->userId !== '' ? $this->userId : $fallbackVetId;
                }
            }

            DB::table('visits')->where('id', $visitId)->update($updateData);

            return;
        }

        $caseId = $payload['case_id'] ?? null;

        // Auto-provision case if missing to satisfy foreign key constraint
        if ($caseId && ! isset($existingCaseIds[$caseId])) {
            $casePatientId = ! empty($existingPatientIds) ? (string) array_key_first($existingPatientIds) : (string) DB::table('patients')->value('id');
            if ($casePatientId === '') {
                $casePatientId = (string) Str::uuid();
                $clientForPatient = ! empty($existingClientIds) ? (string) array_key_first($existingClientIds) : (string) DB::table('clients')->value('id');
                if ($clientForPatient === '') {
                    $clientForPatient = (string) Str::uuid();
                    DB::table('clients')->upsert(
                        [
                            'id' => $clientForPatient,
                            'client_type' => 'individual',
                            'name' => 'Auto-Registered Client',
                            'phone_primary' => 'N/A',
                            'is_placeholder' => 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ],
                        ['id'],
                        ['updated_at']
                    );
                    $existingClientIds[$clientForPatient] = true;
                }

                DB::table('patients')->upsert(
                    [
                        'id' => $casePatientId,
                        'client_id' => $clientForPatient,
                        'name_or_tag' => 'Auto-Registered Patient',
                        'species' => 'Canine',
                        'gender' => 'unknown',
                        'status' => 'active',
                        'is_placeholder' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    ['id'],
                    ['updated_at']
                );
                $existingPatientIds[$casePatientId] = true;
            }

            DB::table('cases')->upsert(
                [
                    'id' => $caseId,
                    'case_number' => 'CAS-'.strtoupper(substr(str_replace('-', '', (string) $caseId), 0, 8)),
                    'patient_id' => $casePatientId,
                    'primary_veterinarian_id' => $fallbackVetId,
                    'case_type' => 'outpatient',
                    'status' => 'open',
                    'priority' => 'routine',
                    'chief_complaint' => 'Clinical Encounter',
                    'is_placeholder' => 1,
                    'admitted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['id'],
                ['updated_at']
            );
            $existingCaseIds[$caseId] = true;
        }

        if (! $caseId) {
            $caseId = ! empty($existingCaseIds) ? (string) array_key_first($existingCaseIds) : (string) DB::table('cases')->value('id');
        }

        // Fix F6/F7: Strip signed_by and signed_at from client payload.
        // Server MUST securely assign $actor->id and now() during lock transition.
        $isSigned = ! empty($payload['is_signed']);
        $signedAt = null;
        $signedBy = null;

        if ($isSigned) {
            $signedAt = $now;
            $signedBy = $this->userId !== '' ? $this->userId : $fallbackVetId;
        }

        DB::table('visits')->upsert(
            [
                'id' => $visitId,
                'case_id' => $caseId,
                'title' => $payload['title'] ?? 'Visit',
                'visit_type' => $payload['visit_type'] ?? 'outpatient',
                'status' => $payload['status'] ?? 'open',
                'is_signed' => $isSigned ? 1 : 0,
                'signed_at' => $signedAt,
                'signed_by' => $signedBy,
                'reason_for_visit' => $payload['reason_for_visit'] ?? null,
                'visit_date' => $payload['visit_date'] ?? $now,
                'created_at' => $payload['created_at'] ?? $now,
                'updated_at' => $now,
            ],
            ['id'],
            [
                'title',
                'visit_type',
                'status',
                'is_signed',
                'signed_at',
                'signed_by',
                'reason_for_visit',
                'visit_date',
                'updated_at',
            ]
        );
    }

    /**
     * Ingest reproductive case mutation with placeholder patient auto-provisioning and gestation calculation.
     */
    private function applyReproductiveCaseMutation(
        string $action,
        string $caseId,
        array $payload,
        string $fallbackVetId,
        array &$existingClientIds,
        array &$existingPatientIds,
        array &$existingReproductiveCaseIds
    ): void {
        if (! Schema::connection('tenant')->hasTable('reproductive_cases')) {
            return;
        }

        if ($action === 'delete') {
            $hasSigned = DB::table('reproductive_visits')
                ->where('reproductive_case_id', $caseId)
                ->where('is_signed', 1)
                ->whereNull('deleted_at')
                ->exists();
            if ($hasSigned) {
                throw new \DomainException('Cannot delete a reproductive case that contains signed visits.');
            }

            $now = now();
            DB::table('reproductive_visits')
                ->where('reproductive_case_id', $caseId)
                ->whereNull('deleted_at')
                ->update([
                    'deleted_at' => $now,
                    'updated_at' => $now,
                ]);

            DB::table('reproductive_cases')->where('id', $caseId)->update([
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        $now = now();
        $existing = DB::table('reproductive_cases')->where('id', $caseId)->first();

        if ($existing !== null) {
            $updateData = [
                'is_placeholder' => 0,
                'updated_at' => $now,
            ];

            if (! empty($existing->is_placeholder)) {
                if (! empty($payload['patient_id']) && isset($existingPatientIds[$payload['patient_id']])) {
                    $updateData['patient_id'] = $payload['patient_id'];
                }
                if (! empty($payload['case_number'])) {
                    $updateData['case_number'] = $payload['case_number'];
                }
            }

            $directFields = [
                'attending_vet_id',
                'title',
                'cycle_type',
                'status',
                'breeding_method',
                'sire_patient_id',
                'sire_name',
                'insemination_date',
                'expected_delivery_date',
                'notes',
            ];
            foreach ($directFields as $field) {
                if (array_key_exists($field, $payload)) {
                    $updateData[$field] = $payload[$field];
                }
            }

            if (
                array_key_exists('insemination_date', $updateData)
                && $updateData['insemination_date'] !== null
                && ! array_key_exists('expected_delivery_date', $payload)
                && $existing->expected_delivery_date === null
            ) {
                $targetPatientId = $updateData['patient_id'] ?? $existing->patient_id;
                $species = (string) DB::table('patients')->where('id', $targetPatientId)->value('species');
                $edd = app(GestationCalculator::class)->expectedDeliveryDate(Carbon::parse((string) $updateData['insemination_date']), $species);
                if ($edd !== null) {
                    $updateData['expected_delivery_date'] = $edd->toDateString();
                }
            }

            DB::table('reproductive_cases')->where('id', $caseId)->update($updateData);
            $existingReproductiveCaseIds[$caseId] = true;

            return;
        }

        $patientId = $payload['patient_id'] ?? null;
        if (! $patientId || ! isset($existingPatientIds[$patientId])) {
            $patientId = $patientId ?: (string) Str::uuid();
            $clientId = ! empty($existingClientIds) ? (string) array_key_first($existingClientIds) : (string) DB::table('clients')->value('id');
            if ($clientId === '') {
                $clientId = (string) Str::uuid();
                DB::table('clients')->upsert([
                    'id' => $clientId,
                    'client_type' => 'individual',
                    'name' => 'Auto-Registered Client',
                    'phone_primary' => 'N/A',
                    'is_placeholder' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], ['id'], ['updated_at']);
                $existingClientIds[$clientId] = true;
            }

            DB::table('patients')->upsert([
                'id' => $patientId,
                'client_id' => $clientId,
                'name_or_tag' => 'Auto-Registered Patient',
                'species' => 'equine',
                'gender' => 'intact_female',
                'status' => 'active',
                'is_placeholder' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ], ['id'], ['updated_at']);
            $existingPatientIds[$patientId] = true;
        }

        $caseNumber = $payload['case_number'] ?? ('REP-'.now()->year.'-'.strtoupper(substr(str_replace('-', '', $caseId), 0, 6)));
        $inseminationDate = $payload['insemination_date'] ?? null;
        $expectedDeliveryDate = $payload['expected_delivery_date'] ?? null;
        if ($expectedDeliveryDate === null && $inseminationDate !== null) {
            $species = (string) DB::table('patients')->where('id', $patientId)->value('species');
            $edd = app(GestationCalculator::class)->expectedDeliveryDate(Carbon::parse($inseminationDate), $species);
            $expectedDeliveryDate = $edd?->toDateString();
        }

        DB::table('reproductive_cases')->upsert([
            'id' => $caseId,
            'case_number' => $caseNumber,
            'patient_id' => $patientId,
            'attending_vet_id' => $payload['attending_vet_id'] ?? $fallbackVetId,
            'title' => $payload['title'] ?? null,
            'cycle_type' => $payload['cycle_type'] ?? 'breeding_tracking',
            'status' => $payload['status'] ?? 'monitoring',
            'breeding_method' => $payload['breeding_method'] ?? null,
            'sire_patient_id' => $payload['sire_patient_id'] ?? null,
            'sire_name' => $payload['sire_name'] ?? null,
            'insemination_date' => $inseminationDate,
            'expected_delivery_date' => $expectedDeliveryDate,
            'notes' => $payload['notes'] ?? null,
            'is_placeholder' => 0,
            'created_at' => $payload['created_at'] ?? $now,
            'updated_at' => $now,
        ], ['id'], ['updated_at']);

        $existingReproductiveCaseIds[$caseId] = true;
    }

    /**
     * Ingest reproductive visit mutation with PATCH semantics, sign lock enforcement, placeholder parent provisioning, and rollup.
     */
    private function applyReproductiveVisitMutation(
        string $action,
        string $visitId,
        array $payload,
        string $fallbackVetId,
        array &$existingClientIds,
        array &$existingPatientIds,
        array &$existingReproductiveCaseIds
    ): void {
        if (! Schema::connection('tenant')->hasTable('reproductive_visits')) {
            return;
        }

        $existingVisit = DB::table('reproductive_visits')->where('id', $visitId)->first();
        if ($existingVisit && ! empty($existingVisit->is_signed)) {
            throw new \DomainException("Reproductive visit {$visitId} is signed and locked (is_signed=true). Modifications are rejected.");
        }

        $isSignRequest = ($action === 'sign') || (array_key_exists('is_signed', $payload) && ! empty($payload['is_signed']));
        $incomingUpdatedAt = ! empty($payload['updated_at']) ? Carbon::parse($payload['updated_at']) : null;
        if ($existingVisit && ! $isSignRequest && $incomingUpdatedAt && Carbon::parse($existingVisit->updated_at)->isAfter($incomingUpdatedAt)) {
            throw new \InvalidArgumentException('Server reproductive visit record is newer than incoming mutation. Mutation ignored under LWW.');
        }

        $now = now();

        if ($action === 'delete') {
            DB::table('reproductive_visits')->where('id', $visitId)->update([
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);

            if ($existingVisit && ! empty($existingVisit->reproductive_case_id)) {
                $reproCase = ReproductiveCase::query()->find($existingVisit->reproductive_case_id);
                if ($reproCase) {
                    app(RecalculateReproductiveCaseRollupAction::class)->execute($reproCase);
                }
            }

            return;
        }

        if ($existingVisit !== null) {
            $updateData = ['updated_at' => $now];
            $directFields = [
                'visit_number',
                'visit_date',
                'vet_id',
                'pregnancy_check',
                'right_ovary',
                'left_ovary',
                'uterine_edema',
                'uterine_tone',
                'uterus',
                'medications_notes',
                'notes',
                'next_visit_date',
            ];
            foreach ($directFields as $field) {
                if (array_key_exists($field, $payload)) {
                    $updateData[$field] = $payload[$field];
                }
            }
            foreach (['cervix', 'insemination_time_advice'] as $jsonField) {
                if (array_key_exists($jsonField, $payload)) {
                    $val = $payload[$jsonField];
                    $updateData[$jsonField] = is_array($val) ? json_encode(array_values($val)) : $val;
                }
            }

            if ($isSignRequest) {
                $updateData['is_signed'] = 1;
                $updateData['signed_at'] = $now;
                $updateData['signed_by'] = $this->userId !== '' ? $this->userId : $fallbackVetId;
            }

            DB::table('reproductive_visits')->where('id', $visitId)->update($updateData);

            $reproCase = ReproductiveCase::query()->find($existingVisit->reproductive_case_id);
            if ($reproCase) {
                app(RecalculateReproductiveCaseRollupAction::class)->execute($reproCase);
            }

            return;
        }

        $caseId = $payload['reproductive_case_id'] ?? (string) Str::uuid();
        if (! isset($existingReproductiveCaseIds[$caseId])) {
            $patientId = $payload['patient_id'] ?? (! empty($existingPatientIds) ? (string) array_key_first($existingPatientIds) : (string) DB::table('patients')->value('id'));
            if ($patientId === '' || ! isset($existingPatientIds[$patientId])) {
                $patientId = $patientId ?: (string) Str::uuid();
                $clientId = ! empty($existingClientIds) ? (string) array_key_first($existingClientIds) : (string) DB::table('clients')->value('id');
                if ($clientId === '') {
                    $clientId = (string) Str::uuid();
                    DB::table('clients')->upsert([
                        'id' => $clientId,
                        'client_type' => 'individual',
                        'name' => 'Auto-Registered Client',
                        'phone_primary' => 'N/A',
                        'is_placeholder' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], ['id'], ['updated_at']);
                    $existingClientIds[$clientId] = true;
                }

                DB::table('patients')->upsert([
                    'id' => $patientId,
                    'client_id' => $clientId,
                    'name_or_tag' => 'Auto-Registered Patient',
                    'species' => 'equine',
                    'gender' => 'intact_female',
                    'status' => 'active',
                    'is_placeholder' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], ['id'], ['updated_at']);
                $existingPatientIds[$patientId] = true;
            }

            DB::table('reproductive_cases')->upsert([
                'id' => $caseId,
                'case_number' => 'REP-'.now()->year.'-'.strtoupper(substr(str_replace('-', '', $caseId), 0, 6)),
                'patient_id' => $patientId,
                'attending_vet_id' => $fallbackVetId,
                'cycle_type' => 'breeding_tracking',
                'status' => 'monitoring',
                'is_placeholder' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ], ['id'], ['updated_at']);
            $existingReproductiveCaseIds[$caseId] = true;
        }

        $isSigned = $isSignRequest;
        DB::table('reproductive_visits')->upsert([
            'id' => $visitId,
            'reproductive_case_id' => $caseId,
            'visit_number' => $payload['visit_number'] ?? 1,
            'visit_date' => $payload['visit_date'] ?? $now,
            'vet_id' => $payload['vet_id'] ?? $fallbackVetId,
            'pregnancy_check' => $payload['pregnancy_check'] ?? null,
            'right_ovary' => $payload['right_ovary'] ?? null,
            'left_ovary' => $payload['left_ovary'] ?? null,
            'uterine_edema' => $payload['uterine_edema'] ?? null,
            'cervix' => isset($payload['cervix']) ? (is_array($payload['cervix']) ? json_encode(array_values($payload['cervix'])) : $payload['cervix']) : null,
            'uterine_tone' => $payload['uterine_tone'] ?? null,
            'uterus' => $payload['uterus'] ?? null,
            'insemination_time_advice' => isset($payload['insemination_time_advice'])
                ? (is_array($payload['insemination_time_advice']) ? json_encode(array_values($payload['insemination_time_advice'])) : $payload['insemination_time_advice'])
                : null,
            'medications_notes' => $payload['medications_notes'] ?? null,
            'notes' => $payload['notes'] ?? null,
            'next_visit_date' => $payload['next_visit_date'] ?? null,
            'is_signed' => $isSigned ? 1 : 0,
            'signed_at' => $isSigned ? $now : null,
            'signed_by' => $isSigned ? ($this->userId !== '' ? $this->userId : $fallbackVetId) : null,
            'is_placeholder' => 0,
            'created_at' => $payload['created_at'] ?? $now,
            'updated_at' => $now,
        ], ['id'], ['updated_at']);

        $reproCase = ReproductiveCase::query()->find($caseId);
        if ($reproCase) {
            app(RecalculateReproductiveCaseRollupAction::class)->execute($reproCase);
        }
    }

    /**
     * Ingest dose administration mutation via atomic insert and batch deduction.
     */
    private function applyDoseMutation(string $action, string $doseId, array $payload, string $fallbackVetId): void
    {
        if (! Schema::connection('tenant')->hasTable('dose_administrations')) {
            return;
        }

        $existing = DB::table('dose_administrations')->where('id', $doseId)->first();

        // Strict check: if existing dose belongs to a signed visit or signed reproductive visit, reject modifications, moves, and deletions
        if ($existing && ! empty($existing->visit_id) && Schema::connection('tenant')->hasTable('visits')) {
            $currentVisit = DB::table('visits')->where('id', $existing->visit_id)->first();
            if ($currentVisit && ! empty($currentVisit->is_signed)) {
                throw new \DomainException("Dose administration {$doseId} belongs to a signed and locked visit {$existing->visit_id}. Modifications, moves, and deletions are strictly rejected.");
            }
        }

        if ($existing && ! empty($existing->reproductive_visit_id) && Schema::connection('tenant')->hasTable('reproductive_visits')) {
            $currentReproVisit = DB::table('reproductive_visits')->where('id', $existing->reproductive_visit_id)->first();
            if ($currentReproVisit && ! empty($currentReproVisit->is_signed)) {
                throw new \DomainException("Dose administration {$doseId} belongs to a signed and locked reproductive visit {$existing->reproductive_visit_id}. Modifications, moves, and deletions are strictly rejected.");
            }
        }

        // Strict check: if target visit is signed, reject adding or moving doses into it
        // unless the dose was newly created offline at or before the visit's signed_at timestamp
        $visitId = $payload['visit_id'] ?? null;
        if ($visitId && Schema::connection('tenant')->hasTable('visits')) {
            $targetVisit = DB::table('visits')->where('id', $visitId)->first();
            if ($targetVisit && ! empty($targetVisit->is_signed) && ! $this->isPreSigningOfflineCreation($targetVisit, $action, $existing, $payload, ['administered_at', 'created_at'])) {
                throw new \DomainException("Target visit {$visitId} is signed and locked (is_signed=true). Dose administration cannot be added to or modified in a signed visit.");
            }
        }

        $reproductiveVisitId = $payload['reproductive_visit_id'] ?? null;
        if ($reproductiveVisitId && Schema::connection('tenant')->hasTable('reproductive_visits')) {
            $targetReproVisit = DB::table('reproductive_visits')->where('id', $reproductiveVisitId)->first();
            if ($targetReproVisit && ! empty($targetReproVisit->is_signed) && ! $this->isPreSigningOfflineCreation($targetReproVisit, $action, $existing, $payload, ['administered_at', 'created_at'])) {
                throw new \DomainException("Target reproductive visit {$reproductiveVisitId} is signed and locked (is_signed=true). Dose administration cannot be added to or modified in a signed visit.");
            }
        }

        $incomingUpdatedAt = ! empty($payload['updated_at']) ? Carbon::parse($payload['updated_at']) : null;
        if ($existing && $incomingUpdatedAt && Carbon::parse($existing->updated_at)->isAfter($incomingUpdatedAt)) {
            throw new \InvalidArgumentException('Server dose record is newer than incoming mutation. Mutation ignored under LWW.');
        }

        if ($action === 'delete') {
            DB::table('dose_administrations')->where('id', $doseId)->delete();

            return;
        }

        $now = now();

        $caseId = $payload['case_id'] ?? null;
        $reproductiveCaseId = $payload['reproductive_case_id'] ?? null;
        if (! $reproductiveCaseId && $reproductiveVisitId && Schema::connection('tenant')->hasTable('reproductive_visits')) {
            $reproductiveCaseId = DB::table('reproductive_visits')->where('id', $reproductiveVisitId)->value('reproductive_case_id');
        }
        $patientId = $payload['patient_id'] ?? null;
        if (! $patientId && $caseId) {
            $patientId = DB::table('cases')->where('id', $caseId)->value('patient_id');
        }
        if (! $patientId && $reproductiveCaseId && Schema::connection('tenant')->hasTable('reproductive_cases')) {
            $patientId = DB::table('reproductive_cases')->where('id', $reproductiveCaseId)->value('patient_id');
        }
        $productId = $payload['product_id'] ?? null;
        if (! $existing && (empty($productId) || ! is_string($productId))) {
            throw new \DomainException("Dose administration {$doseId} rejected: inventory product_id is required.");
        }
        $administeredBy = $payload['administered_by_user_id'] ?? $payload['vet_id'] ?? $fallbackVetId;
        $doseAmount = (string) ($payload['dose_amount_base_units'] ?? $payload['dose_amount'] ?? $payload['dose_quantity'] ?? '');
        if ($doseAmount === '') {
            throw new \InvalidArgumentException("Dose administration {$doseId} rejected: dose amount / quantity is required.");
        }
        $route = $payload['route_administered'] ?? null;
        $notes = $payload['clinical_notes'] ?? null;

        if ($existing) {
            // Record already exists; update metadata without re-deducting inventory
            $updateData = [
                'route_administered' => $route,
                'clinical_notes' => $notes,
                'updated_at' => $now,
            ];
            if ($visitId !== null && Schema::connection('tenant')->hasColumn('dose_administrations', 'visit_id')) {
                $updateData['visit_id'] = $visitId;
            }
            if ($reproductiveCaseId !== null && Schema::connection('tenant')->hasColumn('dose_administrations', 'reproductive_case_id')) {
                $updateData['reproductive_case_id'] = $reproductiveCaseId;
            }
            if ($reproductiveVisitId !== null && Schema::connection('tenant')->hasColumn('dose_administrations', 'reproductive_visit_id')) {
                $updateData['reproductive_visit_id'] = $reproductiveVisitId;
            }

            DB::table('dose_administrations')->where('id', $doseId)->update($updateData);

            return;
        }

        $insertData = [
            'id' => $doseId,
            'case_id' => $caseId,
            'patient_id' => $patientId,
            'product_id' => $productId,
            'administered_by_user_id' => $administeredBy,
            'dose_amount_base_units' => $doseAmount,
            'route_administered' => $route,
            'clinical_notes' => $notes,
            'created_at' => $payload['created_at'] ?? $now,
            'updated_at' => $now,
        ];
        if (Schema::connection('tenant')->hasColumn('dose_administrations', 'visit_id')) {
            $insertData['visit_id'] = $visitId;
        }
        if (Schema::connection('tenant')->hasColumn('dose_administrations', 'reproductive_case_id')) {
            $insertData['reproductive_case_id'] = $reproductiveCaseId;
        }
        if (Schema::connection('tenant')->hasColumn('dose_administrations', 'reproductive_visit_id')) {
            $insertData['reproductive_visit_id'] = $reproductiveVisitId;
        }

        DB::table('dose_administrations')->insert($insertData);

        // If product exists, perform batch deduction with allowNegativeBalance: true
        if ($productId) {
            $product = InventoryProduct::find($productId);
            $user = User::find($administeredBy) ?? User::find($fallbackVetId);
            if ($product && $user) {
                $deductionService = app(BatchDeductionService::class);
                $reason = "Offline sync dose administration {$doseId}";
                $deductionService->deduct(
                    product: $product,
                    doseAmountBaseUnits: $doseAmount,
                    actor: $user,
                    movementType: StockMovementType::DoseAdministration,
                    reason: $reason,
                    idempotencyKey: $doseId,
                    allowNegativeBalance: true
                );
            }
        }
    }

    /**
     * Apply offline medication_order mutations (create / discontinue).
     *
     * @param  array<string, mixed>  $payload
     */
    private function applyMedicationOrderMutation(
        string $action,
        string $orderId,
        array $payload,
        string $fallbackVetId,
        ?string $idempotencyKey,
    ): void {
        if (! Schema::connection('tenant')->hasTable('medication_orders')) {
            return;
        }

        $actor = User::query()->find($this->userId) ?? User::query()->find($fallbackVetId);
        if (! $actor instanceof User) {
            throw new \DomainException('Authenticated actor not found for medication order mutation.');
        }

        $normalizedAction = strtolower($action);

        try {
            if (in_array($normalizedAction, ['create', 'upsert', 'update'], true)) {
                if (MedicationOrder::query()->where('id', $orderId)->exists()) {
                    return;
                }

                $caseId = (string) ($payload['case_id'] ?? '');
                $case = ClinicalCase::query()->find($caseId);
                if (! $case instanceof ClinicalCase) {
                    throw new \DomainException("Clinical case [{$caseId}] not found for medication order.");
                }

                $this->assertCanManageCaseMedications($actor, $case);

                $payload['id'] = $orderId;
                app(CreateMedicationOrderAction::class)->execute(
                    case: $case,
                    actor: $actor,
                    data: $payload,
                    idempotencyKey: $idempotencyKey,
                );

                return;
            }

            if ($normalizedAction === 'discontinue') {
                $order = MedicationOrder::query()->with('clinicalCase')->find($orderId);
                if (! $order instanceof MedicationOrder) {
                    throw new \DomainException("Medication order [{$orderId}] not found.");
                }

                if (! $order->clinicalCase instanceof ClinicalCase) {
                    throw new \DomainException("Clinical case for medication order [{$orderId}] not found.");
                }

                $this->assertCanManageCaseMedications($actor, $order->clinicalCase);

                $reason = trim((string) ($payload['reason'] ?? $payload['discontinuation_reason'] ?? 'Discontinued offline'));
                app(DiscontinueMedicationOrderAction::class)->execute($order, $actor, $reason);

                return;
            }
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
            throw new \DomainException((string) $firstMessage, 0, $e);
        } catch (ModelNotFoundException|\ValueError $e) {
            throw new \DomainException($e->getMessage(), 0, $e);
        }

        throw new \InvalidArgumentException("Unsupported medication_order action: {$action}");
    }

    /**
     * Apply offline scheduled_dose mutations (administer / skip).
     *
     * @param  array<string, mixed>  $payload
     */
    private function applyScheduledDoseMutation(
        string $action,
        string $doseId,
        array $payload,
        string $fallbackVetId,
        ?string $idempotencyKey,
    ): void {
        if (! Schema::connection('tenant')->hasTable('scheduled_doses')) {
            return;
        }

        $actor = User::query()->find($this->userId) ?? User::query()->find($fallbackVetId);
        if (! $actor instanceof User) {
            throw new \DomainException('Authenticated actor not found for scheduled dose mutation.');
        }

        $dose = ScheduledDose::query()->with('clinicalCase')->find($doseId);
        if (! $dose instanceof ScheduledDose) {
            throw new \DomainException("Scheduled dose [{$doseId}] not found.");
        }

        if (! $dose->clinicalCase instanceof ClinicalCase) {
            throw new \DomainException("Clinical case for scheduled dose [{$doseId}] not found.");
        }

        $this->assertCanManageCaseMedications($actor, $dose->clinicalCase);

        $normalizedAction = strtolower($action);

        try {
            if ($normalizedAction === 'administer') {
                app(AdministerScheduledDoseAction::class)->execute(
                    scheduledDose: $dose,
                    actor: $actor,
                    data: $payload,
                    idempotencyKey: $idempotencyKey,
                );

                return;
            }

            if ($normalizedAction === 'skip') {
                $reason = trim((string) ($payload['reason'] ?? $payload['skip_reason'] ?? 'Skipped offline'));
                app(SkipScheduledDoseAction::class)->execute($dose, $actor, $reason);

                return;
            }
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
            throw new \DomainException((string) $firstMessage, 0, $e);
        } catch (ModelNotFoundException|\ValueError $e) {
            throw new \DomainException($e->getMessage(), 0, $e);
        }

        throw new \InvalidArgumentException("Unsupported scheduled_dose action: {$action}");
    }

    private function assertCanManageCaseMedications(User $actor, ClinicalCase $case): void
    {
        if (! $actor->hasPermission('clinical.prescribe')) {
            throw new \DomainException('Actor lacks clinical.prescribe permission.');
        }

        if (! $this->canUpdateAnyCase && ! ($this->canUpdateOwnCase && $case->isAssignedTo($actor))) {
            throw new \DomainException('Actor is not authorized to manage medications for this clinical case.');
        }
    }

    /**
     * Apply offline clinic_service mutations (create / update / upsert).
     *
     * @param  array<string, mixed>  $payload
     */
    private function applyClinicServiceMutation(
        string $action,
        string $serviceId,
        array $payload,
        string $fallbackVetId,
    ): void {
        if (! Schema::connection('tenant')->hasTable('clinic_services')) {
            return;
        }

        $actor = User::query()->find($this->userId) ?? User::query()->find($fallbackVetId);
        if (! $actor instanceof User || ! $actor->role->canManageStaff()) {
            throw new \DomainException(__('Actor is not authorized to manage clinic services.'));
        }

        $normalizedAction = strtolower($action);
        try {
            if (in_array($normalizedAction, ['create', 'update', 'upsert'], true)) {
                $existing = ClinicService::query()->find($serviceId);
                if ($existing instanceof ClinicService) {
                    app(UpdateClinicServiceAction::class)->execute($existing, $payload);

                    return;
                }

                $payload['id'] = $serviceId;
                app(CreateClinicServiceAction::class)->execute($payload);

                return;
            }
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
            throw new \DomainException((string) $firstMessage, 0, $e);
        } catch (ModelNotFoundException|\ValueError $e) {
            throw new \DomainException($e->getMessage(), 0, $e);
        }

        throw new \InvalidArgumentException("Unsupported clinic_service action: {$action}");
    }

    /**
     * Apply offline clinical_care_task mutations (create / complete / skip / reschedule / cancel_series).
     *
     * @param  array<string, mixed>  $payload
     */
    private function applyCareTaskMutation(
        string $action,
        string $taskId,
        array $payload,
        string $fallbackVetId,
    ): void {
        if (! Schema::connection('tenant')->hasTable('clinical_care_tasks')) {
            return;
        }

        $actor = User::query()->find($this->userId) ?? User::query()->find($fallbackVetId);
        if (! $actor instanceof User) {
            throw new \DomainException(__('Authenticated actor not found for care task mutation.'));
        }

        $normalizedAction = strtolower($action);

        try {
            if (in_array($normalizedAction, ['create', 'upsert'], true)) {
                if (ClinicalCareTask::query()->where('id', $taskId)->exists()) {
                    return;
                }

                $caseId = (string) ($payload['case_id'] ?? '');
                $case = ClinicalCase::query()->find($caseId);
                if (! $case instanceof ClinicalCase) {
                    throw new \DomainException(__('Clinical case not found for care task.'));
                }

                $this->assertCanManageCareTasks($actor, $case);

                if (empty($payload['task_ids']) || ! is_array($payload['task_ids'])) {
                    $payload['task_ids'] = [$taskId];
                }

                app(CreateCareTasksAction::class)->execute($case, $actor, $payload);

                return;
            }

            $task = ClinicalCareTask::query()->with('clinicalCase')->find($taskId);
            if (! $task instanceof ClinicalCareTask) {
                throw new \DomainException(__('Care task not found.'));
            }

            if (! $task->clinicalCase instanceof ClinicalCase) {
                throw new \DomainException(__('Clinical case for care task not found.'));
            }

            $this->assertCanManageCareTasks($actor, $task->clinicalCase, $task);

            if ($normalizedAction === 'complete') {
                app(CompleteCareTaskAction::class)->execute($task, $actor, $payload);

                return;
            }

            if ($normalizedAction === 'skip') {
                $reason = trim((string) ($payload['reason'] ?? $payload['skip_reason'] ?? 'Skipped offline'));
                app(SkipCareTaskAction::class)->execute($task, $actor, $reason);

                return;
            }

            if ($normalizedAction === 'reschedule') {
                $dueDate = (string) ($payload['due_date'] ?? now()->toDateString());
                $dueTime = isset($payload['due_time']) ? (string) $payload['due_time'] : null;
                app(RescheduleCareTaskAction::class)->execute($task, $dueDate, $dueTime);

                return;
            }

            if ($normalizedAction === 'cancel_series') {
                app(CancelCareTaskSeriesAction::class)->execute($task);

                return;
            }
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
            throw new \DomainException((string) $firstMessage, 0, $e);
        } catch (ModelNotFoundException|\ValueError $e) {
            throw new \DomainException($e->getMessage(), 0, $e);
        }

        throw new \InvalidArgumentException("Unsupported care_task action: {$action}");
    }

    private function assertCanManageCareTasks(User $actor, ClinicalCase $case, ?ClinicalCareTask $task = null): void
    {
        if ($this->canUpdateAnyCase) {
            return;
        }

        if ($this->canUpdateOwnCase && ($case->isAssignedTo($actor) || ($task instanceof ClinicalCareTask && (string) $task->assigned_to_user_id === (string) $actor->id))) {
            return;
        }

        throw new \DomainException(__('Actor is not authorized to manage care tasks for this clinical case.'));
    }

    /**
     * Dispatch committed case assignment and rejected-mutation notifications inside active tenant context.
     *
     * @param  list<array{case_id: string, user_id: string, role: string}>  $pendingCaseAssignments
     * @param  list<array<string, mixed>>  $pendingRejections
     */
    private function dispatchPostSyncNotifications(
        ?User $actor,
        array $pendingCaseAssignments,
        array $pendingRejections
    ): void {
        if (! Schema::connection('tenant')->hasTable('notifications')) {
            return;
        }

        $dispatcher = app(TenantNotificationDispatcher::class);

        if ($pendingCaseAssignments !== []) {
            $caseIds = array_values(array_unique(array_column($pendingCaseAssignments, 'case_id')));
            $userIds = array_values(array_unique(array_column($pendingCaseAssignments, 'user_id')));

            $cases = ClinicalCase::query()->with('patient')->whereIn('id', $caseIds)->get()->keyBy('id');
            $users = User::query()->whereIn('id', $userIds)->get()->keyBy('id');

            $sentKeys = [];
            foreach ($pendingCaseAssignments as $assignment) {
                $dedupeKey = $assignment['case_id'].':'.$assignment['user_id'];
                if (isset($sentKeys[$dedupeKey])) {
                    continue;
                }
                $sentKeys[$dedupeKey] = true;

                $case = $cases->get($assignment['case_id']);
                $recipient = $users->get($assignment['user_id']);
                if (! $case instanceof ClinicalCase || ! $recipient instanceof User) {
                    continue;
                }

                $dispatcher->send(
                    $recipient,
                    new CaseAssignedNotification(
                        caseId: (string) $case->id,
                        caseNumber: (string) $case->case_number,
                        patientName: (string) ($case->patient?->name_or_tag ?? 'Patient'),
                        assignmentRole: $assignment['role'],
                    ),
                );
            }
        }

        if ($pendingRejections !== [] && $actor instanceof User) {
            foreach ($pendingRejections as $rejection) {
                $dispatcher->send(
                    $actor,
                    new SyncMutationRejectedNotification(
                        mutationId: (string) ($rejection['mutation_id'] ?? ''),
                        targetEntityType: (string) ($rejection['entity_type'] ?? 'unknown'),
                        targetEntityId: (string) ($rejection['entity_id'] ?? ''),
                        reason: (string) ($rejection['message'] ?? 'Mutation rejected by server rules.'),
                        batchId: $this->batchId,
                    ),
                );
            }
        }
    }
}
