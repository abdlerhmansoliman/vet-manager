<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\TenantStatus;
use App\Models\InventoryBatch;
use App\Models\InventoryProduct;
use App\Models\Tenant;
use App\Notifications\BatchExpiringSoonNotification;
use App\Services\Notifications\TenantNotificationDispatcher;
use App\Services\Tenancy\TenantManager;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CheckExpiringBatchesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'inventory:check-expiring-batches
                            {--days=30 : Number of days ahead to scan for expiring batches}
                            {--tenant= : Optional UUID or slug of a single tenant}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notify clinic owners and head vets about inventory batches expiring within N days';

    public function __construct(
        private readonly TenantManager $tenantManager,
        private readonly TenantNotificationDispatcher $dispatcher,
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $tenantIdentifier = $this->option('tenant');

        $query = Tenant::query()->where('status', TenantStatus::Active);

        if (is_string($tenantIdentifier) && $tenantIdentifier !== '') {
            $query->where(function ($q) use ($tenantIdentifier): void {
                $q->where('id', $tenantIdentifier)
                    ->orWhere('slug', $tenantIdentifier);
            });
        }

        $tenants = $query->get();
        $today = Carbon::today();
        $cutoff = Carbon::today()->addDays($days);
        $notifiedBatches = 0;

        foreach ($tenants as $tenant) {
            try {
                $this->tenantManager->switch($tenant);

                if (
                    ! Schema::connection('tenant')->hasTable('notifications')
                    || ! Schema::connection('tenant')->hasTable('inventory_batches')
                    || ! Schema::connection('tenant')->hasColumn('inventory_batches', 'expiry_notified_at')
                ) {
                    continue;
                }

                $recipients = $this->dispatcher->adminAndHeadUsers();
                if ($recipients->isEmpty()) {
                    continue;
                }

                $batches = InventoryBatch::query()
                    ->with('product')
                    ->whereHas('product')
                    ->where('current_base_balance', '>', 0)
                    ->whereNotNull('expiration_date')
                    ->whereDate('expiration_date', '>=', $today->toDateString())
                    ->whereDate('expiration_date', '<=', $cutoff->toDateString())
                    ->whereNull('expiry_notified_at')
                    ->get();

                foreach ($batches as $batch) {
                    $product = $batch->product;
                    if (! $product instanceof InventoryProduct || $batch->expiration_date === null) {
                        continue;
                    }

                    $expirationDate = Carbon::parse($batch->expiration_date)->startOfDay();
                    $daysRemaining = (int) $today->diffInDays($expirationDate, false);

                    $batch->expiry_notified_at = now();
                    $batch->save();

                    $this->dispatcher->send(
                        $recipients,
                        new BatchExpiringSoonNotification(
                            batchId: (string) $batch->id,
                            productId: (string) $product->id,
                            productName: (string) $product->name,
                            batchNumber: (string) $batch->batch_number,
                            expirationDate: $expirationDate->toDateString(),
                            daysRemaining: max(0, $daysRemaining),
                            currentBaseBalance: bcadd((string) $batch->current_base_balance, '0', 4),
                            baseUnit: $product->base_unit->value,
                        ),
                    );

                    $notifiedBatches++;
                }
            } catch (Throwable $e) {
                report($e);
                $this->error("Failed scanning tenant [{$tenant->slug}]: {$e->getMessage()}");
            } finally {
                $this->tenantManager->reset();
            }
        }

        $this->info("Scanned {$tenants->count()} tenant(s); notified {$notifiedBatches} expiring batch(es).");

        return self::SUCCESS;
    }
}
