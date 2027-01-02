<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Client\CreateClientAction;
use App\Actions\Client\UpdateClientAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Client\CreateClientRequest;
use App\Http\Requests\Client\UpdateClientRequest;
use App\Http\Requests\Client\UploadClientAttachmentRequest;
use App\Models\Client;
use App\Models\Image;
use App\Services\Media\MediaService;
use App\Services\Tenancy\TenantManager;
use App\Transformers\ImageTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenantManager
    ) {}

    /**
     * Display searchable client directory.
     */
    public function index(Request $request): Response
    {
        $query = Client::query()->withCount('patients');

        $clientType = (string) $request->input('client_type', 'all');
        if (in_array($clientType, ['individual', 'farm_manager', 'livestock_enterprise'], true)) {
            $query->where('client_type', $clientType);
        } else {
            $clientType = 'all';
        }

        if ($request->filled('search')) {
            $search = '%'.trim((string) $request->input('search')).'%';
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', $search)
                    ->orWhere('phone_primary', 'like', $search)
                    ->orWhere('phone_secondary', 'like', $search)
                    ->orWhere('contact_person', 'like', $search)
                    ->orWhere('physical_address', 'like', $search);
            });
        }

        $allowedSorts = ['name', 'client_type', 'patients_count', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'created_at';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $clients = $query->orderBy($sortBy, $sortDir)->paginate(20)->withQueryString();

        $stats = Client::query()
            ->toBase()
            ->whereNull('deleted_at')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN client_type = 'individual' THEN 1 ELSE 0 END) as individual")
            ->selectRaw("SUM(CASE WHEN client_type = 'farm_manager' THEN 1 ELSE 0 END) as farm_manager")
            ->selectRaw("SUM(CASE WHEN client_type = 'livestock_enterprise' THEN 1 ELSE 0 END) as livestock_enterprise")
            ->selectRaw("SUM(CASE WHEN client_type IN ('farm_manager', 'livestock_enterprise') THEN 1 ELSE 0 END) as farm")
            ->first();

        $clientStats = [
            'total' => (int) ($stats->total ?? 0),
            'individual' => (int) ($stats->individual ?? 0),
            'farm_manager' => (int) ($stats->farm_manager ?? 0),
            'livestock_enterprise' => (int) ($stats->livestock_enterprise ?? 0),
            'farm' => (int) ($stats->farm ?? 0),
        ];

        $formattedClients = collect($clients->items())->map(fn (Client $c): array => [
            'id' => $c->id,
            'name' => $c->name,
            'client_type' => $c->client_type instanceof \BackedEnum ? $c->client_type->value : (string) $c->client_type,
            'contact_person' => $c->contact_person,
            'phone_primary' => $c->phone_primary,
            'phone_secondary' => $c->phone_secondary,
            'physical_address' => $c->physical_address,
            'notes' => $c->notes,
            'patients_count' => (int) ($c->patients_count ?? 0),
        ])->all();

        return Inertia::render('Clients/Index', [
            'clients' => $formattedClients,
            'pagination' => [
                'links' => $clients->linkCollection()->toArray(),
                'current_page' => $clients->currentPage(),
                'last_page' => $clients->lastPage(),
                'total' => $clients->total(),
            ],
            'stats' => $clientStats,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'client_type' => $clientType,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
        ]);
    }

    /**
     * Show form to register a new client / owner.
     */
    public function create(): Response
    {
        return Inertia::render('Clients/Create');
    }

    /**
     * Store new client.
     */
    public function store(CreateClientRequest $request, CreateClientAction $action): RedirectResponse
    {
        $client = $action->execute($request->toDTO());

        return redirect()->route('portal.clients.show', $client->id)->with(
            'success',
            __('Client :name registered successfully.', ['name' => $client->name])
        );
    }

    /**
     * Quickly register a new client from an inline modal (returns JSON for Patient form selector).
     */
    public function quickStore(CreateClientRequest $request, CreateClientAction $action): JsonResponse
    {
        $client = $action->execute($request->toDTO());

        return response()->json([
            'client' => $this->serializeClient($client),
        ], 201);
    }

    /**
     * Display client details with list of their owned animal patients and attachments.
     */
    public function show(Client $client, MediaService $mediaService): Response
    {
        $client->load(['patients' => fn ($q) => $q->withCount('cases')->latest()]);

        return Inertia::render('Clients/Show', [
            'client' => $this->serializeClient($client),
            'patients' => $client->patients,
            'attachments' => ImageTransformer::items($mediaService->getImagesForModel($client, 'clients')),
        ]);
    }

    /**
     * Upload an image or PDF attachment to a client profile.
     */
    public function uploadAttachment(
        Client $client,
        UploadClientAttachmentRequest $request,
        MediaService $mediaService
    ): RedirectResponse {
        $mediaService->uploadForClient(
            client: $client,
            file: $request->file('file'),
            title: $request->input('title'),
            errorKey: 'file',
        );

        return back()->with('success', __('Client attachment uploaded successfully.'));
    }

    /**
     * Delete an attachment from a client profile.
     */
    public function deleteAttachment(
        Client $client,
        Image $image,
        MediaService $mediaService
    ): RedirectResponse {
        abort_unless($mediaService->belongsToClient($image, $client), 404);

        $mediaService->deleteImage($image);

        return back()->with('success', __('Client attachment deleted successfully.'));
    }

    /**
     * Show form to edit client details.
     */
    public function edit(Client $client): Response
    {
        return Inertia::render('Clients/Edit', [
            'client' => $this->serializeClient($client),
        ]);
    }

    /**
     * Update client details.
     */
    public function update(Client $client, UpdateClientRequest $request, UpdateClientAction $action): RedirectResponse
    {
        $updated = $action->execute($client, $request->toDTO());

        return redirect()->route('portal.clients.show', $updated->id)->with(
            'success',
            __('Client :name updated successfully.', ['name' => $updated->name])
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeClient(Client $client): array
    {
        return [
            'id' => $client->id,
            'client_type' => $client->client_type instanceof \BackedEnum ? $client->client_type->value : (string) $client->client_type,
            'name' => $client->name,
            'contact_person' => $client->contact_person,
            'phone_primary' => $client->phone_primary,
            'phone_secondary' => $client->phone_secondary,
            'physical_address' => $client->physical_address,
            'notes' => $client->notes,
            'created_at' => $client->created_at?->toIso8601String(),
            'updated_at' => $client->updated_at?->toIso8601String(),
        ];
    }
}
