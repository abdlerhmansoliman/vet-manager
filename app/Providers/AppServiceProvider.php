<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\ClinicalCareTask;
use App\Models\DoseAdministration;
use App\Models\InvoiceReturn;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use App\Services\Tenancy\TenantUserProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantManager::class, fn (): TenantManager => new TenantManager);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap([
            'purchase_invoice' => PurchaseInvoice::class,
            'sales_invoice' => SalesInvoice::class,
            'invoice_return' => InvoiceReturn::class,
            'dose_administration' => DoseAdministration::class,
            'care_task' => ClinicalCareTask::class,
        ]);

        Auth::provider('tenant_eloquent', function (Application $app, array $config): TenantUserProvider {
            return new TenantUserProvider($app['hash'], $config['model']);
        });

        Gate::before(function ($user, string $ability): ?bool {
            if ($user instanceof User && str_contains($ability, '.')) {
                return $user->hasPermission($ability);
            }

            return null;
        });

        Queue::after(function (): void {
            if ($this->app->resolved(TenantManager::class)) {
                $this->app->make(TenantManager::class)->reset();
            }
        });

        Queue::failing(function (): void {
            if ($this->app->resolved(TenantManager::class)) {
                $this->app->make(TenantManager::class)->reset();
            }
        });
    }
}
