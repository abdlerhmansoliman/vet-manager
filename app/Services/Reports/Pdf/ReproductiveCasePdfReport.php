<?php

declare(strict_types=1);

namespace App\Services\Reports\Pdf;

use App\Models\ReproductiveCase;
use App\Models\ReproductiveVisit;
use App\Models\Tenant;
use App\Services\Media\MediaService;
use App\Services\Reports\MpdfRenderer;
use App\Services\Reports\VisitReportPresenter;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class ReproductiveCasePdfReport
{
    public function __construct(
        private readonly MpdfRenderer $renderer,
        private readonly MediaService $mediaService
    ) {}

    public function generate(
        ReproductiveCase $reproductiveCase,
        Tenant $tenant,
        ?string $generatedBy = null,
        bool $download = false
    ): Response {
        $reproductiveCase->load([
            'patient.client',
            'sirePatient',
            'attendingVet',
            'visits.veterinarian',
            'visits.signedByUser',
            'visits.doseAdministrations.product',
            'visits.doseAdministrations.administeredBy',
        ]);

        $visitMedia = [];
        foreach ($reproductiveCase->visits as $visit) {
            /** @var ReproductiveVisit $visit */
            $images = $this->mediaService->getImagesForModel($visit);
            $visitMedia[$visit->id] = $images->map(function ($img): array {
                return [
                    'title' => $img->title ?: 'Ultrasound',
                    'category' => $img->category,
                    'data_uri' => $this->mediaService->toDataUri($img),
                ];
            })->all();
        }

        $safeName = Str::slug(Str::ascii((string) ($reproductiveCase->patient?->name_or_tag ?? 'patient')));
        $caseIdentifier = Str::slug((string) ($reproductiveCase->case_number ?? $reproductiveCase->id));
        $filename = "reproductive-report-{$caseIdentifier}-".($safeName !== '' ? $safeName : 'patient').'.pdf';

        return $this->renderer->render(
            view: 'pdf.reproductive-case-report',
            data: [
                'reproductiveCase' => $reproductiveCase,
                'visitMedia' => $visitMedia,
                'tenant' => $tenant,
                'fmt' => new VisitReportPresenter(config('app.timezone', 'UTC')),
                'generatedBy' => $generatedBy ?? 'Attending Clinician',
            ],
            filename: $filename,
            download: $download,
        );
    }
}
