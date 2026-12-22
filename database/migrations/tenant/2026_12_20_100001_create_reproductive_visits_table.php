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
        if (! Schema::connection('tenant')->hasTable('reproductive_visits')) {
            Schema::connection('tenant')->create('reproductive_visits', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('reproductive_case_id')->constrained('reproductive_cases')->cascadeOnDelete();
                $table->unsignedSmallInteger('visit_number')->default(1);
                $table->dateTime('visit_date');
                $table->foreignUuid('vet_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('pregnancy_check', 32)->nullable();
                $table->text('right_ovary')->nullable();
                $table->text('left_ovary')->nullable();
                $table->string('uterine_edema', 32)->nullable();
                $table->json('cervix')->nullable();
                $table->string('uterine_tone', 32)->nullable();
                $table->text('uterus')->nullable();
                $table->json('insemination_time_advice')->nullable();
                $table->text('medications_notes')->nullable();
                $table->text('notes')->nullable();
                $table->date('next_visit_date')->nullable();
                $table->boolean('is_signed')->default(false);
                $table->timestamp('signed_at')->nullable();
                $table->foreignUuid('signed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_placeholder')->default(false);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['reproductive_case_id', 'visit_number'], 'idx_repro_visits_case_number');
                $table->index(['reproductive_case_id', 'visit_date'], 'idx_repro_visits_case_date');
                $table->index('next_visit_date', 'idx_repro_visits_next_visit');
                $table->index('updated_at', 'idx_repro_visits_updated_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('reproductive_visits');
    }
};
