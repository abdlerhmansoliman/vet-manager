<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\InventoryProduct;
use App\Notifications\LowStockDetectedNotification;
use App\Notifications\NegativeStockDetectedNotification;
use App\Services\Notifications\TenantNotificationDispatcher;
use App\Settings\ClinicSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InventoryStockAlertService
{
    public function __construct(
        private readonly TenantNotificationDispatcher $dispatcher,
    ) {}

    /**
     * Resolve effective low-stock threshold (per-product reorder_threshold takes priority if > 0;
     * otherwise falls back to Tenant ClinicSettings low_stock_threshold).
     */
    public function resolveEffectiveThreshold(InventoryProduct $product): string
    {
        $clinicThreshold = '5.0000';
        $notifyOnLowStock = true;

        if (Schema::connection('tenant')->hasTable('settings')) {
            /** @var ClinicSettings $settings */
            $settings = app(ClinicSettings::class);
            $notifyOnLowStock = $settings->notify_on_low_stock;
            $clinicThreshold = bcadd((string) $settings->low_stock_threshold, '0', 4);
        }

        if (! $notifyOnLowStock) {
            return '0.0000';
        }

        if ($product->reorder_threshold !== null && bccomp((string) $product->reorder_threshold, '0.0000', 4) > 0) {
            return bcadd((string) $product->reorder_threshold, '0', 4);
        }

        return $clinicThreshold;
    }

    /**
     * Evaluate stock levels after an atomic deduction (must run inside the product row-lock transaction).
     */
    public function evaluateAfterDeduction(InventoryProduct $lockedProduct): void
    {
        $remaining = $lockedProduct->calculateAvailableUnexpiredStock();
        $productId = (string) $lockedProduct->id;
        $productName = (string) $lockedProduct->name;
        $sku = $lockedProduct->sku !== null ? (string) $lockedProduct->sku : null;
        $baseUnit = $lockedProduct->base_unit->value;
        $deficit = bcadd((string) ($lockedProduct->reconciliation_deficit ?? '0.0000'), '0', 4);

        if (bccomp($remaining, '0.0000', 4) < 0) {
            DB::connection('tenant')->afterCommit(function () use (
                $productId,
                $productName,
                $remaining,
                $deficit,
                $baseUnit,
                $sku
            ): void {
                $recipients = $this->dispatcher->adminAndHeadUsers();
                $this->dispatcher->send(
                    $recipients,
                    new NegativeStockDetectedNotification(
                        productId: $productId,
                        productName: $productName,
                        remainingStock: $remaining,
                        reconciliationDeficit: $deficit,
                        baseUnit: $baseUnit,
                        sku: $sku,
                    ),
                );
            });

            return;
        }

        $threshold = $this->resolveEffectiveThreshold($lockedProduct);

        if (
            bccomp($threshold, '0.0000', 4) > 0
            && bccomp($remaining, $threshold, 4) <= 0
            && $lockedProduct->low_stock_notified_at === null
        ) {
            $lockedProduct->low_stock_notified_at = now();
            $lockedProduct->save();

            DB::connection('tenant')->afterCommit(function () use (
                $productId,
                $productName,
                $remaining,
                $threshold,
                $baseUnit,
                $sku
            ): void {
                $recipients = $this->dispatcher->adminAndHeadUsers();
                $this->dispatcher->send(
                    $recipients,
                    new LowStockDetectedNotification(
                        productId: $productId,
                        productName: $productName,
                        remainingStock: $remaining,
                        threshold: $threshold,
                        baseUnit: $baseUnit,
                        sku: $sku,
                    ),
                );
            });
        }
    }

    /**
     * Reset anti-spam notification timestamp on stock replenishment if available stock rises strictly above threshold.
     */
    public function evaluateAfterReplenishment(InventoryProduct $lockedProduct): void
    {
        if ($lockedProduct->low_stock_notified_at === null) {
            return;
        }

        $available = $lockedProduct->calculateAvailableUnexpiredStock();
        $threshold = $this->resolveEffectiveThreshold($lockedProduct);

        if (bccomp($available, $threshold, 4) > 0) {
            $lockedProduct->low_stock_notified_at = null;
            $lockedProduct->save();
        }
    }
}
