<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Reproductive\AdministerReproductiveDoseAction;
use App\Actions\Reproductive\CreateReproductiveCaseAction;
use App\Actions\Reproductive\CreateReproductiveVisitAction;
use App\Actions\Reproductive\DeleteReproductiveCaseAction;
use App\Actions\Reproductive\DeleteReproductiveVisitAction;
use App\Actions\Reproductive\SignReproductiveVisitAction;
use App\Actions\Reproductive\UpdateReproductiveCaseAction;
use App\Actions\Reproductive\UpdateReproductiveVisitAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reproductive\AdministerReproductiveDoseRequest;
use App\Http\Requests\Reproductive\CreateReproductiveCaseRequest;
use App\Http\Requests\Reproductive\CreateReproductiveVisitRequest;
use App\Http\Requests\Reproductive\UpdateReproductiveCaseRequest;
use App\Http\Requests\Reproductive\UpdateReproductiveVisitRequest;
use App\Http\Requests\Reproductive\UploadReproductiveUltrasoundRequest;
use App\Models\Image;
use App\Models\InventoryProduct;
use App\Models\Patient;
use App\Models\ReproductiveCase;
use App\Models\ReproductiveVisit;
use App\Models\User;
use App\Services\Media\MediaService;
use App\Services\Reproductive\ReproductiveCaseQueryService;
use App\Transformers\ReproductiveCaseTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReproductiveController extends Controller
{
    public function index(Request $request, ReproductiveCaseQueryService $queryService): Response
    {
        $allowedSorts = [
            'case_number',
            'cycle_type',
            'status',
            'latest_pregnancy_status',
            'next_visit_date',
            'expected_delivery_date',
            'created_at',
        ];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'created_at';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $query = $queryService->filteredQuery($request->query());
        if ($request->filled('sort_by')) {
            $query->reorder($sortBy, $sortDir);
        }

        $paginator = $query->paginate(20)->withQueryString();

        return Inertia::render('Reproductive/Index', [
            'reproductiveCases' => ReproductiveCaseTransformer::items(collect($paginator->items())),
            'pagination' => [
                'links' => $paginator->linkCollection()->toArray(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'kpis' => $queryService->kpis(),
            'filters' => [
                'search' => (string) $request->query('search', ''),
                'status' => (string) $request->query('status', ''),
                'cycle_type' => (string) $request->query('cycle_type', ''),
                'pregnancy_status' => (string) $request->query('pregnancy_status', ''),
                'due' => (string) $request->query('due', ''),
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $patients = Patient::query()->with('client')->orderBy('name_or_tag')->get();
        $vets = User::query()->orderBy('name')->get(['id', 'name', 'email']);

        return Inertia::render('Reproductive/Create', [
            'patients' => $patients,
            'vets' => $vets,
            'selectedPatientId' => $request->query('patient_id'),
        ]);
    }

    public function store(CreateReproductiveCaseRequest $request, CreateReproductiveCaseAction $action): RedirectResponse
    {
        $reproductiveCase = $action->execute($request->toDTO());

        return redirect()->route('portal.reproductive.show', $reproductiveCase->id)
            ->with('success', __('Reproductive case created successfully.'));
    }

    public function show(ReproductiveCase $reproductiveCase, MediaService $mediaService): Response
    {
        $reproductiveCase->load([
            'patient.client',
            'sirePatient',
            'attendingVet',
            'visits.veterinarian',
            'visits.signedByUser',
            'visits.doseAdministrations.product',
            'visits.doseAdministrations.administeredBy',
        ]);

        $mediaService->attachImagesToReproductiveVisits($reproductiveCase->visits);

        $products = InventoryProduct::query()->orderBy('name')->get(['id', 'name', 'base_unit']);
        $vets = User::query()->orderBy('name')->get(['id', 'name', 'email']);

        return Inertia::render('Reproductive/Show', [
            'reproductiveCase' => ReproductiveCaseTransformer::item($reproductiveCase),
            'products' => $products,
            'vets' => $vets,
        ]);
    }

    public function edit(ReproductiveCase $reproductiveCase): Response
    {
        $reproductiveCase->load(['patient.client', 'sirePatient', 'attendingVet']);
        $patients = Patient::query()->with('client')->orderBy('name_or_tag')->get();
        $vets = User::query()->orderBy('name')->get(['id', 'name', 'email']);

        return Inertia::render('Reproductive/Edit', [
            'reproductiveCase' => ReproductiveCaseTransformer::item($reproductiveCase),
            'patients' => $patients,
            'vets' => $vets,
        ]);
    }

    public function update(
        ReproductiveCase $reproductiveCase,
        UpdateReproductiveCaseRequest $request,
        UpdateReproductiveCaseAction $action
    ): RedirectResponse {
        $action->execute($reproductiveCase, $request->toDTO());

        return redirect()->route('portal.reproductive.show', $reproductiveCase->id)
            ->with('success', __('Reproductive case updated successfully.'));
    }

    public function destroy(ReproductiveCase $reproductiveCase, DeleteReproductiveCaseAction $action): RedirectResponse
    {
        try {
            $action->execute($reproductiveCase);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.reproductive.index')
            ->with('success', __('Reproductive case deleted successfully.'));
    }

    public function storeVisit(
        ReproductiveCase $reproductiveCase,
        CreateReproductiveVisitRequest $request,
        CreateReproductiveVisitAction $action
    ): RedirectResponse {
        $action->execute($reproductiveCase, $request->toDTO());

        return back()->with('success', __('Reproductive visit added successfully.'));
    }

    public function updateVisit(
        ReproductiveVisit $reproductiveVisit,
        UpdateReproductiveVisitRequest $request,
        UpdateReproductiveVisitAction $action
    ): RedirectResponse {
        try {
            $action->execute($reproductiveVisit, $request->toDTO());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Reproductive visit updated successfully.'));
    }

    public function signVisit(
        ReproductiveVisit $reproductiveVisit,
        Request $request,
        SignReproductiveVisitAction $action
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $action->execute($reproductiveVisit, $actor);

        return back()->with('success', __('Reproductive visit signed and locked.'));
    }

    public function destroyVisit(ReproductiveVisit $reproductiveVisit, DeleteReproductiveVisitAction $action): RedirectResponse
    {
        try {
            $action->execute($reproductiveVisit);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Reproductive visit deleted successfully.'));
    }

    public function uploadImage(
        ReproductiveVisit $reproductiveVisit,
        UploadReproductiveUltrasoundRequest $request,
        MediaService $mediaService
    ): RedirectResponse {
        if ($reproductiveVisit->is_signed) {
            return back()->with('error', __('Reproductive visit is signed and locked.'));
        }

        $mediaService->uploadForReproductiveVisit(
            visit: $reproductiveVisit,
            file: $request->file('file'),
            title: $request->input('title')
        );

        return back()->with('success', __('Ultrasound image uploaded successfully.'));
    }

    public function deleteImage(
        ReproductiveVisit $reproductiveVisit,
        Image $image,
        MediaService $mediaService
    ): RedirectResponse {
        if ($reproductiveVisit->is_signed) {
            return back()->with('error', __('Reproductive visit is signed and locked.'));
        }

        if (
            (string) $image->imageable_id !== (string) $reproductiveVisit->id
            || ! in_array($image->imageable_type, ['reproductive_visits', ReproductiveVisit::class], true)
        ) {
            abort(404);
        }

        $mediaService->deleteImage($image);

        return back()->with('success', __('Ultrasound image deleted successfully.'));
    }

    public function administerDose(
        ReproductiveVisit $reproductiveVisit,
        AdministerReproductiveDoseRequest $request,
        AdministerReproductiveDoseAction $action
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute(
                visit: $reproductiveVisit,
                actor: $actor,
                productId: (string) $request->input('product_id'),
                doseAmountInput: $request->input('dose_amount_base_units'),
                routeAdministered: $request->input('route_administered'),
                clinicalNotes: $request->input('clinical_notes'),
            );
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Medication dose administered successfully.'));
    }
}
