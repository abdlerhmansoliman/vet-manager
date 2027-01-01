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
        Schema::connection('tenant')->table('purchase_invoices', function (Blueprint $table): void {
            $table->string('return_status', 16)->default('none')->index()->after('status');
            $table->decimal('returned_amount', 12, 4)->default('0.0000')->after('total_amount');
        });

        Schema::connection('tenant')->create('invoice_returns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('return_number', 64)->unique();
            $table->string('return_type', 16)->index();
            $table->string('return_mode', 24)->index();

            $table->foreignUuid('purchase_invoice_id')->nullable()->constrained('purchase_invoices')->restrictOnDelete();
            $table->foreignUuid('sales_invoice_id')->nullable()->constrained('sales_invoices')->restrictOnDelete();
            $table->foreignUuid('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            $table->foreignUuid('client_id')->nullable()->constrained('clients')->restrictOnDelete();
            $table->string('customer_name', 191)->nullable();
            $table->string('customer_phone', 64)->nullable();

            $table->date('return_date')->index();
            $table->string('status', 16)->default('draft')->index();

            $table->decimal('subtotal', 12, 4)->default('0.0000');
            $table->foreignUuid('discount_id')->nullable()->constrained('discounts')->nullOnDelete();
            $table->string('discount_type', 16)->nullable();
            $table->decimal('discount_value', 12, 4)->default('0.0000');
            $table->decimal('discount_amount', 12, 4)->default('0.0000');
            $table->decimal('tax_amount', 12, 4)->default('0.0000');
            $table->decimal('total_amount', 12, 4)->default('0.0000');
            $table->decimal('credit_applied_amount', 12, 4)->default('0.0000');
            $table->decimal('refundable_amount', 12, 4)->default('0.0000');
            $table->decimal('paid_amount', 12, 4)->default('0.0000');
            $table->string('payment_status', 16)->default('unpaid')->index();

            $table->text('reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('posted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['return_type', 'return_date'], 'idx_inv_ret_type_date');
            $table->index(['return_type', 'status'], 'idx_inv_ret_status');
            $table->index(['purchase_invoice_id', 'status'], 'idx_inv_ret_purchase_inv');
            $table->index(['sales_invoice_id', 'status'], 'idx_inv_ret_sales_inv');
            $table->index(['supplier_id', 'return_date'], 'idx_inv_ret_supplier');
        });

        Schema::connection('tenant')->create('invoice_return_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('invoice_return_id')->constrained('invoice_returns')->cascadeOnDelete();
            $table->foreignUuid('purchase_invoice_item_id')->nullable()->constrained('purchase_invoice_items')->restrictOnDelete();
            $table->foreignUuid('sales_invoice_item_id')->nullable()->constrained('sales_invoice_items')->restrictOnDelete();
            $table->foreignUuid('product_id')->nullable()->constrained('inventory_products')->restrictOnDelete();
            $table->foreignUuid('inventory_batch_id')->nullable()->constrained('inventory_batches')->restrictOnDelete();
            $table->string('batch_number', 100)->nullable();
            $table->date('expiration_date')->nullable();
            $table->string('description', 255);
            $table->unsignedInteger('containers_count')->nullable();
            $table->decimal('quantity', 12, 4);
            $table->decimal('base_quantity_per_container', 12, 4)->nullable();
            $table->decimal('unit_price', 12, 4)->default('0.0000');
            $table->decimal('discount_amount', 12, 4)->default('0.0000');
            $table->foreignUuid('tax_id')->nullable()->constrained('taxes')->nullOnDelete();
            $table->string('tax_name', 191)->nullable();
            $table->string('tax_type', 16)->default('percentage');
            $table->decimal('tax_rate', 8, 4)->default('0.0000');
            $table->decimal('tax_amount', 12, 4)->default('0.0000');
            $table->decimal('line_subtotal', 12, 4)->default('0.0000');
            $table->decimal('line_total', 12, 4)->default('0.0000');
            $table->boolean('affects_inventory')->default(true);
            $table->timestamps();

            $table->index('invoice_return_id', 'idx_inv_ret_items_ret');
            $table->index('purchase_invoice_item_id', 'idx_inv_ret_items_pinv_item');
            $table->index('inventory_batch_id', 'idx_inv_ret_items_batch');
        });

        $conn = DB::connection('tenant');
        if ($conn->getDriverName() === 'mysql') {
            $conn->statement(
                'ALTER TABLE purchase_invoices ADD CONSTRAINT chk_pinv_returned_non_negative CHECK (returned_amount >= 0)'
            );
            $conn->statement(
                'ALTER TABLE invoice_returns ADD CONSTRAINT chk_inv_ret_amounts_non_negative CHECK (subtotal >= 0 AND discount_value >= 0 AND discount_amount >= 0 AND tax_amount >= 0 AND total_amount >= 0 AND credit_applied_amount >= 0 AND refundable_amount >= 0 AND paid_amount >= 0)'
            );
            $conn->statement(
                'ALTER TABLE invoice_return_items ADD CONSTRAINT chk_inv_ret_item_positive_qty CHECK (quantity > 0 AND (containers_count IS NULL OR containers_count > 0))'
            );
            $conn->statement(
                'ALTER TABLE invoice_return_items ADD CONSTRAINT chk_inv_ret_item_non_negative_money CHECK (unit_price >= 0 AND discount_amount >= 0 AND tax_rate >= 0 AND tax_amount >= 0 AND line_subtotal >= 0 AND line_total >= 0)'
            );
        }
    }

    public function down(): void
    {
        $conn = DB::connection('tenant');
        if ($conn->getDriverName() === 'mysql') {
            $conn->statement('ALTER TABLE invoice_return_items DROP CONSTRAINT chk_inv_ret_item_non_negative_money');
            $conn->statement('ALTER TABLE invoice_return_items DROP CONSTRAINT chk_inv_ret_item_positive_qty');
            $conn->statement('ALTER TABLE invoice_returns DROP CONSTRAINT chk_inv_ret_amounts_non_negative');
            $conn->statement('ALTER TABLE purchase_invoices DROP CONSTRAINT chk_pinv_returned_non_negative');
        }

        Schema::connection('tenant')->dropIfExists('invoice_return_items');
        Schema::connection('tenant')->dropIfExists('invoice_returns');

        Schema::connection('tenant')->table('purchase_invoices', function (Blueprint $table): void {
            $table->dropIndex(['return_status']);
            $table->dropColumn(['return_status', 'returned_amount']);
        });
    }
};
