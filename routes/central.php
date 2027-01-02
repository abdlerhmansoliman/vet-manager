<?php

declare(strict_types=1);

use App\Http\Controllers\Landlord\AdminUserController;
use App\Http\Controllers\Landlord\AuthController;
use App\Http\Controllers\Landlord\DashboardController;
use App\Http\Controllers\Landlord\PlanController;
use App\Http\Controllers\Landlord\ProfileController;
use App\Http\Controllers\Landlord\SubscriptionController;
use App\Http\Middleware\EnsureLandlordSuperAdmin;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Central / Landlord Routes
|--------------------------------------------------------------------------
|
| Dedicated routes for platform superadministrators managing tenancy,
| infrastructure, subscriptions, and clinic provisioning.
| Loaded with prefix: /central
|
*/

// Guest Landlord Authentication Routes
Route::middleware('guest:landlord')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('landlord.login');
    Route::post('/login', [AuthController::class, 'store'])->name('landlord.login.store');
});

// Protected Landlord Superadmin Routes
Route::middleware('auth:landlord')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('landlord.logout');

    Route::get('/', [DashboardController::class, 'index'])->name('landlord.dashboard');
    Route::get('/tenants/create', [DashboardController::class, 'create'])->name('landlord.tenants.create');
    Route::post('/tenants', [DashboardController::class, 'store'])->name('landlord.tenants.store');
    Route::post('/tenants/migrate-all', [DashboardController::class, 'migrateAll'])->name('landlord.tenants.migrate-all');
    Route::get('/tenants/{tenant}', [DashboardController::class, 'show'])->name('landlord.tenants.show');
    Route::get('/tenants/{tenant}/edit', [DashboardController::class, 'edit'])->name('landlord.tenants.edit');
    Route::put('/tenants/{tenant}', [DashboardController::class, 'update'])->name('landlord.tenants.update');
    Route::patch('/tenants/{tenant}/status', [DashboardController::class, 'toggleStatus'])->name('landlord.tenants.toggle-status');
    Route::post('/tenants/{tenant}/migrate', [DashboardController::class, 'migrate'])->name('landlord.tenants.migrate');
    Route::delete('/tenants/{tenant}', [DashboardController::class, 'destroy'])->name('landlord.tenants.destroy');

    // Subscription Plans & Tenant Subscriptions
    Route::get('/plans', [PlanController::class, 'index'])->name('landlord.plans.index');
    Route::get('/plans/create', [PlanController::class, 'create'])->name('landlord.plans.create');
    Route::post('/plans', [PlanController::class, 'store'])->name('landlord.plans.store');
    Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->name('landlord.plans.edit');
    Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('landlord.plans.update');
    Route::patch('/plans/{plan}/toggle', [PlanController::class, 'toggle'])->name('landlord.plans.toggle');

    Route::post('/tenants/{tenant}/subscriptions', [SubscriptionController::class, 'store'])->name('landlord.tenants.subscriptions.store');
    Route::patch('/subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->name('landlord.subscriptions.cancel');

    // Authenticated Landlord Profile & Security
    Route::get('/profile', [ProfileController::class, 'edit'])->name('landlord.profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('landlord.profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('landlord.profile.password.update');

    // SuperAdmin-only Central Administrators Management
    Route::middleware(EnsureLandlordSuperAdmin::class)->group(function (): void {
        Route::get('/admins', [AdminUserController::class, 'index'])->name('landlord.admins.index');
        Route::get('/admins/create', [AdminUserController::class, 'create'])->name('landlord.admins.create');
        Route::post('/admins', [AdminUserController::class, 'store'])->name('landlord.admins.store');
        Route::get('/admins/{admin}/edit', [AdminUserController::class, 'edit'])->name('landlord.admins.edit');
        Route::put('/admins/{admin}', [AdminUserController::class, 'update'])->name('landlord.admins.update');
        Route::patch('/admins/{admin}/toggle', [AdminUserController::class, 'toggle'])->name('landlord.admins.toggle');
        Route::delete('/admins/{admin}', [AdminUserController::class, 'destroy'])->name('landlord.admins.destroy');
    });
});
