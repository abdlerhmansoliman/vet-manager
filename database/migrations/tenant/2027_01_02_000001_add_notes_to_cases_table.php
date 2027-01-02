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
        if (! Schema::connection('tenant')->hasColumn('cases', 'notes')) {
            Schema::connection('tenant')->table('cases', function (Blueprint $table): void {
                $table->text('notes')->nullable()->after('final_diagnosis');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::connection('tenant')->hasColumn('cases', 'notes')) {
            Schema::connection('tenant')->table('cases', function (Blueprint $table): void {
                $table->dropColumn('notes');
            });
        }
    }
};
