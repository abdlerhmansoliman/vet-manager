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
        if (! Schema::connection('tenant')->hasTable('dose_administrations')) {
            return;
        }

        Schema::connection('tenant')->table('dose_administrations', function (Blueprint $table): void {
            $table->dropForeign(['case_id']);
        });

        Schema::connection('tenant')->table('dose_administrations', function (Blueprint $table): void {
            $table->uuid('case_id')->nullable()->change();
        });

        Schema::connection('tenant')->table('dose_administrations', function (Blueprint $table): void {
            $table->foreign('case_id')
                ->references('id')
                ->on('cases')
                ->cascadeOnDelete();

            if (! Schema::connection('tenant')->hasColumn('dose_administrations', 'reproductive_case_id')) {
                $table->foreignUuid('reproductive_case_id')
                    ->nullable()
                    ->after('visit_id')
                    ->constrained('reproductive_cases')
                    ->nullOnDelete();
                $table->index(['reproductive_case_id', 'created_at'], 'idx_dose_repro_case_created');
            }

            if (! Schema::connection('tenant')->hasColumn('dose_administrations', 'reproductive_visit_id')) {
                $table->foreignUuid('reproductive_visit_id')
                    ->nullable()
                    ->after('reproductive_case_id')
                    ->constrained('reproductive_visits')
                    ->nullOnDelete();
                $table->index(['reproductive_visit_id', 'created_at'], 'idx_dose_repro_visit_created');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::connection('tenant')->hasTable('dose_administrations')) {
            return;
        }

        Schema::connection('tenant')->table('dose_administrations', function (Blueprint $table): void {
            if (Schema::connection('tenant')->hasColumn('dose_administrations', 'reproductive_visit_id')) {
                $table->dropForeign(['reproductive_visit_id']);
                $table->dropIndex('idx_dose_repro_visit_created');
                $table->dropColumn('reproductive_visit_id');
            }

            if (Schema::connection('tenant')->hasColumn('dose_administrations', 'reproductive_case_id')) {
                $table->dropForeign(['reproductive_case_id']);
                $table->dropIndex('idx_dose_repro_case_created');
                $table->dropColumn('reproductive_case_id');
            }
        });
    }
};
