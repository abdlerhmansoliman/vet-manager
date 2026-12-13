<?php

declare(strict_types=1);

namespace App\Services\Reports\Pdf;

use App\Models\ClinicalCase;
use App\Models\Tenant;
use App\Services\Cases\CaseSummaryService;
use App\Services\Reports\DomPdfRenderer;
use App\Services\Reports\VisitReportPresenter;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class CaseSummaryPdfReport
{
    public function __construct(
        private readonly DomPdfRenderer $renderer,
        private readonly CaseSummaryService $summaryService
    ) {}

    /**
     * Generate the full Case Flowsheet & Complete Summary PDF response.
     */
    public function generate(
        ClinicalCase $case,
        Tenant $tenant,
        ?string $generatedBy = null,
        bool $download = false
    ): Response {
        $summary = $this->summaryService->build($case, includePdfDataUri: true);

        $safeName = Str::slug(Str::ascii((string) ($summary['patient']['name_or_tag'] ?? 'patient')));
        $caseIdentifier = Str::slug((string) ($summary['case']['case_number'] ?? $case->id));
        $filename = "case-summary-{$caseIdentifier}-".($safeName !== '' ? $safeName : 'patient').'.pdf';

        return $this->renderer->render(
            view: 'pdf.case-summary-report',
            data: [
                'summary' => $summary,
                'tenant' => $tenant,
                'fmt' => new VisitReportPresenter(config('app.timezone', 'UTC')),
                'generatedBy' => $generatedBy ?? 'Attending Clinician',
            ],
            filename: $filename,
            download: $download,
        );
    }
}
