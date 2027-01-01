<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('inventory_batches', function (Blueprint $table): void {
            $table->string('source_type', 32)->default('qty_adjust')->index()->after('product_id');
        });

        Schema::connection('tenant')->table('inventory_movement_ledger', function (Blueprint $table): void {
            $table->string('source_type', 32)->nullable()->index()->after('movement_type');
        });

        // Backfill existing batches that originated from purchase_invoice_items
        $conn = DB::connection('tenant');
        if (Schema::connection('tenant')->hasTable('purchase_invoice_items')) {
            $batchIds = $conn->table('purchase_invoice_items')
                ->whereNotNull('inventory_batch_id')
                ->distinct()
                ->pluck('inventory_batch_id')
                ->all();

            if ($batchIds !== []) {
                $conn->table('inventory_batches')
                    ->whereIn('id', $batchIds)
                    ->update(['source_type' => 'purchase_invoice']);
            }
        }

        Schema::connection('tenant')->create('qty_adjustments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained('inventory_products')->restrictOnDelete();
            $table->foreignUuid('inventory_batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
            $table->string('adjustment_type', 24)->index();
            $table->string('batch_number', 100);
            $table->date('expiration_date')->nullable();
            $table->unsignedInteger('containers_count');
            $table->decimal('base_quantity_per_container', 12, 4);
            $table->decimal('total_base_quantity', 12, 4);
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->text('reason');
            $table->foreignUuid('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['adjustment_type', 'created_at'], 'idx_qty_adj_type_created');
            $table->index(['product_id', 'created_at'], 'idx_qty_adj_product_created');
        });

        if ($conn->getDriverName() === 'mysql') {
            $conn->statement(
                'ALTER TABLE qty_adjustments ADD CONSTRAINT chk_qty_adj_positive CHECK (containers_count > 0 AND base_quantity_per_container > 0 AND total_base_quantity > 0)'
            );
            $conn->statement(
                'ALTER TABLE qty_adjustments ADD CONSTRAINT chk_qty_adj_cost_non_negative CHECK (unit_cost IS NULL OR unit_cost >= 0)'
            );
        }
    }

    public function down(): void
    {
        $conn = DB::connection('tenant');
        if ($conn->getDriverName() === 'mysql') {
            $conn->statement('ALTER TABLE qty_adjustments DROP CONSTRAINT chk_qty_adj_cost_non_negative');
            $conn->statement('ALTER TABLE qty_adjustments DROP CONSTRAINT chk_qty_adj_positive');
        }

        Schema::connection('tenant')->dropIfExists('qty_adjustments');

        Schema::connection('tenant')->table('inventory_movement_ledger', function (Blueprint $table): void {
            $table->dropIndex(['source_type']);
            $table->dropColumn('source_type');
        });

        Schema::connection('tenant')->table('inventory_batches', function (Blueprint $table): void {
            $table->dropIndex(['source_type']);
            $table->dropColumn('source_type');
        });
    }
};
