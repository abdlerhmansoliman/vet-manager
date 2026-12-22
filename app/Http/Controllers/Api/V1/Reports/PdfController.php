<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Http\Controllers\Controller;
use App\Models\ClinicalCase;
use App\Models\ReproductiveCase;
use App\Models\Tenant;
use App\Models\Visit;
use App\Services\Reports\Pdf\CasePdfReport;
use App\Services\Reports\Pdf\CaseSummaryPdfReport;
use App\Services\Reports\Pdf\ReproductiveCasePdfReport;
use App\Services\Reports\Pdf\VisitPdfReport;
use App\Services\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PdfController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenantManager,
        private readonly VisitPdfReport $visitPdfReport,
        private readonly CasePdfReport $casePdfReport,
        private readonly CaseSummaryPdfReport $caseSummaryPdfReport,
        private readonly ReproductiveCasePdfReport $reproductiveCasePdfReport
    ) {}

    /**
     * Generate, stream, or download the official Single Clinical Visit Report PDF.
     */
    public function visit(Visit $visit, Request $request): Response
    {
        return $this->visitPdfReport->generate(
            visit: $visit,
            tenant: $this->resolveTenant($request),
            generatedBy: $request->user()?->name,
            download: $request->boolean('download'),
        );
    }

    /**
     * Generate, stream, or download the comprehensive Medical Case & Multi-Visit Dossier PDF.
     */
    public function case(ClinicalCase $case, Request $request): Response
    {
        return $this->casePdfReport->generate(
            case: $case,
            tenant: $this->resolveTenant($request),
            generatedBy: $request->user()?->name,
            download: $request->boolean('download'),
        );
    }

    /**
     * Generate, stream, or download the Full Case Flowsheet & Complete Summary PDF.
     */
    public function caseSummary(ClinicalCase $case, Request $request): Response
    {
        return $this->caseSummaryPdfReport->generate(
            case: $case,
            tenant: $this->resolveTenant($request),
            generatedBy: $request->user()?->name,
            download: $request->boolean('download'),
        );
    }

    /**
     * Generate, stream, or download the Official Reproductive Case Report PDF.
     */
    public function reproductiveCase(ReproductiveCase $reproductiveCase, Request $request): Response
    {
        return $this->reproductiveCasePdfReport->generate(
            reproductiveCase: $reproductiveCase,
            tenant: $this->resolveTenant($request),
            generatedBy: $request->user()?->name,
            download: $request->boolean('download'),
        );
    }

    private function resolveTenant(Request $request): Tenant
    {
        /** @var Tenant|null $tenant */
        $tenant = $request->attributes->get('tenant') ?? $this->tenantManager->getTenant();
        abort_if(! $tenant, 404, 'Active tenant could not be resolved.');

        return $tenant;
    }
}
