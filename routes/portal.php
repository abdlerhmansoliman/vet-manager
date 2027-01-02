<?php

declare(strict_types=1);

use App\Http\Controllers\Portal\AuthController;
use App\Http\Controllers\Portal\ClientController;
use App\Http\Controllers\Portal\ClinicalCaseController;
use App\Http\Controllers\Portal\ClinicalPlanController;
use App\Http\Controllers\Portal\ClinicServiceController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\DiscountController;
use App\Http\Controllers\Portal\InventoryController;
use App\Http\Controllers\Portal\MedicationScheduleController;
use App\Http\Controllers\Portal\NotificationController;
use App\Http\Controllers\Portal\PatientController;
use App\Http\Controllers\Portal\PdfController;
use App\Http\Controllers\Portal\PurchaseInvoiceController;
use App\Http\Controllers\Portal\PurchaseReturnController;
use App\Http\Controllers\Portal\QtyAdjustmentController;
use App\Http\Controllers\Portal\ReproductiveController;
use App\Http\Controllers\Portal\RoleController;
use App\Http\Controllers\Portal\SalesInvoiceController;
use App\Http\Controllers\Portal\SettingsController;
use App\Http\Controllers\Portal\StaffController;
use App\Http\Controllers\Portal\SupplierController;
use App\Http\Controllers\Portal\TaxController;
use App\Http\Controllers\Portal\VisitController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Clinic & Doctor Web Application Routes
|--------------------------------------------------------------------------
|
| Electronic medical records (EMR), patient files, clinical cases,
| SOAP visits, pharmacy stock, and staff management for veterinary clinics.
| Loaded with prefix: /portal
|
*/

// Public Ingress & Two-Step Authentication
Route::group([], function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('portal.login');
    Route::post('/login', [AuthController::class, 'authenticate']);
    Route::get('/login/discover', fn () => redirect()->route('portal.login'));
    Route::post('/login/discover', [AuthController::class, 'discover'])->name('portal.login.discover');
    Route::get('/login/select-clinic', fn () => redirect()->route('portal.login'));
    Route::post('/login/select-clinic', [AuthController::class, 'clinicSelected'])->name('portal.login.clinic-selected');
    Route::get('/login/authenticate', fn () => redirect()->route('portal.login'));
    Route::post('/login/authenticate', [AuthController::class, 'authenticate'])->name('portal.login.authenticate');
});

// Protected Clinic Operations (Scoped to Active Tenant)
Route::middleware(['auth:web', 'tenant'])->group(function (): void {
    // Session Controls
    Route::post('/logout', [AuthController::class, 'destroy'])->name('portal.logout');
    Route::post('/switch-clinic/{tenant?}', [AuthController::class, 'switchClinic'])->name('portal.switch-clinic');

    // Clinical Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('portal.dashboard');
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Level 1: Patients Registry & Medical Profiles (Cases ONLY, no visits/media)
    Route::get('/patients', [PatientController::class, 'index'])->name('portal.patients.index');
    Route::get('/patients/create', [PatientController::class, 'create'])->name('portal.patients.create');
    Route::post('/patients', [PatientController::class, 'store'])->name('portal.patients.store');
    Route::get('/patients/{patient}', [PatientController::class, 'show'])->name('portal.patients.show');
    Route::get('/patients/{patient}/edit', [PatientController::class, 'edit'])->name('portal.patients.edit');
    Route::put('/patients/{patient}', [PatientController::class, 'update'])->name('portal.patients.update');
    Route::post('/patients/{patient}/identification-form', [PatientController::class, 'uploadIdentificationForm'])->name('portal.patients.identification-form');

    // Level 2: Clinical Cases & Problem Umbrellas (Compact Visit Tiles ONLY, no media)
    Route::get('/cases/create', [ClinicalCaseController::class, 'create'])->name('portal.cases.create');
    Route::post('/cases', [ClinicalCaseController::class, 'store'])->name('portal.cases.store');
    Route::get('/cases/{case}', [ClinicalCaseController::class, 'show'])->name('portal.cases.show');
    Route::get('/cases/{case}/summary', [ClinicalCaseController::class, 'summary'])->name('portal.cases.summary');
    Route::get('/cases/{case}/summary/pdf', [PdfController::class, 'caseSummary'])->name('portal.cases.summary.pdf');
    Route::get('/cases/{case}/edit', [ClinicalCaseController::class, 'edit'])->name('portal.cases.edit');
    Route::put('/cases/{case}', [ClinicalCaseController::class, 'update'])->name('portal.cases.update');
    Route::get('/cases/{case}/pdf', [PdfController::class, 'case'])->name('portal.cases.pdf');

    // Medication Courses & Scheduled Doses (MAR)
    Route::get('/medication-record', [MedicationScheduleController::class, 'index'])->name('portal.medication-record.index');
    Route::post('/cases/{case}/medication-orders', [MedicationScheduleController::class, 'store'])->name('portal.cases.medication-orders.store');
    Route::post('/medication-orders/{medicationOrder}/discontinue', [MedicationScheduleController::class, 'discontinue'])->name('portal.medication-orders.discontinue');
    Route::post('/scheduled-doses/{scheduledDose}/administer', [MedicationScheduleController::class, 'administer'])->name('portal.scheduled-doses.administer');
    Route::post('/scheduled-doses/{scheduledDose}/skip', [MedicationScheduleController::class, 'skip'])->name('portal.scheduled-doses.skip');

    // Daily & Weekly Clinical Plan + Service Catalog
    Route::get('/clinical-plan', [ClinicalPlanController::class, 'index'])->name('portal.clinical-plan.index');
    Route::post('/cases/{case}/care-tasks', [ClinicalPlanController::class, 'storeTask'])->name('portal.cases.care-tasks.store');
    Route::post('/care-tasks/{careTask}/complete', [ClinicalPlanController::class, 'completeTask'])->name('portal.care-tasks.complete');
    Route::post('/care-tasks/{careTask}/reschedule', [ClinicalPlanController::class, 'rescheduleTask'])->name('portal.care-tasks.reschedule');
    Route::post('/care-tasks/{careTask}/skip', [ClinicalPlanController::class, 'skipTask'])->name('portal.care-tasks.skip');
    Route::post('/care-tasks/{careTask}/cancel-series', [ClinicalPlanController::class, 'cancelSeries'])->name('portal.care-tasks.cancel-series');

    Route::get('/services', [ClinicServiceController::class, 'index'])->name('portal.services.index');
    Route::post('/services', [ClinicServiceController::class, 'store'])->name('portal.services.store');
    Route::put('/services/{clinicService}', [ClinicServiceController::class, 'update'])->name('portal.services.update');
    Route::delete('/services/{clinicService}', [ClinicServiceController::class, 'destroy'])->name('portal.services.destroy');

    // Level 3: Clinical Visits (Exclusive Workspace for SOAP, eMAR Dosing & MinIO S3 Media)
    Route::get('/visits/create', [VisitController::class, 'create'])->name('portal.visits.create');
    Route::post('/visits', [VisitController::class, 'store'])->name('portal.visits.store');
    Route::get('/visits/{visit}', [VisitController::class, 'show'])->name('portal.visits.show');
    Route::post('/visits/{visit}/soap', [VisitController::class, 'storeSoap'])->name('portal.visits.soap');
    Route::post('/visits/{visit}/dose', [VisitController::class, 'administerDose'])->name('portal.visits.dose');
    Route::post('/visits/{visit}/media', [VisitController::class, 'uploadMedia'])->name('portal.visits.media');
    Route::post('/visits/{visit}/sign', [VisitController::class, 'sign'])->name('portal.visits.sign');
    Route::get('/visits/{visit}/edit', [VisitController::class, 'edit'])->name('portal.visits.edit');
    Route::put('/visits/{visit}', [VisitController::class, 'update'])->name('portal.visits.update');
    Route::get('/visits/{visit}/pdf', [PdfController::class, 'visit'])->name('portal.visits.pdf');

    // Reproductive Module (Parallel Level 2 & Level 3 Track)
    Route::get('/reproductive', [ReproductiveController::class, 'index'])->name('portal.reproductive.index');
    Route::get('/reproductive/create', [ReproductiveController::class, 'create'])->name('portal.reproductive.create');
    Route::post('/reproductive', [ReproductiveController::class, 'store'])->name('portal.reproductive.store');
    Route::get('/reproductive/{reproductiveCase}', [ReproductiveController::class, 'show'])->name('portal.reproductive.show');
    Route::get('/reproductive/{reproductiveCase}/edit', [ReproductiveController::class, 'edit'])->name('portal.reproductive.edit');
    Route::put('/reproductive/{reproductiveCase}', [ReproductiveController::class, 'update'])->name('portal.reproductive.update');
    Route::delete('/reproductive/{reproductiveCase}', [ReproductiveController::class, 'destroy'])->name('portal.reproductive.destroy');
    Route::get('/reproductive/{reproductiveCase}/pdf', [PdfController::class, 'reproductiveCase'])->name('portal.reproductive.pdf');

    Route::post('/reproductive/{reproductiveCase}/visits', [ReproductiveController::class, 'storeVisit'])->name('portal.reproductive.visits.store');
    Route::put('/reproductive-visits/{reproductiveVisit}', [ReproductiveController::class, 'updateVisit'])->name('portal.reproductive.visits.update');
    Route::post('/reproductive-visits/{reproductiveVisit}/sign', [ReproductiveController::class, 'signVisit'])->name('portal.reproductive.visits.sign');
    Route::delete('/reproductive-visits/{reproductiveVisit}', [ReproductiveController::class, 'destroyVisit'])->name('portal.reproductive.visits.destroy');
    Route::post('/reproductive-visits/{reproductiveVisit}/images', [ReproductiveController::class, 'uploadImage'])->name('portal.reproductive.visits.images.store');
    Route::delete('/reproductive-visits/{reproductiveVisit}/images/{image}', [ReproductiveController::class, 'deleteImage'])->name('portal.reproductive.visits.images.destroy');
    Route::post('/reproductive-visits/{reproductiveVisit}/doses', [ReproductiveController::class, 'administerDose'])->name('portal.reproductive.visits.doses.store');

    // Client Directory
    Route::get('/clients', [ClientController::class, 'index'])->name('portal.clients.index');
    Route::get('/clients/create', [ClientController::class, 'create'])->name('portal.clients.create');
    Route::post('/clients', [ClientController::class, 'store'])->name('portal.clients.store');
    Route::post('/clients/quick', [ClientController::class, 'quickStore'])->name('portal.clients.quick-store');
    Route::get('/clients/{client}', [ClientController::class, 'show'])->name('portal.clients.show');
    Route::post('/clients/{client}/attachments', [ClientController::class, 'uploadAttachment'])->name('portal.clients.attachments.store');
    Route::delete('/clients/{client}/attachments/{image}', [ClientController::class, 'deleteAttachment'])->name('portal.clients.attachments.destroy');
    Route::get('/clients/{client}/edit', [ClientController::class, 'edit'])->name('portal.clients.edit');
    Route::put('/clients/{client}', [ClientController::class, 'update'])->name('portal.clients.update');

    // Pharmacy & Inventory Movements
    Route::get('/inventory', [InventoryController::class, 'index'])->name('portal.inventory.index');
    Route::get('/inventory/movements', [InventoryController::class, 'movements'])->name('portal.inventory.movements');
    Route::get('/qty-adjustments', [QtyAdjustmentController::class, 'index'])->name('portal.qty-adjustments.index');
    Route::get('/qty-adjustments/create', [QtyAdjustmentController::class, 'create'])->name('portal.qty-adjustments.create');
    Route::post('/qty-adjustments', [QtyAdjustmentController::class, 'store'])->name('portal.qty-adjustments.store');
    Route::get('/inventory/create', [InventoryController::class, 'create'])->name('portal.inventory.create');
    Route::post('/inventory', [InventoryController::class, 'store'])->name('portal.inventory.store');
    Route::get('/inventory/receive', [InventoryController::class, 'receive'])->name('portal.inventory.receive');
    Route::post('/inventory/receive', [InventoryController::class, 'storeReceive'])->name('portal.inventory.store-receive');
    Route::get('/inventory/waste', [InventoryController::class, 'waste'])->name('portal.inventory.waste');
    Route::post('/inventory/waste', [InventoryController::class, 'storeWaste'])->name('portal.inventory.store-waste');
    Route::put('/inventory/batches/{batch}', [InventoryController::class, 'updateBatch'])->name('portal.inventory.batches.update');
    Route::get('/inventory/{product}', [InventoryController::class, 'show'])->name('portal.inventory.show');
    Route::get('/inventory/{product}/edit', [InventoryController::class, 'edit'])->name('portal.inventory.edit');
    Route::put('/inventory/{product}', [InventoryController::class, 'update'])->name('portal.inventory.update');

    // Staff Management
    Route::get('/staff', [StaffController::class, 'index'])->name('portal.staff.index');
    Route::get('/staff/create', [StaffController::class, 'create'])->name('portal.staff.create');
    Route::post('/staff', [StaffController::class, 'store'])->name('portal.staff.store');
    Route::post('/staff/{user}/toggle-availability', [StaffController::class, 'toggleAvailability'])->name('portal.staff.toggle-availability');
    Route::post('/staff/{user}/toggle-duty', [StaffController::class, 'toggleAvailability'])->name('portal.staff.toggle-duty');

    // Roles & Permissions Management
    Route::get('/roles', [RoleController::class, 'index'])->name('portal.roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('portal.roles.store');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->name('portal.roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('portal.roles.destroy');

    // Billing Foundations (Suppliers, Taxes, Discounts)
    Route::get('/suppliers', [SupplierController::class, 'index'])->name('portal.suppliers.index');
    Route::get('/suppliers/create', [SupplierController::class, 'create'])->name('portal.suppliers.create');
    Route::post('/suppliers', [SupplierController::class, 'store'])->name('portal.suppliers.store');
    Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('portal.suppliers.edit');
    Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('portal.suppliers.update');
    Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('portal.suppliers.destroy');

    Route::get('/taxes', [TaxController::class, 'index'])->name('portal.taxes.index');
    Route::post('/taxes', [TaxController::class, 'store'])->name('portal.taxes.store');
    Route::put('/taxes/{tax}', [TaxController::class, 'update'])->name('portal.taxes.update');
    Route::delete('/taxes/{tax}', [TaxController::class, 'destroy'])->name('portal.taxes.destroy');

    Route::get('/discounts', [DiscountController::class, 'index'])->name('portal.discounts.index');
    Route::post('/discounts', [DiscountController::class, 'store'])->name('portal.discounts.store');
    Route::put('/discounts/{discount}', [DiscountController::class, 'update'])->name('portal.discounts.update');
    Route::delete('/discounts/{discount}', [DiscountController::class, 'destroy'])->name('portal.discounts.destroy');

    Route::get('/purchases', [PurchaseInvoiceController::class, 'index'])->name('portal.purchases.index');
    Route::get('/purchases/create', [PurchaseInvoiceController::class, 'create'])->name('portal.purchases.create');
    Route::post('/purchases', [PurchaseInvoiceController::class, 'store'])->name('portal.purchases.store');
    Route::get('/purchases/{purchaseInvoice}', [PurchaseInvoiceController::class, 'show'])->name('portal.purchases.show');
    Route::get('/purchases/{purchaseInvoice}/edit', [PurchaseInvoiceController::class, 'edit'])->name('portal.purchases.edit');
    Route::put('/purchases/{purchaseInvoice}', [PurchaseInvoiceController::class, 'update'])->name('portal.purchases.update');
    Route::delete('/purchases/{purchaseInvoice}', [PurchaseInvoiceController::class, 'destroy'])->name('portal.purchases.destroy');
    Route::post('/purchases/{purchaseInvoice}/post', [PurchaseInvoiceController::class, 'post'])->name('portal.purchases.post');
    Route::post('/purchases/{purchaseInvoice}/payments', [PurchaseInvoiceController::class, 'storePayment'])->name('portal.purchases.payments.store');

    Route::get('/purchase-returns', [PurchaseReturnController::class, 'index'])->name('portal.purchase-returns.index');
    Route::get('/purchase-returns/create', [PurchaseReturnController::class, 'create'])->name('portal.purchase-returns.create');
    Route::get('/purchase-returns/invoices/{purchaseInvoice}/returnable-items', [PurchaseReturnController::class, 'returnableInvoiceItems'])->name('portal.purchase-returns.returnable-items');
    Route::post('/purchase-returns', [PurchaseReturnController::class, 'store'])->name('portal.purchase-returns.store');
    Route::get('/purchase-returns/{invoiceReturn}', [PurchaseReturnController::class, 'show'])->name('portal.purchase-returns.show');
    Route::get('/purchase-returns/{invoiceReturn}/edit', [PurchaseReturnController::class, 'edit'])->name('portal.purchase-returns.edit');
    Route::put('/purchase-returns/{invoiceReturn}', [PurchaseReturnController::class, 'update'])->name('portal.purchase-returns.update');
    Route::delete('/purchase-returns/{invoiceReturn}', [PurchaseReturnController::class, 'destroy'])->name('portal.purchase-returns.destroy');
    Route::post('/purchase-returns/{invoiceReturn}/post', [PurchaseReturnController::class, 'post'])->name('portal.purchase-returns.post');
    Route::post('/purchase-returns/{invoiceReturn}/payments', [PurchaseReturnController::class, 'storePayment'])->name('portal.purchase-returns.payments.store');

    Route::get('/sales', [SalesInvoiceController::class, 'index'])->name('portal.sales.index');
    Route::get('/sales/create', [SalesInvoiceController::class, 'create'])->name('portal.sales.create');
    Route::get('/sales/pharmacy/create', [SalesInvoiceController::class, 'createPharmacy'])->name('portal.sales.pharmacy.create');
    Route::get('/sales/unbilled-items', [SalesInvoiceController::class, 'unbilledItems'])->name('portal.sales.unbilled-items');
    Route::post('/sales', [SalesInvoiceController::class, 'store'])->name('portal.sales.store');
    Route::get('/sales/{salesInvoice}', [SalesInvoiceController::class, 'show'])->name('portal.sales.show');
    Route::get('/sales/{salesInvoice}/edit', [SalesInvoiceController::class, 'edit'])->name('portal.sales.edit');
    Route::put('/sales/{salesInvoice}', [SalesInvoiceController::class, 'update'])->name('portal.sales.update');
    Route::delete('/sales/{salesInvoice}', [SalesInvoiceController::class, 'destroy'])->name('portal.sales.destroy');
    Route::post('/sales/{salesInvoice}/post', [SalesInvoiceController::class, 'post'])->name('portal.sales.post');
    Route::post('/sales/{salesInvoice}/payments', [SalesInvoiceController::class, 'storePayment'])->name('portal.sales.payments.store');

    // Clinic Settings
    Route::get('/settings', [SettingsController::class, 'index'])->name('portal.settings.index');
    Route::put('/settings/clinic', [SettingsController::class, 'updateClinic'])->name('portal.settings.clinic.update');
    Route::post('/settings/clinic/logo', [SettingsController::class, 'uploadLogo'])->name('portal.settings.clinic.logo.store');
    Route::delete('/settings/clinic/logo', [SettingsController::class, 'deleteLogo'])->name('portal.settings.clinic.logo.destroy');

    // Internal Real-Time Notifications & Reverb Channel Authorization
    Route::get('/notifications', [NotificationController::class, 'index'])->name('portal.notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('portal.notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('portal.notifications.read-all');
    Route::post('/broadcasting/auth', fn (Request $request) => Broadcast::auth($request))->name('portal.broadcasting.auth');
});
