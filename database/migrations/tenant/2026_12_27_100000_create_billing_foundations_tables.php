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
        Schema::connection('tenant')->create('suppliers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 191)->index();
            $table->string('contact_person', 191)->nullable();
            $table->string('phone', 32)->nullable()->index();
            $table->string('email', 191)->nullable();
            $table->text('address')->nullable();
            $table->string('tax_number', 64)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('updated_at', 'idx_suppliers_updated_at');
        });

        Schema::connection('tenant')->create('taxes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 191)->index();
            $table->decimal('rate', 8, 4)->default('0.0000');
            $table->string('scope', 16)->default('both')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index('updated_at', 'idx_taxes_updated_at');
        });

        Schema::connection('tenant')->create('discounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 191)->index();
            $table->string('type', 16)->default('percentage');
            $table->decimal('value', 12, 4)->default('0.0000');
            $table->string('scope', 16)->default('both')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index('updated_at', 'idx_discounts_updated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('discounts');
        Schema::connection('tenant')->dropIfExists('taxes');
        Schema::connection('tenant')->dropIfExists('suppliers');
    }
};
