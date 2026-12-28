<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('taxes', function (Blueprint $table): void {
            $table->string('type', 16)->default('percentage')->after('name');
            $table->decimal('rate', 12, 4)->default('0.0000')->change();
        });

        Schema::connection('tenant')->table('purchase_invoice_items', function (Blueprint $table): void {
            $table->string('tax_type', 16)->default('percentage')->after('tax_name');
            $table->decimal('tax_rate', 12, 4)->default('0.0000')->change();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('purchase_invoice_items', function (Blueprint $table): void {
            $table->dropColumn('tax_type');
            $table->decimal('tax_rate', 8, 4)->default('0.0000')->change();
        });

        Schema::connection('tenant')->table('taxes', function (Blueprint $table): void {
            $table->dropColumn('type');
            $table->decimal('rate', 8, 4)->default('0.0000')->change();
        });
    }
};
