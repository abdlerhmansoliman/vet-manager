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
        Schema::connection('tenant')->table('clinical_progress_notes', function (Blueprint $table): void {
            if (! Schema::connection('tenant')->hasColumn('clinical_progress_notes', 'crt_seconds')) {
                $table->decimal('crt_seconds', 4, 1)->nullable()->after('mucous_membrane');
            }
            if (! Schema::connection('tenant')->hasColumn('clinical_progress_notes', 'body_condition_score')) {
                $table->unsignedTinyInteger('body_condition_score')->nullable()->after('crt_seconds');
            }
            if (! Schema::connection('tenant')->hasColumn('clinical_progress_notes', 'pain_score')) {
                $table->unsignedTinyInteger('pain_score')->nullable()->after('body_condition_score');
            }
            if (! Schema::connection('tenant')->hasColumn('clinical_progress_notes', 'general_attitude')) {
                $table->string('general_attitude', 64)->nullable()->after('pain_score');
            }
            if (! Schema::connection('tenant')->hasColumn('clinical_progress_notes', 'appetite')) {
                $table->string('appetite', 64)->nullable()->after('general_attitude');
            }
            if (! Schema::connection('tenant')->hasColumn('clinical_progress_notes', 'exam_findings')) {
                $table->json('exam_findings')->nullable()->after('appetite');
            }
        });

        Schema::connection('tenant')->table('images', function (Blueprint $table): void {
            if (! Schema::connection('tenant')->hasColumn('images', 'category')) {
                $table->string('category', 40)->default('clinical')->after('title');
                $table->index('category', 'idx_images_category');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('clinical_progress_notes', function (Blueprint $table): void {
            foreach (['exam_findings', 'appetite', 'general_attitude', 'pain_score', 'body_condition_score', 'crt_seconds'] as $col) {
                if (Schema::connection('tenant')->hasColumn('clinical_progress_notes', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::connection('tenant')->table('images', function (Blueprint $table): void {
            if (Schema::connection('tenant')->hasColumn('images', 'category')) {
                $table->dropIndex('idx_images_category');
                $table->dropColumn('category');
            }
        });
    }
};
