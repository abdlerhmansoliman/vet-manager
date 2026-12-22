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
        if (! Schema::connection('tenant')->hasTable('reproductive_cases')) {
            Schema::connection('tenant')->create('reproductive_cases', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('case_number', 64)->unique('uk_repro_cases_number');
                $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
                $table->foreignUuid('attending_vet_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('title', 160)->nullable();
                $table->string('cycle_type', 40)->default('breeding_tracking');
                $table->string('status', 40)->default('monitoring');
                $table->string('breeding_method', 40)->nullable();
                $table->foreignUuid('sire_patient_id')->nullable()->constrained('patients')->nullOnDelete();
                $table->string('sire_name', 160)->nullable();
                $table->date('insemination_date')->nullable();
                $table->date('expected_delivery_date')->nullable();
                $table->string('latest_pregnancy_status', 32)->nullable();
                $table->date('next_visit_date')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_placeholder')->default(false);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['patient_id', 'created_at'], 'idx_repro_cases_patient_created');
                $table->index(['status', 'next_visit_date'], 'idx_repro_cases_status_next_visit');
                $table->index('updated_at', 'idx_repro_cases_updated_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('reproductive_cases');
    }
};
