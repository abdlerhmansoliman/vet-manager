<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Patient\CreatePatientAction;
use App\Actions\Patient\UpdatePatientAction;
use App\Enums\MedicationOrderStatus;
use App\Enums\ScheduledDoseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\CreatePatientRequest;
use App\Http\Requests\Patient\UpdatePatientRequest;
use App\Models\Client;
use App\Models\Patient;
use App\Models\Species;
use App\Services\Media\MediaService;
use App\Services\Tenancy\TenantManager;
use App\Transformers\SalesInvoiceTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenantManager
    ) {}

    /**
     * Display searchable patient registry.
     */
    public function index(Request $request): Response
    {
        $query = Patient::query()->with(['client', 'cases']);

        if ($request->filled('search')) {
            $search = '%'.trim((string) $request->input('search')).'%';
            $query->where(function ($q) use ($search): void {
                $q->where('name_or_tag', 'like', $search)
                    ->orWhere('microchip_number', 'like', $search)
                    ->orWhere('breed', 'like', $search)
                    ->orWhereHas('client', function ($cq) use ($search): void {
                        $cq->where('name', 'like', $search);
                    });
            });
        }

        if ($request->filled('species') && $request->input('species') !== 'all') {
            $query->where('species', (string) $request->input('species'));
        }

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', (string) $request->input('status'));
        }

        $allowedSorts = ['name_or_tag', 'species', 'current_weight_kg', 'status', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'created_at';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $patients = $query->orderBy($sortBy, $sortDir)->paginate(20)->withQueryString();

        $stats = Patient::query()
            ->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN species = 'Canine' THEN 1 ELSE 0 END) as canine")
            ->selectRaw("SUM(CASE WHEN species = 'Feline' THEN 1 ELSE 0 END) as feline")
            ->selectRaw("SUM(CASE WHEN species = 'Equine' THEN 1 ELSE 0 END) as equine")
            ->selectRaw("SUM(CASE WHEN species = 'Bovine' THEN 1 ELSE 0 END) as bovine")
            ->selectRaw("SUM(CASE WHEN species = 'Ovine' THEN 1 ELSE 0 END) as ovine")
            ->first();

        $speciesStats = [
            'total' => (int) ($stats->total ?? 0),
            'canine' => (int) ($stats->canine ?? 0),
            'feline' => (int) ($stats->feline ?? 0),
            'equine' => (int) ($stats->equine ?? 0),
            'bovine' => (int) ($stats->bovine ?? 0),
            'ovine' => (int) ($stats->ovine ?? 0),
            'other' => (int) max(0, (int) ($stats->total ?? 0) - (
                (int) ($stats->canine ?? 0) +
                (int) ($stats->feline ?? 0) +
                (int) ($stats->equine ?? 0) +
                (int) ($stats->bovine ?? 0) +
                (int) ($stats->ovine ?? 0)
            )),
        ];

        $formattedPatients = collect($patients->items())->map(fn (Patient $p): array => [
            'id' => $p->id,
            'name_or_tag' => $p->name_or_tag,
            'species' => $p->species,
            'breed' => $p->breed,
            'gender' => is_object($p->gender) ? $p->gender->value : (string) $p->gender,
            'current_weight_kg' => $p->current_weight_kg,
            'microchip_number' => $p->microchip_number,
            'ear_tag_id' => $p->ear_tag_id,
            'status' => is_object($p->status) ? $p->status->value : (string) $p->status,
            'allergies' => $p->allergies ?? [],
            'client' => $p->client ? [
                'id' => $p->client->id,
                'name' => $p->client->name,
                'client_type' => $p->client->client_type,
            ] : null,
            'cases_count' => $p->cases->count(),
        ])->all();

        return Inertia::render('Patients/Index', [
            'patients' => $formattedPatients,
            'pagination' => [
                'links' => $patients->linkCollection()->toArray(),
                'current_page' => $patients->currentPage(),
                'last_page' => $patients->lastPage(),
                'total' => $patients->total(),
            ],
            'species_stats' => $speciesStats,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'species' => (string) $request->input('species', ''),
                'status' => (string) $request->input('status', ''),
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
        ]);
    }

    /**
     * Show registration form for a new patient.
     */
    public function create(Request $request): Response
    {
        $clients = Client::query()
            ->orderBy('name')
            ->get(['id', 'name', 'phone_primary', 'client_type', 'contact_person']);

        return Inertia::render('Patients/Create', [
            'clients' => $clients,
            'preselectedClientId' => (string) $request->query('client_id', ''),
            'speciesOptions' => $this->activeSpeciesOptions(),
        ]);
    }

    /**
     * Store newly registered patient in tenant database.
     */
    public function store(CreatePatientRequest $request, CreatePatientAction $action): RedirectResponse
    {
        $patient = $action->execute($request->toDTO());

        return redirect()->route('portal.patients.show', $patient->id)->with(
            'success',
            __('Patient :name registered successfully.', ['name' => $patient->name_or_tag])
        );
    }

    /**
     * Level 1: Patient Profile Screen.
     * Strictly displays Clinical Cases ONLY (zero visits, zero SOAP, zero media).
     */
    public function show(Patient $patient, MediaService $mediaService): Response
    {
        $patient->load([
            'client',
            'cases' => fn ($q) => $q->withCount([
                'visits',
                'scheduledDoses as pending_scheduled_doses_count' => fn ($sq) => $sq
                    ->where('status', ScheduledDoseStatus::Pending->value)
                    ->whereHas('medicationOrder', fn ($oq) => $oq->where('status', MedicationOrderStatus::Active->value)),
                'scheduledDoses as overdue_scheduled_doses_count' => fn ($sq) => $sq
                    ->where('status', ScheduledDoseStatus::Pending->value)
                    ->where('scheduled_at', '<', now())
                    ->whereHas('medicationOrder', fn ($oq) => $oq->where('status', MedicationOrderStatus::Active->value)),
            ])->with(['primaryVeterinarian', 'diagnoses'])->latest(),
        ]);

        $identificationForms = $mediaService->getImagesForModel($patient)
            ->where('category', 'identification_form')
            ->values();

        $canShowReproductive = $patient->isFemale();
        $reproductiveCases = $canShowReproductive
            ? $patient->reproductiveCases()->withCount('visits')->with('attendingVet')->latest()->get()
            : collect();

        return Inertia::render('Patients/Show', [
            'patient' => $patient,
            'cases' => $patient->cases,
            'reproductiveCases' => $reproductiveCases,
            'canShowReproductive' => $canShowReproductive,
            'currentCareSetting' => $patient->currentCareSetting(),
            'identificationForms' => $identificationForms,
            'salesInvoices' => SalesInvoiceTransformer::items(
                $patient->salesInvoices()->with(['client', 'patient', 'clinicalCase'])->withCount('items')->get()
            ),
            'canManageBilling' => request()->user('web')?->hasPermission('billing.manage') ?? false,
        ]);
    }

    /**
     * Upload a Horse Identification Form image directly to the Level 1 Patient Profile.
     */
    public function uploadIdentificationForm(Patient $patient, Request $request, MediaService $mediaService): RedirectResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'file', 'image', 'max:10240'],
            'title' => ['nullable', 'string', 'max:191'],
        ]);

        $mediaService->uploadForModel(
            model: $patient,
            file: $request->file('image'),
            title: $validated['title'] ?? __('Horse Identification Form'),
            category: 'identification_form',
            errorKey: 'image'
        );

        return back()->with('success', __('Identification form uploaded successfully.'));
    }

    /**
     * Show form to edit patient demographics and medical alert information.
     */
    public function edit(Patient $patient): Response
    {
        $clients = Client::query()
            ->orderBy('name')
            ->get(['id', 'name', 'phone_primary', 'client_type', 'contact_person']);

        return Inertia::render('Patients/Edit', [
            'patient' => $patient->load('client'),
            'clients' => $clients,
            'speciesOptions' => $this->activeSpeciesOptions(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function activeSpeciesOptions(): array
    {
        $species = Species::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        if ($species === []) {
            return ['Canine', 'Feline', 'Equine', 'Bovine', 'Ovine', 'Caprine', 'Avian', 'Exotic'];
        }

        return $species;
    }

    /**
     * Update patient demographics, weight, microchip, high-risk allergies.
     */
    public function update(Patient $patient, UpdatePatientRequest $request, UpdatePatientAction $action): RedirectResponse
    {
        $updated = $action->execute($patient, $request->toDTO());

        return redirect()->route('portal.patients.show', $updated->id)->with(
            'success',
            __('Patient record updated successfully.')
        );
    }
}
