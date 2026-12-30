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
        Schema::connection('tenant')->table('clinic_services', function (Blueprint $table): void {
            $table->foreignUuid('tax_id')->nullable()->after('default_price')->constrained('taxes')->nullOnDelete();
        });

        Schema::connection('tenant')->create('sales_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('invoice_number', 64)->unique();
            $table->foreignUuid('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignUuid('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->foreignUuid('case_id')->nullable()->constrained('cases')->nullOnDelete();
            $table->foreignUuid('reproductive_case_id')->nullable()->constrained('reproductive_cases')->nullOnDelete();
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

            $table->index(['client_id', 'invoice_date'], 'idx_sinv_client_date');
            $table->index(['case_id', 'deleted_at'], 'idx_sinv_case_deleted');
            $table->index(['reproductive_case_id', 'deleted_at'], 'idx_sinv_repro_deleted');
        });

        Schema::connection('tenant')->create('sales_invoice_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sales_invoice_id')->constrained('sales_invoices')->cascadeOnDelete();
            $table->string('item_type', 32);
            $table->string('billable_type', 64)->nullable();
            $table->uuid('billable_id')->nullable();
            $table->foreignUuid('product_id')->nullable()->constrained('inventory_products')->restrictOnDelete();
            $table->foreignUuid('clinic_service_id')->nullable()->constrained('clinic_services')->restrictOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 4);
            $table->string('unit_label', 32)->nullable();
            $table->decimal('unit_price', 12, 4)->default('0.0000');
            $table->foreignUuid('tax_id')->nullable()->constrained('taxes')->nullOnDelete();
            $table->string('tax_name', 191)->nullable();
            $table->string('tax_type', 16)->default('percentage');
            $table->decimal('tax_rate', 8, 4)->default('0.0000');
            $table->decimal('tax_amount', 12, 4)->default('0.0000');
            $table->decimal('line_subtotal', 12, 4)->default('0.0000');
            $table->decimal('line_total', 12, 4)->default('0.0000');
            $table->boolean('deducts_inventory')->default(false);
            $table->timestamps();

            $table->index(['billable_type', 'billable_id'], 'idx_sinv_items_billable');
        });

        if (DB::connection('tenant')->getDriverName() === 'mysql') {
            DB::connection('tenant')->statement(
                'ALTER TABLE sales_invoices ADD CONSTRAINT chk_sinv_amounts_non_negative CHECK (subtotal >= 0 AND discount_value >= 0 AND discount_amount >= 0 AND tax_amount >= 0 AND total_amount >= 0 AND paid_amount >= 0)'
            );
            DB::connection('tenant')->statement(
                'ALTER TABLE sales_invoice_items ADD CONSTRAINT chk_sinv_item_positive_qty CHECK (quantity > 0)'
            );
            DB::connection('tenant')->statement(
                'ALTER TABLE sales_invoice_items ADD CONSTRAINT chk_sinv_item_non_negative_money CHECK (unit_price >= 0 AND tax_rate >= 0 AND tax_amount >= 0 AND line_subtotal >= 0 AND line_total >= 0)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection('tenant')->getDriverName() === 'mysql') {
            DB::connection('tenant')->statement('ALTER TABLE sales_invoice_items DROP CONSTRAINT chk_sinv_item_non_negative_money');
            DB::connection('tenant')->statement('ALTER TABLE sales_invoice_items DROP CONSTRAINT chk_sinv_item_positive_qty');
            DB::connection('tenant')->statement('ALTER TABLE sales_invoices DROP CONSTRAINT chk_sinv_amounts_non_negative');
        }

        Schema::connection('tenant')->dropIfExists('sales_invoice_items');
        Schema::connection('tenant')->dropIfExists('sales_invoices');

        Schema::connection('tenant')->table('clinic_services', function (Blueprint $table): void {
            $table->dropForeign(['tax_id']);
            $table->dropColumn('tax_id');
        });
    }
};
