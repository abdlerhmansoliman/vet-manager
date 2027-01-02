<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Billing\GetUnbilledCaseItemsAction;
use App\Actions\Cases\OpenCaseAction;
use App\Actions\Cases\UpdateCaseAction;
use App\Enums\MedicationOrderStatus;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cases\OpenCaseRequest;
use App\Http\Requests\Cases\UpdateCaseRequest;
use App\Models\ClinicalCase;
use App\Models\ClinicService;
use App\Models\DoseAdministration;
use App\Models\InventoryProduct;
use App\Models\MedicationOrder;
use App\Models\Patient;
use App\Models\User;
use App\Services\Cases\CaseSummaryService;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use App\Transformers\ClinicalCareTaskTransformer;
use App\Transformers\ClinicServiceTransformer;
use App\Transformers\MedicationOrderTransformer;
use App\Transformers\SalesInvoiceTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClinicalCaseController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenantManager
    ) {}

    /**
     * Show form to open a new clinical case under a patient.
     */
    public function create(Request $request): Response|RedirectResponse
    {
        $patientId = (string) $request->input('patient_id');
        $patient = Patient::query()->with('client')->find($patientId);

        if (! $patient instanceof Patient) {
            return redirect()->route('portal.patients.index')->withErrors([
                'patient' => __('Please select a patient before opening a case.'),
            ]);
        }

        $vets = User::query()
            ->where('is_active', true)
            ->whereIn('role', [StaffRole::Owner, StaffRole::Doctor, StaffRole::HeadVet, StaffRole::FieldDoctor])
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        return Inertia::render('Cases/Create', [
            'patient' => $patient,
            'vets' => $vets,
            'canAssignDoctor' => $request->user()?->hasPermission('cases.assign_doctor') ?? false,
            'priorities' => ['routine', 'urgent', 'emergency_critical'],
            'caseTypes' => ['outpatient', 'inpatient', 'field_farm_visit'],
        ]);
    }

    /**
     * Store new clinical case in tenant database.
     */
    public function store(OpenCaseRequest $request, OpenCaseAction $action): RedirectResponse
    {
        $case = $action->execute($request->toDTO(), $request->user('web'));
        $case->loadMissing('patient');

        return redirect()->route('portal.cases.show', $case->id)->with(
            'success',
            __('Clinical Case :number opened for :patient.', [
                'number' => $case->case_number,
                'patient' => $case->patient?->name_or_tag ?? 'Patient',
            ])
        );
    }

    /**
     * Level 2: Case Detail Screen.
     * Problem umbrella. Displays case details and timeline of visits as compact VisitCard tiles.
     * Strictly ZERO media galleries allowed here!
     */
    public function show(Request $request, ClinicalCase $case): Response
    {
        $case->load([
            'patient.client',
            'primaryVeterinarian',
            'assignedVeterinarians:id,name,role',
            'diagnoses',
            'visits' => fn ($q) => $q->withCount('progressNotes')->orderByDesc('visit_date'),
            'medicationOrders' => fn ($q) => $q->with([
                'clinicalCase',
                'product',
                'prescribedBy',
                'discontinuedBy',
                'scheduledDoses.administeredBy',
                'scheduledDoses.skippedBy',
                'scheduledDoses.doseAdministration.visit:id,title',
            ])->orderByDesc('created_at'),
            'careTasks' => fn ($q) => $q->with([
                'clinicalCase.patient',
                'service',
                'assignedTo:id,name',
                'completedBy:id,name',
                'skippedBy:id,name',
                'linkedVisit:id,title',
            ])->orderBy('due_date')->orderBy('due_time'),
        ]);

        $user = $request->user();
        $isAssigned = $case->isAssignedTo($user);
        $canEditCase = ($user?->hasPermission('cases.update_any') ?? false)
            || (($user?->hasPermission('cases.update_own') ?? false) && $isAssigned);
        $canCreateVisit = ($user?->hasPermission('visits.create_any') ?? false)
            || (($user?->hasPermission('visits.create_own') ?? false) && $isAssigned);
        $canPrescribeMedication = ($user?->hasPermission('clinical.prescribe') ?? false) && $canEditCase;

        $activePatientMedications = MedicationOrder::query()
            ->where('patient_id', $case->patient_id)
            ->where('status', MedicationOrderStatus::Active)
            ->whereHas('clinicalCase')
            ->with(['clinicalCase', 'product', 'prescribedBy', 'scheduledDoses'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (MedicationOrder $order) use ($case): array {
                $payload = MedicationOrderTransformer::item($order);
                $payload['is_current_case'] = (string) $order->case_id === (string) $case->id;

                return $payload;
            })
            ->values()
            ->all();

        $pharmacyProducts = InventoryProduct::query()
            ->with('batches')
            ->orderBy('name')
            ->get()
            ->filter(fn (InventoryProduct $p): bool => (float) $p->calculateTotalStock() > 0)
            ->map(fn (InventoryProduct $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'base_unit' => is_object($p->base_unit) ? $p->base_unit->value : (string) $p->base_unit,
                'total_stock' => $p->calculateTotalStock(),
            ])
            ->values();

        $clinicServices = ClinicService::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $clinicStaff = User::query()
            ->where('is_active', true)
            ->whereIn('role', [StaffRole::Owner->value, StaffRole::HeadVet->value, StaffRole::Doctor->value, StaffRole::FieldDoctor->value])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $u): array => ['id' => (string) $u->id, 'name' => $u->name])
            ->values()
            ->all();

        $singleDoses = DoseAdministration::query()
            ->with(['product', 'administeredBy', 'visit:id,title'])
            ->where('case_id', $case->id)
            ->whereNotIn('id', function ($q) use ($case): void {
                $q->select('dose_administration_id')
                    ->from('scheduled_doses')
                    ->where('case_id', $case->id)
                    ->whereNotNull('dose_administration_id');
            })
            ->latest()
            ->get()
            ->map(fn (DoseAdministration $d): array => [
                'id' => (string) $d->id,
                'product_name' => $d->product?->name,
                'base_unit' => $d->product?->base_unit?->value ?? (string) ($d->product?->base_unit ?? ''),
                'dose_amount_base_units' => (string) $d->dose_amount_base_units,
                'route_administered' => $d->route_administered,
                'clinical_notes' => $d->clinical_notes,
                'visit_id' => $d->visit_id ? (string) $d->visit_id : null,
                'visit_title' => $d->visit?->title,
                'administered_by_name' => $d->administeredBy?->name,
                'created_at' => $d->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $requestedTab = (string) $request->query('tab', 'visits');
        $initialTab = in_array($requestedTab, ['visits', 'medications', 'care_plan'], true)
            ? $requestedTab
            : 'visits';

        return Inertia::render('Cases/Show', [
            'case' => $case,
            'patient' => $case->patient,
            'visits' => $case->visits,
            'diagnoses' => $case->diagnoses,
            'medicationOrders' => MedicationOrderTransformer::items($case->medicationOrders),
            'singleDoses' => $singleDoses,
            'careTasks' => ClinicalCareTaskTransformer::items($case->careTasks),
            'clinicServices' => ClinicServiceTransformer::items($clinicServices),
            'clinicStaff' => $clinicStaff,
            'unbilledItemsCount' => app(GetUnbilledCaseItemsAction::class)->countForClinicalCase((string) $case->id),
            'salesInvoices' => SalesInvoiceTransformer::items($case->salesInvoices()->with(['client', 'patient'])->withCount('items')->get()),
            'canManageBilling' => $user?->hasPermission('billing.manage') ?? false,
            'currency' => app(ClinicSettings::class)->currency,
            'activePatientMedications' => $activePatientMedications,
            'products' => $pharmacyProducts,
            'canEditCase' => $canEditCase,
            'canCreateVisit' => $canCreateVisit,
            'canPrescribeMedication' => $canPrescribeMedication,
            'canAssignDoctor' => $user?->hasPermission('cases.assign_doctor') ?? false,
            'initialTab' => $initialTab,
        ]);
    }

    /**
     * Show form to edit case details, priority, and diagnoses.
     */
    public function edit(Request $request, ClinicalCase $case): Response
    {
        $case->load(['patient', 'primaryVeterinarian', 'assignedVeterinarians:id,name,role']);

        $vets = User::query()
            ->where('is_active', true)
            ->whereIn('role', [StaffRole::Owner, StaffRole::Doctor, StaffRole::HeadVet, StaffRole::FieldDoctor])
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        return Inertia::render('Cases/Edit', [
            'case' => $case,
            'patient' => $case->patient,
            'vets' => $vets,
            'canAssignDoctor' => $request->user()?->hasPermission('cases.assign_doctor') ?? false,
            'priorities' => ['routine', 'urgent', 'emergency_critical'],
            'caseTypes' => ['outpatient', 'inpatient', 'field_farm_visit'],
            'statuses' => ['open', 'under_observation', 'critical_care', 'discharged', 'closed'],
        ]);
    }

    /**
     * Update case details, diagnoses, triage priority, and status.
     */
    public function update(ClinicalCase $case, UpdateCaseRequest $request, UpdateCaseAction $action): RedirectResponse
    {
        $updated = $action->execute($case, $request->toDTO(), $request->user('web'));

        return redirect()->route('portal.cases.show', $updated->id)->with(
            'success',
            __('Clinical Case :number updated successfully.', ['number' => $updated->case_number])
        );
    }

    /**
     * Full Case Flowsheet & Complete Summary Page.
     */
    public function summary(ClinicalCase $case, CaseSummaryService $summaryService): Response
    {
        return Inertia::render('Cases/Summary', [
            'summary' => $summaryService->build($case),
        ]);
    }
}
