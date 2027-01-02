<?php

declare(strict_types=1);

namespace App\Services\Cases;

use App\Models\ClinicalCase;
use App\Models\ClinicalProgressNote;
use App\Models\DoseAdministration;
use App\Models\Image;
use App\Models\Visit;
use App\Services\Media\MediaService;
use Illuminate\Support\Collection;

class CaseSummaryService
{
    public function __construct(
        private readonly MediaService $mediaService
    ) {}

    /**
     * Aggregate the complete, unmerged clinical case summary for Web, API, and PDF.
     *
     * @return array{
     *     case: array<string, mixed>,
     *     patient: array<string, mixed>,
     *     client: array<string, mixed>|null,
     *     vitals_flowsheet: array{
     *         columns: list<array<string, mixed>>,
     *         metrics: list<array{key: string, label: string, unit: string}>
     *     },
     *     medications_log: list<array<string, mixed>>,
     *     media_timeline: list<array<string, mixed>>,
     *     visits_timeline: list<array<string, mixed>>
     * }
     */
    public function build(ClinicalCase $case, bool $includePdfDataUri = false): array
    {
        $case->load([
            'patient.client',
            'primaryVeterinarian:id,name,role',
            'assignedVeterinarians:id,name,role',
            'diagnoses',
            'visits' => function ($query): void {
                $query->reorder('visit_date', 'asc')
                    ->orderBy('created_at', 'asc')
                    ->with([
                        'progressNotes' => function ($noteQuery): void {
                            $noteQuery->reorder('created_at', 'asc')
                                ->with('veterinarian:id,name,role');
                        },
                        'doseAdministrations' => function ($doseQuery): void {
                            $doseQuery->reorder('created_at', 'asc')
                                ->with([
                                    'product:id,name,base_unit',
                                    'administeredBy:id,name',
                                ]);
                        },
                    ]);
            },
            'progressNotes' => function ($noteQuery): void {
                $noteQuery->whereNull('visit_id')
                    ->reorder('created_at', 'asc')
                    ->with('veterinarian:id,name,role');
            },
            'doseAdministrations' => function ($doseQuery): void {
                $doseQuery->whereNull('visit_id')
                    ->reorder('created_at', 'asc')
                    ->with([
                        'product:id,name,base_unit',
                        'administeredBy:id,name',
                    ]);
            },
        ]);

        abort_if(! $case->patient, 422, 'Case has no linked patient record.');

        $patient = $case->patient;
        $client = $patient->client;

        // Fetch all case, visit, and progress-note images in ONE single bulk query (zero N+1)
        $imagesByOwner = $this->loadImagesInBulk($case, $includePdfDataUri);

        $flowsheetColumns = [];
        $medicationsLog = [];
        $mediaTimeline = [];
        $visitsTimeline = [];

        foreach ($case->visits as $visit) {
            /** @var Visit $visit */
            $visitImages = $this->resolveVisitImages($visit, $imagesByOwner);
            $visitDateIso = $visit->visit_date?->toIso8601String();

            // 1. Vitals Flowsheet Columns (every check preserved without merging)
            if ($visit->progressNotes->isEmpty()) {
                $flowsheetColumns[] = [
                    'column_key' => $visit->id,
                    'visit_id' => $visit->id,
                    'note_id' => null,
                    'visit_title' => $visit->title,
                    'visit_type' => $visit->visit_type,
                    'recorded_at' => $visitDateIso,
                    'vet_name' => $case->primaryVeterinarian?->name,
                    'vitals' => [
                        'temperature_c' => null,
                        'heart_rate_bpm' => null,
                        'respiratory_rate' => null,
                        'blood_pressure' => null,
                        'weight_kg' => null,
                        'mucous_membrane' => null,
                        'crt_seconds' => null,
                        'body_condition_score' => null,
                        'general_attitude' => null,
                        'appetite' => null,
                    ],
                ];
            } else {
                foreach ($visit->progressNotes as $note) {
                    /** @var ClinicalProgressNote $note */
                    $flowsheetColumns[] = $this->formatNoteFlowsheetColumn(
                        note: $note,
                        visitId: $visit->id,
                        visitTitle: $visit->title,
                        visitType: (string) $visit->visit_type,
                        fallbackDateIso: $visitDateIso,
                        fallbackVetName: $case->primaryVeterinarian?->name
                    );
                }
            }

            // 2. Medications & Dose Administrations Log
            foreach ($visit->doseAdministrations as $dose) {
                /** @var DoseAdministration $dose */
                $medicationsLog[] = $this->formatMedicationEntry(
                    dose: $dose,
                    visitId: $visit->id,
                    visitTitle: $visit->title,
                    visitDateIso: $visitDateIso
                );
            }

            // 3. Media Timeline
            foreach ($visitImages as $image) {
                /** @var Image $image */
                $mediaTimeline[] = $this->formatMediaEntry(
                    image: $image,
                    visitId: $visit->id,
                    visitTitle: $visit->title,
                    visitDateIso: $visitDateIso
                );
            }

            // 4. Chronological Visits Log
            $noteVetNames = $visit->progressNotes
                ->map(fn (ClinicalProgressNote $note): ?string => $note->veterinarian?->name)
                ->filter()
                ->unique()
                ->values()
                ->all();

            $visitsTimeline[] = [
                'id' => $visit->id,
                'title' => $visit->title,
                'visit_type' => $visit->visit_type,
                'status' => $visit->status,
                'is_signed' => (bool) $visit->is_signed,
                'signed_at' => $visit->signed_at?->toIso8601String(),
                'reason_for_visit' => $visit->reason_for_visit,
                'visit_date' => $visitDateIso,
                'veterinarians' => $noteVetNames !== [] ? $noteVetNames : array_values(array_filter([$case->primaryVeterinarian?->name])),
                'progress_notes' => $visit->progressNotes->map(fn (ClinicalProgressNote $note): array => $this->formatProgressNote($note))->values()->all(),
                'dose_administrations' => $visit->doseAdministrations->map(fn (DoseAdministration $dose): array => [
                    'id' => $dose->id,
                    'product_name' => $dose->product?->name ?? __('Unknown Medication'),
                    'dose_amount' => (string) $dose->dose_amount_base_units,
                    'base_unit' => $dose->product?->base_unit?->value ?? '',
                    'route' => $dose->route_administered,
                    'administered_by' => $dose->administeredBy?->name,
                    'clinical_notes' => $dose->clinical_notes,
                    'administered_at' => $dose->created_at?->toIso8601String(),
                ])->values()->all(),
                'images' => $visitImages->map(fn (Image $image): array => [
                    'id' => $image->id,
                    'title' => $image->title,
                    'url' => $image->url,
                    'mime_type' => $image->mime_type,
                    'pdf_data_uri' => $image->getAttribute('pdf_data_uri'),
                ])->values()->all(),
            ];
        }

        // Include any legacy/unlinked case-level progress notes (visit_id === null)
        $caseRecordLabel = __('General Case Check');
        foreach ($case->progressNotes as $unlinkedNote) {
            /** @var ClinicalProgressNote $unlinkedNote */
            $flowsheetColumns[] = $this->formatNoteFlowsheetColumn(
                note: $unlinkedNote,
                visitId: null,
                visitTitle: $caseRecordLabel,
                visitType: 'case_note',
                fallbackDateIso: $case->admitted_at?->toIso8601String(),
                fallbackVetName: $case->primaryVeterinarian?->name
            );

            $noteImages = $imagesByOwner['note'][(string) $unlinkedNote->id] ?? collect();
            foreach ($noteImages as $image) {
                $mediaTimeline[] = $this->formatMediaEntry(
                    image: $image,
                    visitId: null,
                    visitTitle: $caseRecordLabel,
                    visitDateIso: $unlinkedNote->created_at?->toIso8601String()
                );
            }
        }

        // Include any legacy/unlinked case-level dose administrations (visit_id === null)
        foreach ($case->doseAdministrations as $unlinkedDose) {
            /** @var DoseAdministration $unlinkedDose */
            $medicationsLog[] = $this->formatMedicationEntry(
                dose: $unlinkedDose,
                visitId: null,
                visitTitle: $caseRecordLabel,
                visitDateIso: $unlinkedDose->created_at?->toIso8601String()
            );
        }

        // Include any direct case-level images
        $caseImages = $imagesByOwner['case'][(string) $case->id] ?? collect();
        foreach ($caseImages as $image) {
            $mediaTimeline[] = $this->formatMediaEntry(
                image: $image,
                visitId: null,
                visitTitle: $caseRecordLabel,
                visitDateIso: $image->created_at?->toIso8601String()
            );
        }

        // Preserve strict ascending chronological order across visits and any unlinked records
        usort($flowsheetColumns, fn (array $a, array $b): int => strcmp((string) ($a['recorded_at'] ?? ''), (string) ($b['recorded_at'] ?? '')));
        usort($medicationsLog, fn (array $a, array $b): int => strcmp((string) ($a['administered_at'] ?? ''), (string) ($b['administered_at'] ?? '')));
        usort($mediaTimeline, fn (array $a, array $b): int => strcmp((string) ($a['created_at'] ?? $a['visit_date'] ?? ''), (string) ($b['created_at'] ?? $b['visit_date'] ?? '')));

        return [
            'case' => [
                'id' => $case->id,
                'case_number' => $case->case_number,
                'case_type' => $case->case_type?->value ?? (string) $case->case_type,
                'status' => $case->status?->value ?? (string) $case->status,
                'priority' => $case->priority?->value ?? (string) $case->priority,
                'chief_complaint' => $case->chief_complaint,
                'provisional_diagnosis' => $case->provisional_diagnosis,
                'final_diagnosis' => $case->final_diagnosis,
                'notes' => $case->notes,
                'admitted_at' => $case->admitted_at?->toIso8601String(),
                'discharged_at' => $case->discharged_at?->toIso8601String(),
                'primary_veterinarian' => $case->primaryVeterinarian?->name,
                'assigned_veterinarians' => $case->assignedVeterinarians->pluck('name')->values()->all(),
                'diagnoses' => $case->diagnoses->map(fn ($d): array => [
                    'id' => $d->id,
                    'diagnosis_name' => $d->diagnosis ?? $d->diagnosis_name,
                    'status' => $d->status?->value ?? (string) $d->status,
                ])->values()->all(),
            ],
            'patient' => [
                'id' => $patient->id,
                'name_or_tag' => $patient->name_or_tag,
                'species' => $patient->species,
                'breed' => $patient->breed,
                'gender' => $patient->gender?->value ?? (string) $patient->gender,
                'age' => $patient->age,
                'current_weight_kg' => $patient->current_weight_kg,
                'microchip_number' => $patient->microchip_number,
                'ear_tag_id' => $patient->ear_tag_id,
                'high_risk_allergies' => $patient->high_risk_allergies ?? [],
            ],
            'client' => $client ? [
                'id' => $client->id,
                'name' => $client->name,
                'phone' => $client->phone,
            ] : null,
            'vitals_flowsheet' => [
                'columns' => $flowsheetColumns,
                'metrics' => [
                    ['key' => 'temperature_c', 'label' => 'Temperature', 'unit' => '°C'],
                    ['key' => 'heart_rate_bpm', 'label' => 'Heart Rate', 'unit' => 'bpm'],
                    ['key' => 'respiratory_rate', 'label' => 'Respiratory Rate', 'unit' => 'rpm'],
                    ['key' => 'blood_pressure', 'label' => 'Blood Pressure', 'unit' => 'mmHg'],
                    ['key' => 'weight_kg', 'label' => 'Weight', 'unit' => 'kg'],
                    ['key' => 'mucous_membrane', 'label' => 'Mucous Membrane', 'unit' => ''],
                    ['key' => 'crt_seconds', 'label' => 'CRT', 'unit' => 'sec'],
                    ['key' => 'body_condition_score', 'label' => 'BCS', 'unit' => '/9'],
                    ['key' => 'general_attitude', 'label' => 'General Attitude', 'unit' => ''],
                    ['key' => 'appetite', 'label' => 'Appetite', 'unit' => ''],
                ],
            ],
            'medications_log' => $medicationsLog,
            'media_timeline' => $mediaTimeline,
            'visits_timeline' => $visitsTimeline,
        ];
    }

    /**
     * Fetch all images for the case, all visits, and all progress notes in a single bulk SQL query.
     *
     * @return array{
     *     case: array<string, Collection<int, Image>>,
     *     visit: array<string, Collection<int, Image>>,
     *     note: array<string, Collection<int, Image>>
     * }
     */
    private function loadImagesInBulk(ClinicalCase $case, bool $includePdfDataUri): array
    {
        $visitIds = $case->visits->pluck('id')->map(fn ($id): string => (string) $id)->values()->all();
        $noteIds = $case->visits
            ->flatMap(fn (Visit $visit) => $visit->progressNotes->pluck('id'))
            ->merge($case->progressNotes->pluck('id'))
            ->map(fn ($id): string => (string) $id)
            ->unique()
            ->values()
            ->all();

        $caseTypes = ['cases', ClinicalCase::class];
        $visitTypes = ['visits', Visit::class];
        $noteTypes = ['clinicalprogressnotes', ClinicalProgressNote::class];

        $images = Image::query()
            ->where(function ($query) use ($case, $visitIds, $noteIds, $caseTypes, $visitTypes, $noteTypes): void {
                $query->where(function ($q) use ($case, $caseTypes): void {
                    $q->whereIn('imageable_type', $caseTypes)
                        ->where('imageable_id', (string) $case->id);
                });

                if ($visitIds !== []) {
                    $query->orWhere(function ($q) use ($visitIds, $visitTypes): void {
                        $q->whereIn('imageable_type', $visitTypes)
                            ->whereIn('imageable_id', $visitIds);
                    });
                }

                if ($noteIds !== []) {
                    $query->orWhere(function ($q) use ($noteIds, $noteTypes): void {
                        $q->whereIn('imageable_type', $noteTypes)
                            ->whereIn('imageable_id', $noteIds);
                    });
                }
            })
            ->orderBy('created_at', 'asc')
            ->get();

        if ($includePdfDataUri) {
            $images->each(function (Image $image): void {
                $image->setAttribute('pdf_data_uri', $this->mediaService->toDataUri($image));
            });
        }

        $grouped = ['case' => [], 'visit' => [], 'note' => []];

        foreach ($images as $image) {
            /** @var Image $image */
            $ownerKey = match (true) {
                in_array($image->imageable_type, $caseTypes, true) => 'case',
                in_array($image->imageable_type, $visitTypes, true) => 'visit',
                default => 'note',
            };
            $ownerId = (string) $image->imageable_id;
            $grouped[$ownerKey][$ownerId] ??= collect();
            $grouped[$ownerKey][$ownerId]->push($image);
        }

        return $grouped;
    }

    /**
     * Resolve all images belonging to a visit or any of its progress notes from the preloaded map.
     *
     * @param  array{
     *     case: array<string, Collection<int, Image>>,
     *     visit: array<string, Collection<int, Image>>,
     *     note: array<string, Collection<int, Image>>
     * }  $imagesByOwner
     * @return Collection<int, Image>
     */
    private function resolveVisitImages(Visit $visit, array $imagesByOwner): Collection
    {
        $images = ($imagesByOwner['visit'][(string) $visit->id] ?? collect())->values();

        foreach ($visit->progressNotes as $note) {
            $noteImages = $imagesByOwner['note'][(string) $note->id] ?? null;
            if ($noteImages !== null) {
                $images = $images->merge($noteImages);
            }
        }

        return $images->unique('id')->sortBy('created_at')->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatNoteFlowsheetColumn(
        ClinicalProgressNote $note,
        ?string $visitId,
        string $visitTitle,
        string $visitType,
        ?string $fallbackDateIso,
        ?string $fallbackVetName
    ): array {
        $bp = null;
        if ($note->systolic_bp !== null || $note->diastolic_bp !== null) {
            $bp = ($note->systolic_bp ?? '—').'/'.($note->diastolic_bp ?? '—');
        }

        return [
            'column_key' => ($visitId ?? 'case').'_'.$note->id,
            'visit_id' => $visitId,
            'note_id' => $note->id,
            'visit_title' => $visitTitle,
            'visit_type' => $visitType,
            'recorded_at' => ($note->created_at?->toIso8601String()) ?? $fallbackDateIso,
            'vet_name' => $note->veterinarian?->name ?? $fallbackVetName,
            'vitals' => [
                'temperature_c' => $note->temperature_c !== null ? (string) $note->temperature_c : null,
                'heart_rate_bpm' => $note->heart_rate_bpm,
                'respiratory_rate' => $note->respiratory_rate,
                'blood_pressure' => $bp,
                'weight_kg' => $note->weight_kg !== null ? (string) $note->weight_kg : null,
                'mucous_membrane' => $note->mucous_membrane,
                'crt_seconds' => $note->crt_seconds !== null ? (string) $note->crt_seconds : null,
                'body_condition_score' => $note->body_condition_score,
                'general_attitude' => $note->general_attitude,
                'appetite' => $note->appetite,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMedicationEntry(
        DoseAdministration $dose,
        ?string $visitId,
        string $visitTitle,
        ?string $visitDateIso
    ): array {
        return [
            'id' => $dose->id,
            'visit_id' => $visitId,
            'visit_title' => $visitTitle,
            'visit_date' => $visitDateIso,
            'product_id' => $dose->product_id,
            'product_name' => $dose->product?->name ?? __('Unknown Medication'),
            'dose_amount' => (string) $dose->dose_amount_base_units,
            'base_unit' => $dose->product?->base_unit?->value ?? '',
            'route' => $dose->route_administered,
            'administered_by' => $dose->administeredBy?->name,
            'clinical_notes' => $dose->clinical_notes,
            'administered_at' => ($dose->created_at?->toIso8601String()) ?? $visitDateIso,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMediaEntry(
        Image $image,
        ?string $visitId,
        string $visitTitle,
        ?string $visitDateIso
    ): array {
        return [
            'id' => $image->id,
            'visit_id' => $visitId,
            'visit_title' => $visitTitle,
            'visit_date' => $visitDateIso,
            'title' => $image->title,
            'url' => $image->url,
            'mime_type' => $image->mime_type,
            'created_at' => $image->created_at?->toIso8601String(),
            'pdf_data_uri' => $image->getAttribute('pdf_data_uri'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProgressNote(ClinicalProgressNote $note): array
    {
        return [
            'id' => $note->id,
            'vet_name' => $note->veterinarian?->name,
            'temperature_c' => $note->temperature_c !== null ? (string) $note->temperature_c : null,
            'heart_rate_bpm' => $note->heart_rate_bpm,
            'respiratory_rate' => $note->respiratory_rate,
            'systolic_bp' => $note->systolic_bp,
            'diastolic_bp' => $note->diastolic_bp,
            'mucous_membrane' => $note->mucous_membrane,
            'crt_seconds' => $note->crt_seconds !== null ? (string) $note->crt_seconds : null,
            'body_condition_score' => $note->body_condition_score,
            'pain_score' => $note->pain_score,
            'general_attitude' => $note->general_attitude,
            'appetite' => $note->appetite,
            'exam_findings' => $note->exam_findings,
            'weight_kg' => $note->weight_kg !== null ? (string) $note->weight_kg : null,
            'subjective_notes' => $note->subjective_notes,
            'objective_notes' => $note->objective_notes,
            'assessment_notes' => $note->assessment_notes,
            'plan_notes' => $note->plan_notes,
            'is_signed' => (bool) $note->is_signed,
            'created_at' => $note->created_at?->toIso8601String(),
        ];
    }
}
