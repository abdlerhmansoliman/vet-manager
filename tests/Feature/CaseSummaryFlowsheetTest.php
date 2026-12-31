<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ClinicalCase;
use App\Models\ClinicalProgressNote;
use App\Models\DoseAdministration;
use App\Models\Image;
use App\Models\InventoryProduct;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Visit;
use App\Services\Cases\CaseSummaryService;
use App\Services\Reports\VisitReportPresenter;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CaseSummaryFlowsheetTest extends TestCase
{
    private string $token;

    private Tenant $tenant;

    private User $veterinarian;

    private ClinicalCase $case;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $loginResponse = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => 'john.miller@alphavet.com',
                'password' => 'password123',
            ]);

        $this->token = (string) $loginResponse->json('token');
        $this->tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $this->veterinarian = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();

        $this->patient = Patient::factory()->create([
            'name_or_tag' => 'Sahara',
            'species' => 'Equine',
            'breed' => 'Arabian',
            'current_weight_kg' => 420.00,
        ]);

        $this->case = ClinicalCase::factory()->create([
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->veterinarian->id,
            'chief_complaint' => 'Post-operative wound monitoring',
        ]);

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        if (isset($this->tenant, $this->case)) {
            $tenantManager = app(TenantManager::class);
            $tenantManager->switch($this->tenant);

            DoseAdministration::query()->where('case_id', $this->case->id)->delete();
            ClinicalProgressNote::query()->where('clinical_case_id', $this->case->id)->delete();
            Visit::withTrashed()->where('case_id', $this->case->id)->forceDelete();
            ClinicalCase::withTrashed()->where('id', $this->case->id)->forceDelete();
            if (isset($this->patient)) {
                Patient::withTrashed()->where('id', $this->patient->id)->forceDelete();
            }

            $tenantManager->reset();
        }

        parent::tearDown();
    }

    public function test_unauthenticated_request_to_case_summary_is_rejected(): void
    {
        $this->withHeader('X-Tenant-ID', 'alphavet')
            ->getJson("/api/v1/cases/{$this->case->id}/summary")
            ->assertStatus(401);
    }

    public function test_api_case_summary_returns_unmerged_chronological_flowsheet_meds_media_and_visits(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $visit1 = Visit::create([
            'case_id' => $this->case->id,
            'title' => 'Admission Check',
            'visit_type' => 'outpatient',
            'status' => 'completed',
            'is_signed' => true,
            'signed_at' => now()->subDays(2),
            'signed_by' => 'Dr. John Miller',
            'visit_date' => now()->subDays(2),
        ]);

        // Two separate checks inside visit 1 — neither should be merged or hidden
        ClinicalProgressNote::create([
            'clinical_case_id' => $this->case->id,
            'visit_id' => $visit1->id,
            'vet_id' => $this->veterinarian->id,
            'temperature_c' => 38.9,
            'heart_rate_bpm' => 44,
            'respiratory_rate' => 18,
            'systolic_bp' => 125,
            'diastolic_bp' => 80,
            'weight_kg' => 420.00,
            'subjective_notes' => 'Morning admission check',
            'created_at' => now()->subDays(2)->setTime(9, 0),
        ]);

        ClinicalProgressNote::create([
            'clinical_case_id' => $this->case->id,
            'visit_id' => $visit1->id,
            'vet_id' => $this->veterinarian->id,
            'temperature_c' => 38.2,
            'heart_rate_bpm' => 38,
            'respiratory_rate' => 14,
            'weight_kg' => 419.50,
            'subjective_notes' => 'Evening re-check',
            'created_at' => now()->subDays(2)->setTime(18, 0),
        ]);

        $visit2 = Visit::create([
            'case_id' => $this->case->id,
            'title' => 'Follow-up Dressing',
            'visit_type' => 'follow_up',
            'status' => 'open',
            'is_signed' => false,
            'visit_date' => now()->subDay(),
        ]);

        $product = InventoryProduct::firstOrCreate(
            ['sku' => 'SKU-FLUNIXIN-01'],
            [
                'name' => 'Flunixin Meglumine',
                'base_unit' => 'ml',
            ]
        );

        DoseAdministration::create([
            'case_id' => $this->case->id,
            'visit_id' => $visit1->id,
            'patient_id' => $this->patient->id,
            'product_id' => $product->id,
            'administered_by_user_id' => $this->veterinarian->id,
            'dose_amount_base_units' => '10.0000',
            'route_administered' => 'IV',
        ]);

        Image::create([
            'imageable_type' => Visit::class,
            'imageable_id' => $visit1->id,
            'url' => 'https://example.com/wound-day1.webp',
            'title' => 'Day 1 Wound Photo',
            'mime_type' => 'image/webp',
            'file_size_bytes' => 102400,
        ]);

        $tenantManager->reset();

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->getJson("/api/v1/cases/{$this->case->id}/summary");

        $response->assertOk()
            ->assertJsonPath('data.case.id', $this->case->id)
            ->assertJsonPath('data.patient.name_or_tag', 'Sahara')
            ->assertJsonCount(3, 'data.vitals_flowsheet.columns')
            ->assertJsonPath('data.vitals_flowsheet.columns.0.vitals.temperature_c', '38.9')
            ->assertJsonPath('data.vitals_flowsheet.columns.1.vitals.temperature_c', '38.2')
            ->assertJsonPath('data.vitals_flowsheet.columns.2.visit_id', $visit2->id)
            ->assertJsonCount(1, 'data.medications_log')
            ->assertJsonPath('data.medications_log.0.product_name', 'Flunixin Meglumine')
            ->assertJsonCount(1, 'data.media_timeline')
            ->assertJsonPath('data.media_timeline.0.title', 'Day 1 Wound Photo')
            ->assertJsonCount(2, 'data.visits_timeline');
    }

    public function test_api_and_portal_case_summary_pdf_endpoints_return_valid_pdf(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        Visit::create([
            'case_id' => $this->case->id,
            'title' => 'Initial Triage',
            'visit_type' => 'outpatient',
            'status' => 'open',
            'visit_date' => now(),
        ]);

        $tenantManager->reset();

        $apiPdf = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->get("/api/v1/cases/{$this->case->id}/summary/pdf");

        $apiPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $apiPdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $apiPdf->getContent());

        $portalPdf = $this->actingAs($this->veterinarian, 'web')
            ->withHeader('X-Tenant-ID', 'alphavet')
            ->get("/portal/cases/{$this->case->id}/summary/pdf");

        $portalPdf->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $portalPdf->getContent());
    }

    public function test_portal_case_summary_page_renders_inertia_component(): void
    {
        $response = $this->actingAs($this->veterinarian, 'web')
            ->withHeader('X-Tenant-ID', 'alphavet')
            ->get("/portal/cases/{$this->case->id}/summary");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Cases/Summary')
                ->where('summary.case.id', $this->case->id)
                ->has('summary.vitals_flowsheet.metrics', 10)
            );
    }

    public function test_case_summary_includes_unlinked_case_records_and_avoids_n_plus_one_queries(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $product = InventoryProduct::firstOrCreate(
            ['sku' => 'SKU-FLUNIXIN-01'],
            [
                'name' => 'Flunixin Meglumine',
                'base_unit' => 'ml',
            ]
        );

        // Create 10 visits with 2 progress notes and 1 image each
        for ($i = 1; $i <= 10; $i++) {
            $visit = Visit::create([
                'case_id' => $this->case->id,
                'title' => "Visit #{$i}",
                'visit_type' => 'follow_up',
                'status' => 'completed',
                'visit_date' => now()->subDays(12 - $i),
            ]);

            for ($c = 1; $c <= 2; $c++) {
                ClinicalProgressNote::create([
                    'clinical_case_id' => $this->case->id,
                    'visit_id' => $visit->id,
                    'vet_id' => $this->veterinarian->id,
                    'temperature_c' => 38.0 + ($c * 0.1),
                    'created_at' => now()->subDays(12 - $i)->addHours($c),
                ]);
            }

            Image::create([
                'imageable_type' => Visit::class,
                'imageable_id' => $visit->id,
                'url' => "https://example.com/visit-{$i}.webp",
                'title' => "Visit {$i} Scan",
                'mime_type' => 'image/webp',
                'file_size_bytes' => 50000,
            ]);
        }

        // Also add unlinked/legacy case-level note, dose, and direct case image (visit_id = null)
        ClinicalProgressNote::create([
            'clinical_case_id' => $this->case->id,
            'visit_id' => null,
            'vet_id' => $this->veterinarian->id,
            'temperature_c' => 39.4,
            'subjective_notes' => 'Legacy triage check',
            'created_at' => now()->subDays(15),
        ]);

        DoseAdministration::create([
            'case_id' => $this->case->id,
            'visit_id' => null,
            'patient_id' => $this->patient->id,
            'product_id' => $product->id,
            'administered_by_user_id' => $this->veterinarian->id,
            'dose_amount_base_units' => '5.0000',
            'route_administered' => 'IM',
        ]);

        Image::create([
            'imageable_type' => ClinicalCase::class,
            'imageable_id' => $this->case->id,
            'url' => 'https://example.com/case-direct.webp',
            'title' => 'Direct Case X-Ray',
            'mime_type' => 'image/webp',
            'file_size_bytes' => 64000,
        ]);

        $freshCase = $this->case->fresh();

        DB::connection('tenant')->flushQueryLog();
        DB::connection('tenant')->enableQueryLog();

        $summary = app(CaseSummaryService::class)->build($freshCase);

        $queries = DB::connection('tenant')->getQueryLog();
        DB::connection('tenant')->disableQueryLog();

        // 20 visit checks + 1 unlinked check = 21 total unmerged columns
        $this->assertCount(21, $summary['vitals_flowsheet']['columns']);
        // Legacy check is earliest (15 days ago) so it must appear first chronologically
        $this->assertSame('39.4', $summary['vitals_flowsheet']['columns'][0]['vitals']['temperature_c']);
        $this->assertCount(1, $summary['medications_log']);
        // 10 visit images + 1 direct case image = 11 total media items
        $this->assertCount(11, $summary['media_timeline']);
        // Constant O(1) query count (zero N+1 across 10 visits, 21 notes, and 11 images)
        $this->assertLessThanOrEqual(16, count($queries), 'CaseSummaryService executed too many queries (N+1 regression).');

        // Verify PDF Blade template includes page-break-inside: avoid CSS rules
        $html = view('pdf.case-summary-report', [
            'summary' => $summary,
            'tenant' => $this->tenant,
            'fmt' => new VisitReportPresenter('UTC'),
            'generatedBy' => 'Dr. John Miller',
        ])->render();

        $this->assertStringContainsString('page-break-inside: avoid;', $html);

        $tenantManager->reset();
    }

    public function test_arabic_case_summary_pdf_renders_rtl_and_shaped_arabic_text(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $visit = Visit::create([
            'case_id' => $this->case->id,
            'title' => 'فحص عام للحالة',
            'visit_type' => 'outpatient',
            'status' => 'open',
            'visit_date' => now(),
        ]);

        ClinicalProgressNote::create([
            'clinical_case_id' => $this->case->id,
            'visit_id' => $visit->id,
            'vet_id' => $this->veterinarian->id,
            'temperature_c' => 38.5,
            'mucous_membrane' => 'pink_moist',
            'subjective_notes' => 'الحصان يعاني من مغص خفيف',
        ]);

        $tenantManager->reset();

        $portalPdf = $this->actingAs($this->veterinarian, 'web')
            ->withHeader('X-Tenant-ID', 'alphavet')
            ->get("/portal/cases/{$this->case->id}/summary/pdf?lang=ar");

        $portalPdf->assertOk();
        $this->assertSame('ar', $portalPdf->headers->get('Content-Language'));
        $this->assertStringStartsWith('%PDF-', (string) $portalPdf->getContent());

        // Also assert HTML view renders dir="rtl" and translated Arabic headings for mPDF
        app()->setLocale('ar');
        $tenantManager->switch($this->tenant);
        $summary = app(CaseSummaryService::class)->build($this->case, includePdfDataUri: false);
        $html = view('pdf.case-summary-report', [
            'summary' => $summary,
            'tenant' => $this->tenant,
            'fmt' => new VisitReportPresenter('UTC'),
            'generatedBy' => 'د. سعد',
        ])->render();
        $tenantManager->reset();

        $this->assertStringContainsString('<html lang="ar" dir="rtl">', $html);
        $this->assertStringContainsString('جدول تطور القياسات', $html);
        $this->assertStringContainsString('فحص عام للحالة', $html);
        $this->assertStringNotContainsString('>1. Vitals Flowsheet', $html);
    }
}
