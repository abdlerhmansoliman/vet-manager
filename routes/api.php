<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Auth\DeleteAccountController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\ResolveTenantsController;
use App\Http\Controllers\Api\V1\Auth\UpdateLocaleController;
use App\Http\Controllers\Api\V1\Auth\VerifyPinController;
use App\Http\Controllers\Api\V1\Billing\DiscountController;
use App\Http\Controllers\Api\V1\Billing\PurchaseInvoiceController;
use App\Http\Controllers\Api\V1\Billing\PurchaseReturnController;
use App\Http\Controllers\Api\V1\Billing\SalesInvoiceController;
use App\Http\Controllers\Api\V1\Billing\SupplierController;
use App\Http\Controllers\Api\V1\Billing\TaxController;
use App\Http\Controllers\Api\V1\CarePlan\ClinicalCareTaskController;
use App\Http\Controllers\Api\V1\CarePlan\ClinicalPlanController;
use App\Http\Controllers\Api\V1\CarePlan\ClinicServiceController;
use App\Http\Controllers\Api\V1\Cases\CaseDoseAdministrationController;
use App\Http\Controllers\Api\V1\Cases\ClinicalCaseController;
use App\Http\Controllers\Api\V1\Cases\ClinicalProgressNoteController;
use App\Http\Controllers\Api\V1\Cases\DiagnosisController;
use App\Http\Controllers\Api\V1\Client\ClientController;
use App\Http\Controllers\Api\V1\Clinic\ClinicSettingsController;
use App\Http\Controllers\Api\V1\Inventory\InventoryConsumeController;
use App\Http\Controllers\Api\V1\Inventory\InventoryMovementsController;
use App\Http\Controllers\Api\V1\Inventory\InventoryReceiveController;
use App\Http\Controllers\Api\V1\Inventory\InventoryStockController;
use App\Http\Controllers\Api\V1\Inventory\InventoryWasteController;
use App\Http\Controllers\Api\V1\Inventory\ProductController;
use App\Http\Controllers\Api\V1\Inventory\QtyAdjustmentController;
use App\Http\Controllers\Api\V1\Media\MediaController;
use App\Http\Controllers\Api\V1\Medications\MedicationOrderController;
use App\Http\Controllers\Api\V1\Medications\ScheduledDoseController;
use App\Http\Controllers\Api\V1\Notifications\NotificationController;
use App\Http\Controllers\Api\V1\Patient\PatientController;
use App\Http\Controllers\Api\V1\Reports\PdfController;
use App\Http\Controllers\Api\V1\Reproductive\ReproductiveCaseController;
use App\Http\Controllers\Api\V1\Reproductive\ReproductiveVisitController;
use App\Http\Controllers\Api\V1\Species\SpeciesController;
use App\Http\Controllers\Api\V1\Staff\RoleController;
use App\Http\Controllers\Api\V1\Staff\StaffController;
use App\Http\Controllers\Api\V1\Sync\SyncController;
use App\Http\Controllers\Api\V1\Visits\VisitController;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// Public Landlord Routes (Central Discovery)
Route::prefix('v1')->group(function (): void {
    Route::match(['GET', 'POST'], '/auth/resolve-tenants', ResolveTenantsController::class)->middleware('throttle:3,1');
});

// Tenant-Scoped Routes
Route::middleware('tenant')->group(function (): void {
    // Diagnostic / Health Route
    Route::get('/tenant/info', function (Request $request): JsonResponse {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');

        return response()->json([
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'active_database' => DB::connection()->getDatabaseName(),
            'default_connection' => DB::getDefaultConnection(),
            'storage_limit_bytes' => $tenant->storage_limit_bytes,
            'storage_used_bytes' => $tenant->storage_used_bytes,
        ]);
    });

    Route::prefix('v1')->group(function (): void {
        // Tenant Auth Ingress
        Route::post('/auth/login', LoginController::class);

        // Authenticated Tenant Routes
        Route::middleware(['auth:sanctum', 'tenant.token'])->group(function (): void {
            Route::get('/auth/me', MeController::class);
            Route::patch('/auth/locale', UpdateLocaleController::class);
            Route::post('/auth/logout', LogoutController::class);
            Route::post('/auth/verify-pin', VerifyPinController::class);
            Route::delete('/auth/account', DeleteAccountController::class);

            // Clinic Settings (Spatie Tenant Settings + Contact Info)
            Route::get('/clinic/settings', [ClinicSettingsController::class, 'show']);
            Route::match(['PUT', 'PATCH'], '/clinic/settings', [ClinicSettingsController::class, 'update']);
            Route::post('/clinic/logo', [ClinicSettingsController::class, 'uploadLogo']);
            Route::delete('/clinic/logo', [ClinicSettingsController::class, 'deleteLogo']);

            // Tenant-Isolated Internal Notifications & Reverb Channel Authorization
            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::match(['POST', 'PATCH'], '/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
            Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
            Route::post('/broadcasting/auth', fn (Request $request) => Broadcast::auth($request));

            // Staff & Veterinarian Profile Management (Full CRUD)
            Route::get('/staff', [StaffController::class, 'index']);
            Route::post('/staff', [StaffController::class, 'store']);
            Route::get('/staff/{user}', [StaffController::class, 'show']);
            Route::put('/staff/{user}', [StaffController::class, 'update']);
            Route::patch('/staff/{user}/status', [StaffController::class, 'updateStatus']);
            Route::patch('/staff/{user}/availability', [StaffController::class, 'updateAvailability']);
            Route::delete('/staff/{user}', [StaffController::class, 'destroy']);

            // Dynamic RBAC Roles & Permissions Management
            Route::get('/roles', [RoleController::class, 'index']);
            Route::post('/roles', [RoleController::class, 'store']);
            Route::put('/roles/{role}', [RoleController::class, 'update']);
            Route::delete('/roles/{role}', [RoleController::class, 'destroy']);

            // Animal Species Taxonomy (Dynamic)
            Route::get('/species', [SpeciesController::class, 'index']);
            Route::post('/species', [SpeciesController::class, 'store']);

            // Client Registry (Full CRUD)
            Route::get('/clients', [ClientController::class, 'index']);
            Route::post('/clients', [ClientController::class, 'store']);
            Route::get('/clients/{client}', [ClientController::class, 'show']);
            Route::put('/clients/{client}', [ClientController::class, 'update']);
            Route::delete('/clients/{client}', [ClientController::class, 'destroy']);
            Route::get('/clients/{client}/attachments', [ClientController::class, 'attachments']);
            Route::post('/clients/{client}/attachments', [ClientController::class, 'uploadAttachment']);
            Route::delete('/clients/{client}/attachments/{image}', [ClientController::class, 'deleteAttachment']);

            // Sync Engine for Mobile Offline Persistence
            Route::get('/sync/pull', [SyncController::class, 'pull']);
            Route::post('/sync/push', [SyncController::class, 'push']);

            // Patient Registry (all patients, nested under clients for listing, flat for show/update)
            Route::get('/patients', [PatientController::class, 'all']);
            Route::get('/clients/{client}/patients', [PatientController::class, 'index']);
            Route::post('/patients', [PatientController::class, 'store']);
            Route::get('/patients/{patient}', [PatientController::class, 'show']);
            Route::put('/patients/{patient}', [PatientController::class, 'update']);

            // Clinical Cases
            Route::get('/patients/{patient}/cases', [ClinicalCaseController::class, 'index']);
            Route::post('/cases', [ClinicalCaseController::class, 'store']);
            Route::get('/cases/{case}', [ClinicalCaseController::class, 'show']);
            Route::put('/cases/{case}', [ClinicalCaseController::class, 'update']);
            Route::get('/cases/{case}/summary', [ClinicalCaseController::class, 'summary']);
            Route::get('/cases/{case}/summary/pdf', [PdfController::class, 'caseSummary']);
            Route::get('/cases/{case}/pdf', [PdfController::class, 'case']);

            // Diagnoses (nested under cases)
            Route::get('/cases/{case}/diagnoses', [DiagnosisController::class, 'index']);
            Route::post('/cases/{case}/diagnoses', [DiagnosisController::class, 'store']);

            // Clinical Visits (nested under cases for list/create, flat for show/update)
            Route::get('/cases/{case}/visits', [VisitController::class, 'index']);
            Route::post('/cases/{case}/visits', [VisitController::class, 'store']);
            Route::get('/visits/{visit}', [VisitController::class, 'show']);
            Route::put('/visits/{visit}', [VisitController::class, 'update']);
            Route::get('/visits/{visit}/pdf', [PdfController::class, 'visit']);

            // Clinical Progress Notes (nested under cases)
            Route::get('/cases/{case}/progress-notes', [ClinicalProgressNoteController::class, 'index']);
            Route::post('/cases/{case}/progress-notes', [ClinicalProgressNoteController::class, 'store']);
            Route::get('/cases/{case}/progress-notes/{progressNote}', [ClinicalProgressNoteController::class, 'show']);
            Route::post('/cases/{case}/progress-notes/{progressNote}/sign', [ClinicalProgressNoteController::class, 'sign']);

            // Clinical Dose Administrations (eMAR)
            Route::get('/cases/{case}/dose-administrations', [CaseDoseAdministrationController::class, 'index']);
            Route::post('/cases/{case}/dose-administrations', [CaseDoseAdministrationController::class, 'store']);

            // Medication Courses & Scheduled Doses (MAR)
            Route::get('/medication-orders', [MedicationOrderController::class, 'clinicIndex']);
            Route::get('/patients/{patient}/active-medications', [MedicationOrderController::class, 'activeForPatient']);
            Route::get('/cases/{case}/medication-orders', [MedicationOrderController::class, 'index']);
            Route::post('/cases/{case}/medication-orders', [MedicationOrderController::class, 'store']);
            Route::post('/medication-orders/{medicationOrder}/discontinue', [MedicationOrderController::class, 'discontinue']);
            Route::post('/scheduled-doses/{scheduledDose}/administer', [ScheduledDoseController::class, 'administer']);
            Route::post('/scheduled-doses/{scheduledDose}/skip', [ScheduledDoseController::class, 'skip']);

            // Daily & Weekly Clinical Plan + Service Catalog
            Route::get('/clinical-plan', [ClinicalPlanController::class, 'index']);
            Route::get('/clinic-services', [ClinicServiceController::class, 'index']);
            Route::post('/clinic-services', [ClinicServiceController::class, 'store']);
            Route::put('/clinic-services/{clinicService}', [ClinicServiceController::class, 'update']);
            Route::delete('/clinic-services/{clinicService}', [ClinicServiceController::class, 'destroy']);
            Route::get('/cases/{case}/care-tasks', [ClinicalCareTaskController::class, 'index']);
            Route::post('/cases/{case}/care-tasks', [ClinicalCareTaskController::class, 'store']);
            Route::post('/care-tasks/{careTask}/complete', [ClinicalCareTaskController::class, 'complete']);
            Route::post('/care-tasks/{careTask}/reschedule', [ClinicalCareTaskController::class, 'reschedule']);
            Route::post('/care-tasks/{careTask}/skip', [ClinicalCareTaskController::class, 'skip']);
            Route::post('/care-tasks/{careTask}/cancel-series', [ClinicalCareTaskController::class, 'cancelSeries']);

            // Reproductive Module (Parallel Level 2 & Level 3 Track)
            Route::get('/patients/{patient}/reproductive-cases', [ReproductiveCaseController::class, 'forPatient']);
            Route::get('/reproductive-cases', [ReproductiveCaseController::class, 'index']);
            Route::post('/reproductive-cases', [ReproductiveCaseController::class, 'store']);
            Route::get('/reproductive-cases/{reproductiveCase}', [ReproductiveCaseController::class, 'show']);
            Route::put('/reproductive-cases/{reproductiveCase}', [ReproductiveCaseController::class, 'update']);
            Route::delete('/reproductive-cases/{reproductiveCase}', [ReproductiveCaseController::class, 'destroy']);
            Route::get('/reproductive-cases/{reproductiveCase}/pdf', [PdfController::class, 'reproductiveCase']);

            Route::post('/reproductive-cases/{reproductiveCase}/visits', [ReproductiveVisitController::class, 'store']);
            Route::get('/reproductive-visits/{reproductiveVisit}', [ReproductiveVisitController::class, 'show']);
            Route::put('/reproductive-visits/{reproductiveVisit}', [ReproductiveVisitController::class, 'update']);
            Route::post('/reproductive-visits/{reproductiveVisit}/sign', [ReproductiveVisitController::class, 'sign']);
            Route::delete('/reproductive-visits/{reproductiveVisit}', [ReproductiveVisitController::class, 'destroy']);
            Route::get('/reproductive-visits/{reproductiveVisit}/images', [ReproductiveVisitController::class, 'images']);
            Route::post('/reproductive-visits/{reproductiveVisit}/images', [ReproductiveVisitController::class, 'uploadImage']);
            Route::delete('/reproductive-visits/{reproductiveVisit}/images/{image}', [ReproductiveVisitController::class, 'deleteImage']);
            Route::post('/reproductive-visits/{reproductiveVisit}/doses', [ReproductiveVisitController::class, 'administerDose']);

            // Diagnostic Media & X-Rays (MinIO S3)
            Route::get('/cases/{case}/images', [MediaController::class, 'indexForCase']);
            Route::post('/cases/{case}/images', [MediaController::class, 'uploadForCase']);
            Route::post('/cases/{case}/media/presigned-url', [MediaController::class, 'requestPresignedUrl']);
            Route::post('/cases/{case}/media/confirm', [MediaController::class, 'confirmUpload']);
            Route::get('/visits/{visit}/images', [MediaController::class, 'indexForVisit']);
            Route::post('/visits/{visit}/images', [MediaController::class, 'uploadForVisit']);
            Route::delete('/images/{image}', [MediaController::class, 'destroy']);

            // Billing Foundations (Suppliers, Taxes, Discounts)
            Route::get('/suppliers', [SupplierController::class, 'index']);
            Route::post('/suppliers', [SupplierController::class, 'store']);
            Route::get('/suppliers/{supplier}', [SupplierController::class, 'show']);
            Route::put('/suppliers/{supplier}', [SupplierController::class, 'update']);
            Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy']);

            Route::get('/taxes', [TaxController::class, 'index']);
            Route::post('/taxes', [TaxController::class, 'store']);
            Route::put('/taxes/{tax}', [TaxController::class, 'update']);
            Route::delete('/taxes/{tax}', [TaxController::class, 'destroy']);

            Route::get('/discounts', [DiscountController::class, 'index']);
            Route::post('/discounts', [DiscountController::class, 'store']);
            Route::put('/discounts/{discount}', [DiscountController::class, 'update']);
            Route::delete('/discounts/{discount}', [DiscountController::class, 'destroy']);

            Route::get('/purchases', [PurchaseInvoiceController::class, 'index']);
            Route::post('/purchases', [PurchaseInvoiceController::class, 'store']);
            Route::get('/purchases/{purchaseInvoice}', [PurchaseInvoiceController::class, 'show']);
            Route::put('/purchases/{purchaseInvoice}', [PurchaseInvoiceController::class, 'update']);
            Route::delete('/purchases/{purchaseInvoice}', [PurchaseInvoiceController::class, 'destroy']);
            Route::post('/purchases/{purchaseInvoice}/post', [PurchaseInvoiceController::class, 'post']);
            Route::post('/purchases/{purchaseInvoice}/payments', [PurchaseInvoiceController::class, 'storePayment']);

            Route::get('/purchase-returns', [PurchaseReturnController::class, 'index']);
            Route::get('/purchase-returns/batches', [PurchaseReturnController::class, 'returnableBatches']);
            Route::get('/purchase-returns/invoices/{purchaseInvoice}/returnable-items', [PurchaseReturnController::class, 'returnableInvoiceItems']);
            Route::post('/purchase-returns', [PurchaseReturnController::class, 'store']);
            Route::get('/purchase-returns/{invoiceReturn}', [PurchaseReturnController::class, 'show']);
            Route::put('/purchase-returns/{invoiceReturn}', [PurchaseReturnController::class, 'update']);
            Route::delete('/purchase-returns/{invoiceReturn}', [PurchaseReturnController::class, 'destroy']);
            Route::post('/purchase-returns/{invoiceReturn}/post', [PurchaseReturnController::class, 'post']);
            Route::post('/purchase-returns/{invoiceReturn}/payments', [PurchaseReturnController::class, 'storePayment']);

            Route::get('/sales', [SalesInvoiceController::class, 'index']);
            Route::get('/sales/unbilled-cases', [SalesInvoiceController::class, 'unbilledCases']);
            Route::get('/sales/cases/{case}/unbilled-items', [SalesInvoiceController::class, 'unbilledCaseItems']);
            Route::get('/sales/reproductive-cases/{reproductiveCase}/unbilled-items', [SalesInvoiceController::class, 'unbilledReproductiveCaseItems']);
            Route::post('/sales', [SalesInvoiceController::class, 'store']);
            Route::get('/sales/{salesInvoice}', [SalesInvoiceController::class, 'show']);
            Route::put('/sales/{salesInvoice}', [SalesInvoiceController::class, 'update']);
            Route::delete('/sales/{salesInvoice}', [SalesInvoiceController::class, 'destroy']);
            Route::post('/sales/{salesInvoice}/post', [SalesInvoiceController::class, 'post']);
            Route::post('/sales/{salesInvoice}/payments', [SalesInvoiceController::class, 'storePayment']);

            // High-Precision Fractional Inventory Engine
            Route::get('/inventory/products', [ProductController::class, 'index']);
            Route::post('/inventory/products', [ProductController::class, 'store']);
            Route::get('/inventory/products/{product}', [ProductController::class, 'show']);
            Route::put('/inventory/products/{product}', [ProductController::class, 'update']);
            Route::delete('/inventory/products/{product}', [ProductController::class, 'destroy']);
            Route::get('/inventory/products/{product}/stock', InventoryStockController::class);
            Route::get('/inventory/movements', InventoryMovementsController::class);
            Route::post('/inventory/receive', InventoryReceiveController::class);
            Route::get('/qty-adjustments', [QtyAdjustmentController::class, 'index']);
            Route::post('/qty-adjustments', [QtyAdjustmentController::class, 'store']);

            // State-Modifying Inventory Movements (Protected by Idempotency Key)
            Route::middleware('idempotent')->group(function (): void {
                Route::post('/inventory/consume', InventoryConsumeController::class);
                Route::post('/inventory/waste', InventoryWasteController::class);
            });
        });
    });
});
