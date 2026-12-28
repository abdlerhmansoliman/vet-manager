<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('tenant')->table('inventory_products', function (Blueprint $table): void {
            $table->foreignUuid('tax_id')->nullable()->after('packaging_factor')->constrained('taxes')->nullOnDelete();
            $table->decimal('default_purchase_price', 12, 4)->nullable()->after('tax_id');
            $table->decimal('selling_price', 12, 4)->nullable()->after('default_purchase_price');
        });

        Schema::connection('tenant')->create('purchase_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('invoice_number', 64)->unique();
            $table->string('supplier_invoice_number', 100)->nullable();
            $table->foreignUuid('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('invoice_date')->index();
            $table->date('due_date')->nullable()->index();
            $table->string('status', 24)->default('draft')->index();
            $table->decimal('subtotal', 12, 4)->default('0.0000');
            $table->foreignUuid('discount_id')->nullable()->constrained('discounts')->nullOnDelete();
            $table->string('discount_type', 16)->nullable();
            $table->decimal('discount_value', 12, 4)->default('0.0000');
            $table->decimal('discount_amount', 12, 4)->default('0.0000');
            $table->decimal('tax_amount', 12, 4)->default('0.0000');
            $table->decimal('total_amount', 12, 4)->default('0.0000');
            $table->decimal('paid_amount', 12, 4)->default('0.0000');
            $table->string('payment_status', 24)->default('unpaid')->index();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('posted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['supplier_id', 'invoice_date'], 'idx_pinv_supplier_date');
        });

        Schema::connection('tenant')->create('purchase_invoice_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_invoice_id')->constrained('purchase_invoices')->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained('inventory_products')->restrictOnDelete();
            $table->string('batch_number', 100)->nullable();
            $table->date('expiration_date')->nullable();
            $table->unsignedInteger('containers_count')->default(1);
            $table->decimal('base_quantity_per_container', 12, 4)->default('1.0000');
            $table->decimal('unit_price', 12, 4)->default('0.0000');
            $table->foreignUuid('tax_id')->nullable()->constrained('taxes')->nullOnDelete();
            $table->string('tax_name', 191)->nullable();
            $table->decimal('tax_rate', 8, 4)->default('0.0000');
            $table->decimal('tax_amount', 12, 4)->default('0.0000');
            $table->decimal('line_subtotal', 12, 4)->default('0.0000');
            $table->decimal('line_total', 12, 4)->default('0.0000');
            $table->foreignUuid('inventory_batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
            $table->timestamps();
        });

        Schema::connection('tenant')->create('purchase_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_invoice_id')->constrained('purchase_invoices')->restrictOnDelete();
            $table->decimal('amount', 12, 4);
            $table->date('payment_date')->index();
            $table->string('payment_method', 32)->default('cash');
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        if (DB::connection('tenant')->getDriverName() === 'mysql') {
            DB::connection('tenant')->statement(
                'ALTER TABLE inventory_products ADD CONSTRAINT chk_product_default_purchase_price CHECK (default_purchase_price IS NULL OR default_purchase_price >= 0)'
            );
            DB::connection('tenant')->statement(
                'ALTER TABLE inventory_products ADD CONSTRAINT chk_product_selling_price CHECK (selling_price IS NULL OR selling_price >= 0)'
            );
            DB::connection('tenant')->statement(
                'ALTER TABLE purchase_invoices ADD CONSTRAINT chk_pinv_amounts_non_negative CHECK (subtotal >= 0 AND discount_value >= 0 AND discount_amount >= 0 AND tax_amount >= 0 AND total_amount >= 0 AND paid_amount >= 0)'
            );
            DB::connection('tenant')->statement(
                'ALTER TABLE purchase_invoice_items ADD CONSTRAINT chk_pinv_item_positive_qty CHECK (containers_count > 0 AND base_quantity_per_container > 0)'
            );
            DB::connection('tenant')->statement(
                'ALTER TABLE purchase_invoice_items ADD CONSTRAINT chk_pinv_item_non_negative_money CHECK (unit_price >= 0 AND tax_rate >= 0 AND tax_amount >= 0 AND line_subtotal >= 0 AND line_total >= 0)'
            );
            DB::connection('tenant')->statement(
                'ALTER TABLE purchase_payments ADD CONSTRAINT chk_purchase_payment_positive CHECK (amount > 0)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection('tenant')->getDriverName() === 'mysql') {
            DB::connection('tenant')->statement('ALTER TABLE purchase_payments DROP CONSTRAINT chk_purchase_payment_positive');
            DB::connection('tenant')->statement('ALTER TABLE purchase_invoice_items DROP CONSTRAINT chk_pinv_item_non_negative_money');
            DB::connection('tenant')->statement('ALTER TABLE purchase_invoice_items DROP CONSTRAINT chk_pinv_item_positive_qty');
            DB::connection('tenant')->statement('ALTER TABLE purchase_invoices DROP CONSTRAINT chk_pinv_amounts_non_negative');
            DB::connection('tenant')->statement('ALTER TABLE inventory_products DROP CONSTRAINT chk_product_selling_price');
            DB::connection('tenant')->statement('ALTER TABLE inventory_products DROP CONSTRAINT chk_product_default_purchase_price');
        }

        Schema::connection('tenant')->dropIfExists('purchase_payments');
        Schema::connection('tenant')->dropIfExists('purchase_invoice_items');
        Schema::connection('tenant')->dropIfExists('purchase_invoices');

        Schema::connection('tenant')->table('inventory_products', function (Blueprint $table): void {
            $table->dropForeign(['tax_id']);
            $table->dropColumn(['tax_id', 'default_purchase_price', 'selling_price']);
        });
    }
};
