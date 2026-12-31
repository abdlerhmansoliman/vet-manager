<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('tenant')->table('sales_invoices', function (Blueprint $table): void {
            $table->dropForeign(['client_id']);
        });

        Schema::connection('tenant')->table('sales_invoices', function (Blueprint $table): void {
            $table->string('sale_type', 24)->default('clinical')->index()->after('invoice_number');
            $table->uuid('client_id')->nullable()->change();
            $table->string('customer_name', 191)->nullable()->after('client_id');
            $table->string('customer_phone', 64)->nullable()->after('customer_name');
            $table->index(['sale_type', 'invoice_date'], 'idx_sinv_sale_type_date');
        });

        Schema::connection('tenant')->table('sales_invoices', function (Blueprint $table): void {
            $table->foreign('client_id')->references('id')->on('clients')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('sales_invoices', function (Blueprint $table): void {
            $table->dropIndex('idx_sinv_sale_type_date');
            $table->dropIndex(['sale_type']);
            $table->dropColumn(['sale_type', 'customer_name', 'customer_phone']);
        });
    }
};
