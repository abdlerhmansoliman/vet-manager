<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Http\Controllers\Controller;
use App\Models\ClinicalCase;
use App\Models\Tenant;
use App\Models\Visit;
use App\Services\Reports\Pdf\CasePdfReport;
use App\Services\Reports\Pdf\VisitPdfReport;
use App\Services\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PdfController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenantManager,
        private readonly VisitPdfReport $visitPdfReport,
        private readonly CasePdfReport $casePdfReport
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

    private function resolveTenant(Request $request): Tenant
    {
        /** @var Tenant|null $tenant */
        $tenant = $request->attributes->get('tenant') ?? $this->tenantManager->getTenant();
        abort_if(! $tenant, 404, 'Active tenant could not be resolved.');

        return $tenant;
    }
}
