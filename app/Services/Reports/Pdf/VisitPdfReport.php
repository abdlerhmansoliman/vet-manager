<?php

declare(strict_types=1);

namespace App\Services\Reports\Pdf;

use App\Models\Tenant;
use App\Models\Visit;
use App\Services\Media\MediaService;
use App\Services\Reports\DomPdfRenderer;
use App\Services\Reports\VisitReportPresenter;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class VisitPdfReport
{
    public function __construct(
        private readonly DomPdfRenderer $renderer,
        private readonly MediaService $mediaService
    ) {}

    /**
     * Generate the official Single Clinical Visit Report PDF response.
     */
    public function generate(
        Visit $visit,
        Tenant $tenant,
        ?string $generatedBy = null,
        bool $download = false
    ): Response {
        $visit->load([
            'case.patient.client',
            'case.diagnoses',
            'case.primaryVeterinarian',
            'progressNotes.veterinarian',
            'doseAdministrations.product',
        ]);

        abort_if(! $visit->case?->patient, 422, 'Visit has no linked patient record.');

        $images = $this->mediaService->getImagesForModel($visit)->each(function ($image): void {
            $image->setAttribute('pdf_data_uri', $this->mediaService->toDataUri($image));
        });
        $visit->setRelation('images', $images);

        $case = $visit->case;
        $patient = $case->patient;
        $client = $patient->client;

        $safeName = Str::slug(Str::ascii((string) ($patient->name_or_tag ?? 'patient')));
        $filename = "clinical-visit-{$visit->id}-".($safeName !== '' ? $safeName : 'patient').'.pdf';

        return $this->renderer->render(
            view: 'pdf.clinical-visit-report',
            data: [
                'visit' => $visit,
                'case' => $case,
                'patient' => $patient,
                'client' => $client,
                'tenant' => $tenant,
                'fmt' => new VisitReportPresenter(config('app.timezone', 'UTC')),
                'generatedBy' => $generatedBy ?? 'Attending Clinician',
            ],
            filename: $filename,
            download: $download,
        );
    }
}
