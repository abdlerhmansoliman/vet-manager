<?php

declare(strict_types=1);

namespace App\Services\Reports\Pdf;

use App\Models\ClinicalCase;
use App\Models\Tenant;
use App\Services\Media\MediaService;
use App\Services\Reports\DomPdfRenderer;
use App\Services\Reports\VisitReportPresenter;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class CasePdfReport
{
    public function __construct(
        private readonly DomPdfRenderer $renderer,
        private readonly MediaService $mediaService
    ) {}

    /**
     * Generate the comprehensive Medical Case & Multi-Visit Dossier PDF response.
     */
    public function generate(
        ClinicalCase $case,
        Tenant $tenant,
        ?string $generatedBy = null,
        bool $download = false
    ): Response {
        $case->load([
            'patient.client',
            'diagnoses',
            'primaryVeterinarian',
            'visits' => function ($query): void {
                $query->orderBy('visit_date', 'asc')->with([
                    'progressNotes.veterinarian',
                    'doseAdministrations.product',
                ]);
            },
        ]);

        abort_if(! $case->patient, 422, 'Case has no linked patient record.');

        foreach ($case->visits as $visit) {
            $images = $this->mediaService->getImagesForModel($visit)->each(function ($image): void {
                $image->setAttribute('pdf_data_uri', $this->mediaService->toDataUri($image));
            });
            $visit->setRelation('images', $images);
        }

        $patient = $case->patient;
        $client = $patient->client;

        $safeName = Str::slug(Str::ascii((string) ($patient->name_or_tag ?? 'patient')));
        $caseIdentifier = Str::slug((string) ($case->case_number ?? $case->id));
        $filename = "clinical-case-{$caseIdentifier}-".($safeName !== '' ? $safeName : 'patient').'.pdf';

        return $this->renderer->render(
            view: 'pdf.clinical-case-report',
            data: [
                'case' => $case,
                'patient' => $patient,
                'client' => $client,
                'visits' => $case->visits,
                'tenant' => $tenant,
                'fmt' => new VisitReportPresenter(config('app.timezone', 'UTC')),
                'generatedBy' => $generatedBy ?? 'Attending Clinician',
            ],
            filename: $filename,
            download: $download,
        );
    }
}
